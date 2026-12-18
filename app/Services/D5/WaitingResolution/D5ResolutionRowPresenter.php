<?php

namespace App\Services\D5\WaitingResolution;

use App\Custom\Notestatus;
use App\Models\{FiveNote, MeasurementProductionContext, Production, Service, WorkReport};
use App\Services\D5\D5StageResolver;
use App\Services\Engineers\{D5ConsultAnalytics, D5InformeLinks};
use App\Services\WorkReports\WorkReportFinalScopeResolver;
use App\Support\Ops\{BootstrapTone, Deadline};
use Carbon\CarbonInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Linha pronta da lista "Notas D5 aguardando resolução" (a view só desenha): tons, datas e textos já resolvidos.
 * Carrega as relações só para a página (depois de paginar); informes, datas de entrega e ordens da página em uma consulta cada.
 *
 * Prazo da linha (dias parada): até D5ConsultAnalytics::WARN_DAYS verde, até LATE_DAYS âmbar, acima vermelho (`Deadline::age`),
 * a mesma régua que as duas telas já usavam. No Responsável conta do despacho; na Engenharia, da entrada na etapa atual.
 */
final class D5ResolutionRowPresenter
{
    private const STAGE_TONES = [
        D5StageResolver::SUPPLIER      => 'amber',
        D5StageResolver::FISCALIZATION => 'teal',
        D5StageResolver::PAYMENT       => 'blue',
        D5StageResolver::FINALIZED     => 'green',
    ];

    private ?string $fiscalizationServiceId = null;

    private ?string $paymentServiceId = null;

    private bool $servicesResolved = false;

    private readonly D5ResolutionForecast $forecast;

    public function __construct(private readonly D5ResolutionProfile $profile, ?D5ResolutionForecast $forecast = null)
    {
        $this->forecast = $forecast ?? app(D5ResolutionForecast::class);
    }

    /** @return Collection<int, array<string, mixed>> */
    public function present(LengthAwarePaginator $page): Collection
    {
        $fives = collect($page->items());

        if ($fives->isEmpty()) {
            return collect();
        }

        $this->load($page);

        if (!$this->profile->showsTracking()) {
            return $fives->map(fn (FiveNote $five) => $this->baseRow($five, $five->dispatch_at, 'Despachada'))->values();
        }

        $links      = app(D5InformeLinks::class);
        $reportIds  = $fives->flatMap(fn (FiveNote $five) => $links->associations($five)->pluck('report'))->filter()->unique()->values()->all();
        $informedAt = $reportIds ? WorkReport::query()->whereIn('id', $reportIds)->pluck('informed_at', 'id') : collect();
        $orders     = $this->ordersByReport($reportIds);

        return $fives->map(fn (FiveNote $five) => $this->trackingRow($five, $links->associations($five), $informedAt, $orders))->values();
    }

    private function load(LengthAwarePaginator $page): void
    {
        $relations = ['note:id,note,rubrica', 'company:id,name'];

        if ($this->profile->showsTracking()) {
            $relations = array_merge($relations, [
                'note.Productions:id,note_id,service_id,user_id,company_id,created_at,att_at,completed,completed_at,status',
                'note.Productions.User:id,name',
                'note.Productions.Company:id,name',
                'note.Productions.measurementContext:id,production_id,work_report_id,five_note_id,cycle',
                'WorkReport:id,selected_final_scopes,current_status_key,current_status_label,current_status_class',
                'productions:id,service_id,user_id,company_id,created_at,att_at,completed,completed_at,status',
                'productions.WorkReportFlowProductions:id,work_report_id,production_id,stage,final_scope,is_current',
            ]);
        }

        $page->getCollection()->load($relations);
    }

