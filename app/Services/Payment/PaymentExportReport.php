<?php

namespace App\Services\Payment;

use App\Custom\Notestatus;
use App\Helpers\DaysLeft;
use App\Models\{Note, Production, Service, User, WorkReportFlowProduction};
use App\Support\Ops\RowState;
use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Dados do Excel da Lista para Medição (Despacho): a lista com as mesmas informações da tela (o selo do informe decomposto em número,
 * tipo e escopo, a quem está atribuída e se está parada por SAP) e a aba por usuário (produções em mãos, valor de ADS em atividade e o que
 * foi feito no mês corrente). Tela e Excel leem o mesmo `PaymentListRowPresenter`; este arquivo só escolhe e ordena as colunas.
 */
class PaymentExportReport
{
    public function __construct(private readonly PaymentListRowPresenter $presenter, private readonly BlockEvaluator $blocks)
    {
    }

    /**
     * @param Collection<int, Note> $notes linhas expandidas (`DispatchPaymentMain::rows()`)
     *
     * @return array<int, array<string, mixed>>
     */
    public function list(Collection $notes, Service $service, ?User $user): array
    {
        return $notes->map(function (Note $note) use ($service, $user) {
            $eval  = $this->blocks->evaluate($note, $service);
            $stack = $user ? SicodeRules::openCompanyStackProductionFor($note, $user, $service->uuid) : null;
            $row   = $this->presenter->present($note, [
                'eval'        => $eval,
                'stack'       => $stack,
                'canDispatch' => !$eval['block'] || (bool) ($eval['command'] ?? false) || (bool) $stack,
            ]);

            return $this->listRow($note, $row);
        })->values()->all();
    }

    /**
     * Produções por usuário na atividade: em mãos (abertas) e feitas no mês corrente, com o valor da ADS de cada uma.
     *
     * @return array<int, array{user: string, company: ?string, open: int, open_value: float, done: int, done_value: float}>
     */
    public function users(Service $service, ?User $viewer = null, ?Carbon $now = null): array
    {
        $now ??= Carbon::now();

        $query = Production::query()
            ->where('service_id', $service->uuid)
            ->whereNotNull('user_id')->where('user_id', '!=', '')
            ->when($viewer && $viewer->usesContractDispatch(), fn ($q) => $q->whereIn('company_id', SicodeRules::visibleCompanyIdsFor($viewer)))
            ->with([
                'User:id,name,company_id',
                'User.Company:id,name',
                'Note.Adsform:id,work_report_id,note_id,amount',
                'Note.WorkForm:id,note_id',
                'Note.WorkForm.Adsform:id,work_report_id,note_id,amount',
                'Note.Partials:id,note_id,value',
                'partialInforms:id,value',
                'WorkReportFlowProductions' => fn ($q) => $q->where('stage', WorkReportFlowProduction::STAGE_PAYMENT)->orderByDesc('id'),
                'WorkReportFlowProductions.WorkReport:id,note_id',
                'WorkReportFlowProductions.WorkReport.Adsform:id,work_report_id,note_id,amount',
            ]);

        $open = (clone $query)->where('confirmed', false)->where('completed', false)->get();
        $done = (clone $query)->where('completed', true)->whereBetween('completed_at', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])->get();

        $users = [];

        foreach ([['open', $open], ['done', $done]] as [$key, $productions]) {
            foreach ($productions as $production) {
                $id = (string) $production->user_id;

                $users[$id] ??= [
                    'user'       => (string) ($production->User?->name ?? '—'),
                    'company'    => $production->User?->Company?->name,
                    'open'       => 0,
                    'open_value' => 0.0,
                    'done'       => 0,
                    'done_value' => 0.0,
                ];

                $users[$id][$key]++;
                $users[$id][$key . '_value'] += $this->adsAmount($production);
            }
        }

        usort($users, fn (array $a, array $b) => [$b['open'], $a['user']] <=> [$a['open'], $b['user']]);

