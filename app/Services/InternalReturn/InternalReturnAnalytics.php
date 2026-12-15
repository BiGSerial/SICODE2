<?php

namespace App\Services\InternalReturn;

use App\Enum\{InternalReturnClosureMode, InternalReturnEvent as Event, InternalReturnStatus as Status};
use App\Models\{Reclaim, Service, User};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnFilters;
use App\Services\InternalReturn\Models\EventRecord;
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Números do RI (painel e Excel leem daqui; docs/ri/PLANO_RI.md §3.8). O RI é medido como produto: abertos, entregues no prazo,
 * estouros, retrabalho (ciclos), aceites tácitos e tempo até a entrega, por destino, por origem e por executor.
 *
 * Regras de cálculo (período = data de abertura do RI, salvo indicado):
 *  - Abertos no período: RIs do módulo (com situação) criados no período.
 *  - Estouros: eventos `breached` no período (data do evento).
 *  - Retrabalho: RIs encerrados no período (data de encerramento) que passaram por mais de um ciclo / encerrados.
 *  - Tempo até a entrega: média, em horas, de abertura → entrega dos RIs entregues no período (data de entrega).
 *  - Agora: situação atual, sem período.
 *  - Espera da origem: soma dos segundos dos eventos `origin_effect` `production_resumed` no período (ex.: Medição pausada pelo RI).
 */
class InternalReturnAnalytics
{
    public function __construct(
        private readonly InternalReturnQuery $query,
        private readonly InternalReturnOrigins $origins,
    ) {
    }

    /**
     * @param array{from?: ?string, to?: ?string, origin?: ?string, destination?: ?string} $filters
     *
     * @return array<string, mixed>
     */
    public function report(array $filters): array
    {
        $from = Carbon::parse($filters['from'] ?? now()->subDays(29)->toDateString())->startOfDay();
        $to   = Carbon::parse($filters['to'] ?? now()->toDateString())->endOfDay();

        $scope = fn (Builder $q) => $q->whereNotNull('reclaims.status')
            ->when($filters['origin'] ?? null, fn ($w, $o) => $w->where('reclaims.origin_key', $o))
            ->when($filters['destination'] ?? null, fn ($w, $d) => $w->where('reclaims.service_id', $d));

        $opened    = $scope(Reclaim::query())->whereBetween('reclaims.created_at', [$from, $to]);
        $delivered = $scope(Reclaim::query())->whereBetween('reclaims.delivered_at', [$from, $to]);
        $closed    = $scope(Reclaim::query())->where('reclaims.status', Status::CLOSED->value)->whereBetween('reclaims.closed_at', [$from, $to]);
        $breaches  = EventRecord::query()->where('event', Event::BREACHED->value)->whereBetween('internal_return_events.created_at', [$from, $to])
            ->whereIn('reclaim_id', $scope(Reclaim::query())->select('reclaims.id'));

        $closedTotal = (clone $closed)->count();

        $summary = [
            'opened'      => (clone $opened)->count(),
            'delivered'   => (clone $delivered)->count(),
            'closed'      => $closedTotal,
            'cancelled'   => $scope(Reclaim::query())->where('reclaims.status', Status::CANCELLED->value)->whereBetween('reclaims.closed_at', [$from, $to])->count(),
            'breaches'    => (clone $breaches)->count(),
            'rework_rate' => $closedTotal ? round(100 * (clone $closed)->where('reclaims.cycle', '>', 1)->count() / $closedTotal, 1) : null,
            'tacit'       => (clone $closed)->whereIn('reclaims.closure_mode', [InternalReturnClosureMode::TACIT->value, InternalReturnClosureMode::TACIT_UNATTENDED->value])->count(),
            'avg_hours'   => $this->avgHours(clone $delivered),
            'open_now'    => $scope(Reclaim::query())->whereIn('reclaims.status', array_map(fn ($s) => $s->value, Status::active()))->count(),
            'late_now'    => $scope(Reclaim::query())->whereIn('reclaims.status', [Status::ASSIGNED->value, Status::IN_PROGRESS->value])
                ->where(fn ($w) => $w->whereNotNull('reclaims.breached_at')->orWhere('reclaims.due_at', '<', now()))->count(),
            'unattended_now'    => $scope(Reclaim::query())->where('reclaims.status', Status::UNATTENDED->value)->count(),
            'queue_now'         => $scope(Reclaim::query())->where('reclaims.status', Status::REQUESTED->value)->count(),
            'origin_wait_hours' => round((float) EventRecord::query()->where('event', Event::ORIGIN_EFFECT->value)
                ->where('payload->effect', 'production_resumed')
                ->whereBetween('internal_return_events.created_at', [$from, $to])
                ->whereIn('reclaim_id', $scope(Reclaim::query())->select('reclaims.id'))
                ->selectRaw("SUM(CAST(JSON_UNQUOTE(JSON_EXTRACT(payload, '$.seconds')) AS UNSIGNED)) as s")->value('s') / 3600, 1),
        ];

        $aging = $this->query->agingByStage(new InternalReturnFilters(
            originKey: $filters['origin'] ?? null,
            destinationServiceId: $filters['destination'] ?? null,
        ))->map(fn ($a) => ['stage' => $a->status->label(), 'count' => $a->count, 'avg_hours' => round($a->avgMinutes / 60, 1), 'max_hours' => round($a->maxMinutes / 60, 1)])->all();

        return [
            'period'        => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary'       => $summary,
            'aging'         => $aging,
            'byDestination' => $this->grouped('reclaims.service_id', $scope, $from, $to, fn ($ids) => Service::query()->whereIn('uuid', $ids)->pluck('service', 'uuid')),
            'byOrigin'      => $this->grouped('reclaims.origin_key', $scope, $from, $to, fn ($keys) => collect($keys)->mapWithKeys(fn ($k) => [$k => $this->origins->has($k) ? $this->origins->get($k)->label() : $k])),
            'byExecutor'    => $this->executors($scope, $from, $to),
        ];
    }