    /** Colunas comuns aos dois perfis; `since` é a data de onde contam os dias parada. */
    private function baseRow(FiveNote $five, ?CarbonInterface $since, string $sinceWhat): array
    {
        $days = $since ? (int) $since->diffInDays(now(), true) : null;

        return [
            'id'          => (int) $five->id,
            'noteId'      => (int) $five->note_id,
            'd5'          => filled($five->note_d5) ? (string) $five->note_d5 : '—',
            'd5Tone'      => 'blue',
            'd5Hint'      => 'D5 do 1º ciclo (com a empreiteira)',
            'passive'     => (bool) $five->isPassive,
            'supervised'  => (bool) $five->is_supervisioned,
            'note'        => $five->note?->note,
            'rubrica'     => $five->note?->rubrica,
            'company'     => $five->company?->name,
            'reason'      => $five->reason,
            'codify'      => $five->codify,
            'dispatchAt'  => $five->dispatch_at,
            'completedAt' => $five->completed_at,
            'since'       => $since,
            'sinceDays'   => $days,
            'sinceTone'   => $days === null ? 'muted' : Deadline::age($days, D5ConsultAnalytics::WARN_DAYS, D5ConsultAnalytics::LATE_DAYS),
            'sinceHint'   => $days === null ? null : $sinceWhat . ' há ' . Deadline::ageText($days) . '. Até ' . D5ConsultAnalytics::WARN_DAYS
                . ' dias no prazo (verde), até ' . D5ConsultAnalytics::LATE_DAYS . ' atenção (âmbar), acima disso atrasada (vermelho).',
        ];
    }

    private function trackingRow(FiveNote $five, Collection $associations, Collection $informedAt, array $orders): array
    {
        $activity = $this->resolveActivity($five);
        $stageKey = $activity['key'];

        $since = match ($stageKey) {
            D5StageResolver::PAYMENT       => $five->supervisioned_at,
            D5StageResolver::FISCALIZATION => $five->completed_at,
            'aguardando_geracao_d5'        => $five->created_at,
            D5StageResolver::SUPPLIER      => $five->dispatch_at,
            default                        => null,
        };

        // Etapa vinda do status do informe pode não ter a data própria preenchida na D5.
        if (!$since && $stageKey !== D5StageResolver::FINALIZED) {
            $since = $five->supervisioned_at ?? $five->completed_at ?? $five->dispatch_at;
        }

        $cycle = $five->is_completed && $five->is_supervisioned ? 2 : 1;
        $phase = match ($stageKey) {
            'aguardando_geracao_d5', D5StageResolver::PAYMENT => D5StageResolver::PAYMENT,
            default => $stageKey,
        };
        $assignee = $this->resolveAssignee($five, $stageKey, $cycle);

        $row  = $this->baseRow($five, $since, 'Na etapa atual');
        $seen = [];

        return array_merge($row, [
            'd5Tone'    => $stageKey === D5StageResolver::FINALIZED ? 'muted' : ($cycle === 2 ? 'green' : 'blue'),
            'd5Hint'    => $stageKey === D5StageResolver::FINALIZED ? 'D5 finalizada' : ($cycle === 2 ? 'D5 do 2º ciclo (retorno de D5)' : 'D5 do 1º ciclo'),
            'cycle'     => $cycle,
            'finalized' => $stageKey === D5StageResolver::FINALIZED,
            // Carimbo "Tempo": com a parceira = dias desde o despacho (sem previsão); devolvida = dias desde a devolução + data prevista
            // (prazo total do pós-obra contado da devolução: `D5ResolutionForecast`).
            'withPartner' => $stageKey === D5StageResolver::SUPPLIER,
            'forecast'    => in_array($stageKey, [D5StageResolver::FINALIZED, D5StageResolver::SUPPLIER], true) ? null : $this->forecast->forReturned($five->completed_at),
            'stageLabel'  => D5ConsultAnalytics::STAGE_LABELS[$phase] ?? '—',
            'stageTone'   => self::STAGE_TONES[$phase] ?? 'muted',
            'status'      => $activity['label'],
            'statusTone'  => BootstrapTone::tone($activity['color']),
            // Status na tela só quando diz algo além da etapa ("Liberando Carta", "Devolvida"); o Excel continua com o status inteiro.
            'statusNote' => $this->statusNote($phase, D5ConsultAnalytics::STAGE_LABELS[$phase] ?? '', (string) $activity['label']),
            'assignee'   => $assignee,
            'informes'   => $associations->map(function (array $association) use ($orders, $informedAt, &$seen) {
                $reportOrders = $orders[$association['report']] ?? [];
                // Mesmo informe em dois escopos (Rede e Ligação): a data de entrega aparece uma vez só.
                $firstOfReport                = !isset($seen[$association['report']]);
                $seen[$association['report']] = true;

                return [
                    'showDate' => $firstOfReport,
                    'report'   => $association['report'],
                    'scope'    => match ($association['scope']) {
                        'connection' => ['label' => 'Ligação', 'tone' => 'amber'],
                        'network'    => ['label' => 'Rede', 'tone' => 'blue'],
                        default      => ['label' => 'Geral', 'tone' => 'muted'],
                    },
                    'orders'     => $reportOrders[$association['scope']] ?? $reportOrders['all'] ?? [],
                    'informedAt' => $informedAt[$association['report']] ?? null,
                ];
            })->values()->all(),
        ]);
    }

