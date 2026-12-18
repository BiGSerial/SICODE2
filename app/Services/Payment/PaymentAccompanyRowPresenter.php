<?php

namespace App\Services\Payment;

use App\Custom\Notestatus;
use App\Models\{Production, WorkReportFlowProduction};
use App\Services\D5\ProductionFiveNoteResolver;
use App\Support\Ops\{Deadline, ReportSapPending, Tone};
use App\Support\SicodeRules;
use Carbon\Carbon;

/**
 * Linha do Acompanhamento de Pagamento (Serviços): tudo que a tela mostra, já com tom semântico (padrão:
 * docs/PADRAO_LISTAS_OPERACIONAIS.md). A view só desenha.
 *
 * Prazo de medição, contado em dias inteiros (a hora é ignorada). Quantidade e tipo de dia (úteis ou corridos) vêm da região
 * (`SicodeRules::paymentAccompanyDeadline`, config/sicode.php); hoje 20 dias corridos em ES e 8 dias úteis em SP:
 *  - Parcial: conta da aprovação do engenheiro (`partials.decision_at`);
 *  - Final: conta da data da ADS do informe (`Adsform::measurementBaseAt()`: a criação da ADS; na tácita, o dia em que ela foi gerada,
 *    seguinte ao vencimento, que a entrega posterior não muda).
 * Vencido, o atraso conta em dias corridos nas duas regiões.
 * Verde com mais de 1 dia, âmbar de 1 a 0 dias (até o dia do vencimento), vermelho vencido (mesma faixa do Controle de Pagamento).
 */
class PaymentAccompanyRowPresenter
{
    /** Dias restantes até onde a cor passa a âmbar. */
    public const WARN_UNTIL = 1;

    public function __construct(
        private readonly MeasurementDeadlinePolicy $policy,
        private readonly ProductionFiveNoteResolver $fiveNotes,
    ) {
    }

    /** @param array{id: int, canceled_at: ?string, canceled_by: ?string}|null $canceled informe cancelado desta produção (só pode finalizar) */
    public function present(Production $list, array $legalTags = [], bool $blockedByWaiting = false, ?array $canceled = null): array
    {
        $note    = $list->Note;
        $partial = $list->partial ? $list->partialForThis() : null;   // a Parcial desta produção, não a última da nota

        $flowReport = $list->WorkReportFlowProductions
            ->firstWhere('stage', WorkReportFlowProduction::STAGE_PAYMENT)
            ?->WorkReport;
        $workForm = $flowReport ?? $note?->WorkForm;

        $orders = $workForm && !$partial
            ? ($workForm->Orders ?? collect())
            : ($partial ? ($partial->Orders ?? collect()) : collect());

        $ads      = $workForm?->Adsform ?? $note?->Adsform;
        $tacit    = (bool) ($ads?->tacit ?? false);
        $adsAt    = $ads?->measurementBaseAt();
        $five     = $this->fiveNotes->resolve($list);
        $deadline = $this->deadline($partial, $adsAt, $tacit);
        $adsDate  = $partial ? $partial->informedAt() : $adsAt;
        // Idade da ADS na unidade parametrizada do processo pós-obra (dias úteis ou corridos, ProcessClock).
        $clock   = app(\App\Services\Process\ProcessClock::class);
        $adsDays = $adsDate ? $clock->daysBetween(Carbon::parse($adsDate), Carbon::now()) : null;

        $informant = trim((string) ($partial ? $partial->responsible : $workForm?->informer));
        $parts     = $informant !== '' ? preg_split('/\s+/', $informant) : [];

        $isConnection = $workForm
            ? collect($workForm->finalScopeBadges())->pluck('scope')->contains('connection')
            : false;

        return [
            'id'        => (int) $list->id,
            'noteId'    => (int) $list->note_id,
            'note'      => $note?->note,
            'priority'  => (bool) $list->priority,
            'isPartial' => (bool) $list->partial,
            'scopeTone' => $list->partial ? 'amber' : ($isConnection ? 'amber' : 'green'),
            'scopeText' => $list->partial ? 'Parcial' : 'Final',
            'scopeHint' => $list->partial ? 'Informe parcial' : ($isConnection ? 'Informe final de ligação' : 'Informe final'),
            'detail'    => $partial
                ? ['kind' => 'partial', 'id' => $partial->id]
                : ($workForm ? ['kind' => 'workform', 'id' => $workForm->id] : null),
            // Etiqueta do informe na coluna Tipo (<x-ops.informe-tag compact>): tipo + escopo do final + número.
            'informe' => $partial || $workForm ? [
                'id'       => (int) ($partial ? $partial->id : $workForm->id),
                'partial'  => (bool) $partial,
                'scopes'   => $partial ? $partial->scopeTags() : $workForm->finalScopeTags(),
                'canceled' => $canceled !== null,
            ] : null,
            'd5'          => $this->d5($five),
            'five'        => $five?->id,
            'files'       => $note?->Files,
            'legal'       => $legalTags,
            'tacit'       => $tacit,
            'tacitSent'   => $tacit && (bool) $ads?->tacit_delivered_at,
            'orders'      => $orders->map(fn ($order) => $this->order($order))->values()->all(),
            'adsAmount'   => $partial ? $partial->value : $ads?->amount,
            'company'     => $workForm ? $workForm->Company?->name : $partial?->Company?->name,
            'informant'   => count($parts) > 1 ? $parts[0] . ' ' . end($parts) : ($parts[0] ?? null),
            'city'        => $note?->lexp,
            'executedAt'  => $workForm?->date ? Carbon::parse($workForm->date) : null,
            'informedAt'  => $workForm ? $workForm->informed_at : $partial?->supervision_at,
            'adsAt'       => $adsDate,
            'adsLabel'    => \App\Support\Ops\DateLabel::since($adsDays, $clock->businessDays()),
            'dueAt'       => $deadline['dueAt'],
            'dueDays'     => $deadline['days'],
            'dueTone'     => $deadline['tone'],
            'dueLabel'    => $this->dueLabel($deadline['days'], $deadline['unit']),
            'dueHint'     => $deadline['hint'],
            'status'      => (int) $list->status,
            'statusLabel' => Notestatus::status($list->status)->status,
            'statusTone'  => Tone::forProductionStatus((int) $list->status),
            'blocked'     => (bool) $list->block,
            'canceled'    => $canceled,
            // Informe cancelado: a atividade não tem o que executar. Só finalizar (por cancelamento).
            'canFinish' => $canceled !== null && !$list->completed,
            'canAct'    => $canceled === null && !$list->block && !$blockedByWaiting && !$list->completed,
            'canReturn' => $canceled === null && !$list->completed && (bool) ($list->partial && !$workForm),
            'sap'       => ReportSapPending::badge($list, WorkReportFlowProduction::STAGE_PAYMENT),
            // "Comparar ADS" (docs/ads/COMPONENTES_ADS.md): toda linha de informe final, em qualquer situação (D5, cancelado, legado:
            // processa sob demanda). Parcial não tem. Não trava o encerramento.
            'adsCompare' => !$partial && $workForm ? (int) $workForm->id : null,
        ];
    }

