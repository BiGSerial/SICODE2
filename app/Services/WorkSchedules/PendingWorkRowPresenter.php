<?php

namespace App\Services\WorkSchedules;

use App\Enum\WorkScheduleRequestStatus;
use App\Models\{Note, WorkScheduleRequest};
use App\Support\Ops\{ControlAge, Deadline};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Rows;

/**
 * Monta as linhas da caixa "Sem programação", já com tom semântico (padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md).
 * A tela e o Excel usam as mesmas linhas; a view só desenha.
 */
class PendingWorkRowPresenter
{
    public function __construct(
        private readonly PendingWorksQuery $query,
        private readonly WorkResponsibles $responsibles,
    ) {
    }

    /**
     * @param Collection<int, Note> $notes obras de EligibleWorksQuery (com `planned_start`, `planned_end` e `orders_count`)
     *
     * @return Rows<int, array<string, mixed>>
     */
    public function page(Collection $notes): Rows
    {
        $notes->loadMissing('City:id,rdMunicipio,municipio,baseConstrucao,regiao');

        $ids      = $notes->pluck('id')->map(fn ($id) => (int) $id)->all();
        $details  = $this->query->details($ids);
        $requests = $this->query->openRequests($ids);

        return $notes->toBase()->map(fn (Note $note) => $this->present(
            $note,
            $details['orders'][$note->id] ?? [],
            $details['companies'][$note->id] ?? null,
            $requests[$note->id] ?? null,
            $details['companyIds'][$note->id] ?? null,
        ))->values();
    }

    /**
     * @param array<int, object> $orders
     *
     * @return array<string, mixed>
     */
    private function present(Note $note, array $orders, ?string $company, ?WorkScheduleRequest $request, ?string $companyId = null): array
    {
        $city  = $note->City;
        $base  = $city?->baseConstrucao ?: null;
        $end   = $note->planned_end ? Carbon::parse($note->planned_end) : null;
        $start = $note->planned_start ? Carbon::parse($note->planned_start) : null;
        $left  = Deadline::daysFromNow($end);

        return [
            'id'           => $note->id,
            'note'         => $note->note,
            'type'         => PendingWorksQuery::TYPES[(int) $note->type_note] ?? 'Nota',
            'orders'       => array_map(fn (object $order) => (string) $order->ordem, $orders),
            'peps'         => array_values(array_unique(array_filter(array_map(fn (object $order) => (string) $order->pep, $orders)))),
            'company'      => $company,
            'city'         => $city?->municipio ?: ($note->lexp ?: null),
            'base'         => $base,
            'region'       => $city?->regiao ?: null,
            'rubrica'      => $note->rubrica ?: null,
            'plannedFrom'  => $start,
            'plannedTo'    => $end,
            'daysLeft'     => $left,
            'endTone'      => Deadline::remaining($left, PendingWorksQuery::WARN_DAYS),
            'endSub'       => ControlAge::remainingLabel($left),
            'endHint'      => 'Fim planejado da operação 20 no SAP. ' . Deadline::remainingText($left) . ' (verde acima de ' . PendingWorksQuery::WARN_DAYS . ' dias, âmbar até ' . PendingWorksQuery::WARN_DAYS . ', vermelho vencido).',
            'dueAt'        => $note->dt_vencimento ? Carbon::parse($note->dt_vencimento) : null,
            'programmers'  => array_column($this->responsibles->programmers($base, $companyId), 'name'),
            'responsibles' => array_column($this->responsibles->responsibles($base, $companyId), 'name'),
            'sending'      => $this->sending($request, $company, $note->dt_vencimento ? Carbon::parse($note->dt_vencimento) : null),
            'sentAt'       => $request?->sent_at,
            'canSend'      => $request === null && $company !== null,
        ];
    }

    /**
     * Selo do envio à parceira, nas três situações que o programador acompanha: não enviada, aguardando a parceira e para aprovar
     * (com a data proposta contra o vencimento da nota). Obra sem parceira contratada não tem para quem enviar.
     *
     * @return array{key: string, label: string, tone: string, hint: string, sub: string|null, date: \Carbon\CarbonInterface|null, deadline: array<string, string>|null}
     */
    private function sending(?WorkScheduleRequest $request, ?string $company, ?Carbon $dueAt): array
    {
        if (!$request) {
            return $company === null
                ? ['key' => 'sem_parceira', 'label' => 'Sem parceira', 'tone' => 'muted', 'hint' => 'A obra não tem parceira contratada: não há para quem enviar. Se precisar, programe direto na tela da obra.', 'sub' => null, 'date' => null, 'deadline' => null]
                : ['key' => 'nao_enviada', 'label' => 'Não enviada', 'tone' => 'muted', 'hint' => 'Você ainda não enviou a obra a ' . $company . '. Marque a linha e use "Enviar à parceira".', 'sub' => null, 'date' => null, 'deadline' => null];
        }

        $days    = (int) $request->sent_at?->copy()->startOfDay()->diffInDays(now()->startOfDay(), true);
        $partner = $request->Company?->name ?? 'parceira';
        $age     = $days === 0 ? 'enviada hoje' : 'há ' . $days . ($days === 1 ? ' dia' : ' dias');

        if ($request->status === WorkScheduleRequestStatus::APPROVED) {
            return ['key' => 'programada', 'label' => 'Programada', 'tone' => 'green', 'hint' => $partner . ' tem as datas aprovadas; acompanhe em "Enviadas à parceira".', 'sub' => $age, 'date' => null, 'deadline' => null];
        }

        if ($request->status !== WorkScheduleRequestStatus::PROPOSED) {
            return ['key' => 'aguardando', 'label' => 'Aguardando a parceira', 'tone' => 'amber', 'hint' => 'Enviada a ' . $partner . ' em ' . $request->sent_at?->format('d/m/Y') . '; falta ela propor a data.', 'sub' => $age, 'date' => null, 'deadline' => null];
        }

        // A última data proposta é a que diz se a obra termina dentro do vencimento.
        $last     = $request->Proposals->max('planned_date');
        $deadline = WorkScheduleDeadline::of($last, $dueAt);

        return [
            'key'      => 'proposta',
            'label'    => 'Para aprovar',
            'tone'     => 'blue',
            'hint'     => $partner . ' propôs ' . ($last ? 'até ' . $last->format('d/m/Y') : 'a data') . ($deadline ? ' (' . mb_strtolower($deadline['label']) . ')' : '') . ': aprove, ajuste ou devolva.',
            'sub'      => $last ? 'para ' . $last->format('d/m/Y') : null,
            'date'     => $last,
            'deadline' => $deadline,
        ];
    }
}