    /** RIs do período para a aba de detalhe do Excel. */
    public function rows(array $filters): \Illuminate\Support\Collection
    {
        $from = Carbon::parse($filters['from'] ?? now()->subDays(29)->toDateString())->startOfDay();
        $to   = Carbon::parse($filters['to'] ?? now()->toDateString())->endOfDay();

        return Reclaim::query()->whereNotNull('status')->whereBetween('created_at', [$from, $to])
            ->when($filters['origin'] ?? null, fn ($w, $o) => $w->where('origin_key', $o))
            ->when($filters['destination'] ?? null, fn ($w, $d) => $w->where('service_id', $d))
            ->with(['Note:id,note', 'Service:id,uuid,service', 'Requester:id,name', 'Executor:id,name', 'Subcategory:id,category_id,name', 'Subcategory.Category:id,name'])
            ->orderBy('id')->get()
            ->map(fn (Reclaim $r) => [
                'ri'           => $r->id,
                'note'         => $r->Note?->note,
                'origin'       => $r->origin_key && $this->origins->has($r->origin_key) ? $this->origins->get($r->origin_key)->label() : $r->origin_key,
                'requester'    => $r->Requester?->name,
                'destination'  => $r->Service?->service,
                'executor'     => $r->Executor?->name,
                'category'     => $r->Subcategory?->Category?->name ?? $r->category,
                'subcategory'  => $r->Subcategory?->name,
                'status'       => $r->status?->label(),
                'closure'      => $r->closure_mode?->label(),
                'cycle'        => (int) $r->cycle,
                'created_at'   => $r->created_at?->format('d/m/Y H:i'),
                'due_at'       => $r->due_at?->format('d/m/Y'),
                'delivered_at' => $r->delivered_at?->format('d/m/Y H:i'),
                'closed_at'    => $r->closed_at?->format('d/m/Y H:i'),
                'breached'     => $r->breached_at ? 'Sim' : 'Não',
                'request'      => $r->request_message,
            ]);
    }