    /**
     * Ordens de cada informe da página, numa consulta só, separadas por escopo como o informe as divide (Rede, Ligação ou Geral).
     *
     * @return array<int, array<string, array<int, string>>> [work_report_id => [escopo|all => [ordem, ...]]]
     */
    private function ordersByReport(array $reportIds): array
    {
        if ($reportIds === []) {
            return [];
        }

        $resolver = app(WorkReportFinalScopeResolver::class);

        return DB::table('order_work_report as owr')
            ->join('orders as o', 'o.id', '=', 'owr.order_id')
            ->join('work_reports as wr', 'wr.id', '=', 'owr.work_report_id')
            ->join('notes as n', 'n.id', '=', 'wr.note_id')
            ->whereIn('owr.work_report_id', $reportIds)
            ->orderBy('o.ordem')
            ->get(['owr.work_report_id', 'o.id as order_id', 'o.ordem as order_number', 'n.type_note'])
            ->groupBy('work_report_id')
            ->map(fn ($orders) => collect($resolver->resolve((int) $orders->first()->type_note, $orders))
                ->mapWithKeys(fn (array $payload) => [$payload['scope'] => collect($payload['orders'])->pluck('number')->filter()->values()->all()])
                ->put('all', $orders->pluck('order_number')->filter()->unique()->values()->all())
                ->all())
            ->all();
    }

    /** Status atual do informe (o mesmo da consulta do informe); sem ele, a regra legada pelos flags da D5. */
    private function resolveActivity(FiveNote $five): array
    {
        $legacy = $this->resolveLegacyActivity($five);
        $report = $five->WorkReport;

        if (!$report || blank($report->current_status_label)) {
            return $legacy;
        }

        return [
            'key'   => D5StageResolver::fromStatusKey($report->current_status_key) ?? $legacy['key'],
            'label' => $report->current_status_label,
            'color' => $report->current_status_class ?: 'secondary',
        ];
    }

    private function resolveLegacyActivity(FiveNote $five): array
    {
        return match (true) {
            (bool) $five->is_archived                                       => ['key' => D5StageResolver::FINALIZED, 'label' => 'Finalizado', 'color' => 'success'],
            blank(trim((string) $five->note_d5)) && !$five->visible_partner => ['key' => 'aguardando_geracao_d5', 'label' => 'Aguardando geração de D5', 'color' => 'secondary'],
            (bool) $five->is_supervisioned                                  => ['key' => D5StageResolver::PAYMENT, 'label' => 'Aguardando medição', 'color' => 'primary'],
            (bool) $five->is_completed                                      => ['key' => D5StageResolver::FISCALIZATION, 'label' => 'Aguardando fiscalização', 'color' => 'warning'],
            default                                                         => ['key' => D5StageResolver::SUPPLIER, 'label' => 'Aguardando fornecedor', 'color' => 'danger'],
        };
    }