    /**
     * Prazo de medição (também usado pela Lista para Medição): Parcial conta da aprovação do engenheiro, Final da entrega da ADS.
     *
     * @return array{dueAt: ?Carbon, days: ?int, tone: string, hint: string, unit: string}
     */
    /**
     * Medição da D5 de 2º ciclo (retorno para liberar a carta): o MESMO ciclo parametrizado do Informe Final
     * (`payment.accompany_deadline.final`), contado da CONCLUSÃO da D5 pela parceira (`five_notes.completed_at`) em vez da ADS.
     * Só o 2º ciclo usa esta base; o 1º ciclo segue `deadline()`.
     */
    public function d5Deadline(?\App\Models\FiveNote $five): array
    {
        $config   = SicodeRules::paymentAccompanyDeadline('final');
        $business = $config['business_days'];

        return $this->deadlineFrom($five?->completed_at, $config['days'], $business, 'conclusão da D5 pela parceira (2º ciclo)');
    }

    public function deadline($partial, $adsAt, bool $tacit): array
    {
        $config = SicodeRules::paymentAccompanyDeadline($partial ? 'partial' : 'final');
        $basis  = $partial ? 'aprovação do engenheiro' : ($tacit ? 'ADS tácita (data em que foi gerada, dia seguinte ao vencimento)' : 'entrega da ADS do informe');

        return $this->deadlineFrom($partial ? $partial->decision_at : $adsAt, $config['days'], $config['business_days'], $basis);
    }

    /** Vencimento a partir de uma base (dias úteis ou corridos), com a dica que diz a regra e a base. */
    private function deadlineFrom($base, int $days, bool $business, string $basis): array
    {
        $unit = $business ? 'úteis' : 'corridos';
        $rule = $days . ' dias ' . $unit;

        if (!$base) {
            return [
                'dueAt' => null,
                'days'  => null,
                'tone'  => 'muted',
                'unit'  => $unit,
                'hint'  => 'Sem data de ' . $basis . ': o prazo (' . $rule . ') não começou',
            ];
        }

        $dueAt = $this->policy->dueAtIn(Carbon::parse($base), $days, $business);
        $left  = $this->policy->remainingIn($dueAt, $business);

        return [
            'dueAt' => $dueAt,
            'days'  => $left,
            'tone'  => Deadline::remaining($left, self::WARN_UNTIL),
            'unit'  => $unit,
            'hint'  => $this->remainingText($left, $business) . ' · ' . $rule . ' após a ' . $basis . ' (' . Carbon::parse($base)->format('d/m/Y') . '); verde acima de ' . self::WARN_UNTIL . ' dias, âmbar nos últimos ' . self::WARN_UNTIL . ', vermelho vencido',
        ];
    }

    private function d5($five): ?array
    {
        if (!$five) {
            return null;
        }

        return $five->is_supervisioned
            ? ['tone' => 'green', 'hint' => 'D5 fiscalizada: liberar carta']
            : ['tone' => 'blue', 'hint' => 'Gerar D5 e reter carta'];
    }

    private function order($order): array
    {
        $operations = $order->Operations ?? collect();
        $status     = fn (string $op) => ($match = $operations->firstWhere('operacao', $op)) && !empty($match->status)
            ? explode(' ', $match->status)[0]
            : null;
        $pep = $order->Pep?->disponivel;

        return [
            'ordem' => $order->ordem,
            'op30'  => $status('0030'),
            'op40'  => $status('0040'),
            'op50'  => $status('0050'),
            'pep'   => $order->pep,
            'saldo' => $pep === null ? null : (float) $pep,
        ];
    }

    public function dueLabel(?int $days, string $unit): ?string
    {
        return \App\Support\Ops\DateLabel::left($days, $unit === 'úteis');
    }

    private function remainingText(int $days, bool $business): string
    {
        $abs = abs($days);
        // Atraso é em dias corridos; só o que falta segue a regra (úteis ou corridos).
        $unit = $business && $days > 0 ? ($abs === 1 ? 'dia útil' : 'dias úteis') : ($abs === 1 ? 'dia' : 'dias');

        return match (true) {
            $days === 0 => 'Vence hoje',
            $days > 0   => 'Vence em ' . $abs . ' ' . $unit,
            default     => 'Venceu há ' . $abs . ' ' . $unit,
        };
    }
}