    /** Todos os eventos do período (histórico completo, dado bruto para análise): aba "Eventos" do Excel. */
    public function events(array $filters): \Illuminate\Support\Collection
    {
        $from = Carbon::parse($filters['from'] ?? now()->subDays(29)->toDateString())->startOfDay();
        $to   = Carbon::parse($filters['to'] ?? now()->toDateString())->endOfDay();
        $ids  = Reclaim::query()->whereNotNull('status')
            ->when($filters['origin'] ?? null, fn ($w, $o) => $w->where('origin_key', $o))
            ->when($filters['destination'] ?? null, fn ($w, $d) => $w->where('service_id', $d))
            ->select('id');

        $events = EventRecord::query()->whereIn('reclaim_id', $ids)->whereBetween('created_at', [$from, $to])->orderBy('id')->get();
        $names  = User::withTrashed()->whereIn('id', $events->pluck('actor_id')->merge($events->pluck('holder_user_id'))->filter()->unique())->pluck('name', 'id');

        return $events->map(fn (EventRecord $e) => [
            'ri'      => $e->reclaim_id,
            'when'    => $e->created_at?->format('d/m/Y H:i:s'),
            'event'   => $e->event->label(),
            'code'    => $e->event->value,
            'cycle'   => (int) $e->cycle,
            'from'    => $e->from_status?->label(),
            'to'      => $e->to_status?->label(),
            'actor'   => $e->actor_id ? ($names[$e->actor_id] ?? $e->actor_id) : 'Sistema',
            'holder'  => $e->holder_user_id ? ($names[$e->holder_user_id] ?? $e->holder_user_id) : null,
            'payload' => $e->payload ? json_encode($e->payload, JSON_UNESCAPED_UNICODE) : null,
            'legacy'  => $e->legacy ? 'Sim' : 'Não',
        ]);
    }

    private function grouped(string $column, callable $scope, Carbon $from, Carbon $to, callable $labels): array
    {
        $rows = $scope(Reclaim::query())->whereBetween('reclaims.created_at', [$from, $to])
            ->selectRaw("{$column} as k, COUNT(*) as opened, AVG(reclaims.cycle) as cycles,
                SUM(CASE WHEN reclaims.breached_at IS NOT NULL THEN 1 ELSE 0 END) as late,
                AVG(CASE WHEN reclaims.delivered_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, reclaims.created_at, reclaims.delivered_at) END) as minutes,
                SUM(CASE WHEN reclaims.status IN ('" . implode("','", array_map(fn ($s) => $s->value, Status::active())) . "') THEN 1 ELSE 0 END) as open_now")
            ->groupBy('k')->orderByDesc('opened')->get();

        $names = $labels($rows->pluck('k')->filter()->all());

        return $rows->map(fn ($r) => [
            'label'     => $names[$r->k] ?? ($r->k ?: '—'),
            'opened'    => (int) $r->opened,
            'open_now'  => (int) $r->open_now,
            'late'      => (int) $r->late,
            'cycles'    => round((float) $r->cycles, 2),
            'avg_hours' => $r->minutes !== null ? round($r->minutes / 60, 1) : null,
        ])->values()->all();
    }

    private function executors(callable $scope, Carbon $from, Carbon $to): array
    {
        $events = EventRecord::query()
            ->whereBetween('internal_return_events.created_at', [$from, $to])
            ->whereIn('event', [Event::DELIVERED->value, Event::BREACHED->value, Event::RETURNED_FOR_FIX->value])
            ->whereIn('reclaim_id', $scope(Reclaim::query())->select('reclaims.id'))
            ->whereNotNull('holder_user_id')
            ->selectRaw('holder_user_id, event, COUNT(*) as total')->groupBy('holder_user_id', 'event')->get();

        // Devolução conta para quem recebe a correção (o executor do RI, quando ainda ativo).
        $byUser = [];

        foreach ($events as $e) {
            $byUser[$e->holder_user_id][$e->event->value] = (int) $e->total;
        }

        $names = User::withTrashed()->whereIn('id', array_keys($byUser))->pluck('name', 'id');

        return collect($byUser)->map(fn ($c, $id) => [
            'label'     => $names[$id] ?? '—',
            'delivered' => $c[Event::DELIVERED->value] ?? 0,
            'late'      => $c[Event::BREACHED->value] ?? 0,
            'returned'  => $c[Event::RETURNED_FOR_FIX->value] ?? 0,
        ])->sortByDesc(fn ($r) => $r['late'] * 1000 + $r['returned'] * 10 + $r['delivered'])->take(15)->values()->all();
    }

    private function avgHours(Builder $delivered): ?float
    {
        $minutes = $delivered->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, reclaims.created_at, reclaims.delivered_at)) as m')->value('m');

        return $minutes !== null ? round($minutes / 60, 1) : null;
    }
}