        return $users;
    }

    /** Valor da ADS da produção: o da Parcial, senão o da ADS do informe da Medição (ou da Nota). Mesma escolha do Controle de Pagamento. */
    public function adsAmount(Production $production): float
    {
        $note = $production->Note;

        if ($production->partial) {
            $value = $production->partialInforms->first()?->value ?? $note?->Partials?->last()?->value;

            return (float) $value;
        }

        $report = $production->WorkReportFlowProductions->first()?->WorkReport ?? $note?->WorkForm;
        $ads    = $report?->Adsform ?? $note?->Adsform;

        return (float) ($ads?->amount ?? 0);
    }

    /**
     * @param array<string, mixed> $row saída de `PaymentListRowPresenter::present()`
     *
     * @return array<string, mixed>
     */
    private function listRow(Note $note, array $row): array
    {
        $orders     = collect($row['orders']);
        $workForm   = $note->WorkForm;
        $five       = $note->FiveNote;
        $scopes     = collect($row['scopes'])->pluck('label')->implode(' + ');
        $executed   = $workForm?->Orders?->flatMap(fn ($order) => $order->Operations ?? collect())->where('operacao', '0020')->pluck('fimReal')->filter()->sort()->first();
        $late       = $row['state'] === RowState::LATE;
        $situation  = $row['stackOpen'] ? 'Na pilha da empresa' : RowState::label($row['state']);
        $production = $row['productionId'] ? $note->Productions->firstWhere('id', $row['productionId']) : null;

        return [
            'note'              => $note->note,
            'kind'              => $row['isPartial'] ? 'Parcial' : ($row['workReportId'] ? 'Final' : 'D5 sem informe'),
            'informe'           => $row['partialId'] ?: $row['workReportId'],
            'scope'             => $row['isPartial'] || !$row['workReportId'] ? '—' : ($scopes ?: 'Geral'),
            'orders'            => $orders->pluck('ordem')->filter()->implode("\n") ?: '—',
            'pep'               => $orders->pluck('pep')->filter()->unique()->implode("\n") ?: '—',
            'pep_saldo'         => $orders->pluck('saldo')->filter(fn ($v) => $v !== null)->first(),
            'ads_amount'        => $row['adsAmount'] === null ? null : (float) $row['adsAmount'],
            'op30'              => $orders->pluck('op30')->filter()->implode("\n") ?: '—',
            'op40'              => $orders->pluck('op40')->filter()->implode("\n") ?: '—',
            'op50'              => $orders->pluck('op50')->filter()->implode("\n") ?: '—',
            'center'            => $orders->pluck('center')->filter()->unique()->implode("\n") ?: '—',
            'company'           => $row['company'],
            'city'              => $row['city'],
            'executed'          => $executed ? Carbon::parse($executed) : null,
            'informed'          => $row['informedAt'] ? Carbon::parse($row['informedAt']) : null,
            'ads_at'            => $row['adsAt'] ? Carbon::parse($row['adsAt']) : null,
            'status'            => $note->type_note == 2 ? $note->nstats : ($note->centerjob ?? '—'),
            'op20_end'          => $row['finalOp20'],
            'due'               => $this->date((new DaysLeft($note))->getLastDate()),
            'assignee'          => $row['assignee'] ?: 'Não atribuído',
            'situation'         => $situation,
            'sap_stalled'       => $late ? 'Sim' : 'Não',
            'production_status' => $production ? Notestatus::status($production->status)->status : '—',
            'has_d5'            => $five ? 'Sim' : 'Não',
            'd5_number'         => $five ? (string) $five->note_d5 : '—',
            'd5_status'         => $five ? ($five->is_supervisioned ? 'Finalizar D5' : 'Gerar D5') : '—',
            'state'             => $row['state'],
        ];
    }

    private function date(string $label): ?Carbon
    {
        return $label === '---' ? null : Carbon::createFromFormat('d/m/Y', $label)->startOfDay();
    }
}