    /** Quem segura a D5 na etapa: a atividade de Fiscalização ou de Medição (do ciclo certo) mais recente. */
    private function resolveAssignee(FiveNote $five, string $stageKey, int $expectedCycle): array
    {
        $none = $this->assigneeFrom(null);

        if (!in_array($stageKey, [D5StageResolver::FISCALIZATION, D5StageResolver::PAYMENT, 'aguardando_geracao_d5'], true)) {
            return $none;
        }

        $this->resolveServices();
        $serviceId = $stageKey === D5StageResolver::FISCALIZATION ? $this->fiscalizationServiceId : $this->paymentServiceId;

        if (!$serviceId) {
            return $none;
        }

        $returnedAt = $five->completed_at;
        $strict     = $stageKey === D5StageResolver::FISCALIZATION && (bool) $returnedAt;
        $forService = ($five->note?->Productions ?? collect())->where('service_id', $serviceId);
        $latest     = fn (Production $production) => $production->att_at ?: $production->created_at;

        // Medição: só vale a production do ciclo esperado (1 ou 2). Históricos sem contexto passam.
        if ($stageKey !== D5StageResolver::FISCALIZATION) {
            $forService = $forService->filter(function (Production $production) use ($five, $expectedCycle) {
                $cycle = $this->productionCycle($production, $five);

                return $cycle === null || $cycle === $expectedCycle;
            });
        }

        $open = $forService->where('completed', false);

        if ($returnedAt) {
            $open = $open->filter(fn (Production $production) => ($mark = $latest($production)) && $mark->greaterThanOrEqualTo($returnedAt));
        }

        $candidate = $open->whereNotNull('user_id')->sortByDesc($latest)->first()
            ?? $open->sortByDesc($latest)->first();

        if (!$candidate && $strict) {
            return $none;
        }

        $candidate ??= $forService->whereNotNull('user_id')->sortByDesc($latest)->first()
            ?? $forService->where('completed', false)->sortByDesc($latest)->first();

        return $this->assigneeFrom($candidate);
    }

    /** Status que só repete a etapa ("Fiscalização D5" em Fiscalização, "D5 com a Empreiteira" em Fornecedor) não vai para a tela. */
    private function statusNote(string $phase, string $stageLabel, string $status): ?string
    {
        $plain = static fn (string $text): string => \Illuminate\Support\Str::of($text)->ascii()->lower()->squish()->toString();
        $value = $plain($status);

        if ($value === '' || ($stageLabel !== '' && str_contains($value, $plain($stageLabel)))) {
            return null;
        }

        if ($phase === D5StageResolver::SUPPLIER && str_contains($value, 'com a empreiteira')) {
            return null;
        }

        return $status;
    }

    private function assigneeFrom(?Production $production): array
    {
        $label = 'Não atribuído';
        $tone  = 'muted';

        try {
            $meta  = Notestatus::status($production ? (int) ($production->status ?? 1) : 1);
            $label = $meta->status ?? $label;
            $tone  = BootstrapTone::tone($meta->colorbg ?? null);
        } catch (\Throwable) {
            // status fora do mapa: fica "Não atribuído"
        }

        return [
            'has' => (bool) $production?->user_id,
            // Abre o histórico de status desta atividade (status, quando e o motivo, ex.: da pausa).
            'productionId'     => $production?->id,
            'productionStatus' => $production ? (int) ($production->status ?? 1) : null,
            'name'             => $production?->User?->name,
            'company'          => $production?->Company?->name,
            'status'           => $label,
            'tone'             => $tone,
        ];
    }

    /** Ciclo gravado na production (measurementContext), ou null para históricos sem contexto. Parciais = 0 (nunca são de um ciclo de D5). */
    private function productionCycle(Production $production, FiveNote $five): ?int
    {
        $context = $production->measurementContext;

        if (!$context) {
            return null;
        }

        return match ($context->cycle) {
            MeasurementProductionContext::CYCLE_ONE       => 1,
            MeasurementProductionContext::CYCLE_D5_RETURN => (int) $context->five_note_id === (int) $five->id ? 2 : 0,
            default                                       => 0,
        };
    }

    private function resolveServices(): void
    {
        if ($this->servicesResolved) {
            return;
        }

        $this->servicesResolved       = true;
        $this->fiscalizationServiceId = Service::whereIn('service', ['Fiscalizacao', 'Fiscalização'])->value('uuid');
        $this->paymentServiceId       = Service::where('service', 'Pagamento')->value('uuid');
    }
}
