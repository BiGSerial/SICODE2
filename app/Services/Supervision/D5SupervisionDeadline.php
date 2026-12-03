<?php

namespace App\Services\Supervision;

use App\Models\{FiveNote, Production};
use App\Support\Ops\DateLabel;
use App\Support\SicodeRules;
use Carbon\Carbon;

/**
 * Prazo da fiscalização de uma D5 (Lista e Controle de Fiscalização): o MESMO ciclo parametrizado da atividade (despacho fiscal +
 * fiscalização do Processo Pós-Obra, `post_work_process.limits`, dias úteis ou corridos — `SupervisionDueWindow`, a regra da Lista),
 * contado a partir da CONCLUSÃO da D5 pela parceira (`five_notes.completed_at`, gravada ao concluir a D5) em vez do informe. Também diz
 * quanto a D5 levou da conclusão até ser despachada para a fiscalização. O SQL da lista usa a mesma base (`SupervisionDueWindow::baseSql`).
 */
class D5SupervisionDeadline
{
    public function __construct(private readonly SupervisionDueWindow $window)
    {
    }

    /**
     * D5 DESTE informe: a vinculada no despacho cujo informe é o da linha; senão a vinculada (a concluída mais recente); senão a D5 do
     * próprio informe.
     */
    public function fiveNoteFor(Production $production): ?FiveNote
    {
        $workReport = $production->WorkReportFlowProductions?->first()?->WorkReport;
        $linked     = $production->relationLoaded('fiveNotes') ? $production->fiveNotes : $production->fiveNotes()->get();
        $ofReport   = $workReport ? $linked->where('work_report_id', $workReport->id) : collect();
        $pick       = fn ($fives) => $fives->filter(fn (FiveNote $f) => $f->completed_at)->sortByDesc('completed_at')->first() ?? $fives->first();

        return $pick($ofReport) ?? $pick($linked) ?? $workReport?->FiveNote;
    }

    /** Linha do Controle (uma produção de fiscalização da D5). */
    public function for(Production $production, ?FiveNote $five = null): ?array
    {
        return $this->forFiveNote($five ?? $this->fiveNoteFor($production), (bool) $production->completed, $production->dispatch_at);
    }

    /**
     * @return array{completedAt: Carbon, dueAt: Carbon, left: ?int, business: bool, tone: string, sub: string, hint: string, dispatchLag: ?int}|null
     *         null quando a D5 não tem data de conclusão
     */
    public function forFiveNote(?FiveNote $five, bool $done = false, $dispatchAt = null): ?array
    {
        if (!$five?->completed_at) {
            return null;
        }

        $completedAt = Carbon::parse($five->completed_at);
        $due         = $this->window->due($completedAt->copy()->startOfDay());
        $dispatchLag = $dispatchAt ? (int) $completedAt->copy()->startOfDay()->diffInDays(Carbon::parse($dispatchAt)->startOfDay(), false) : null;

        $hint = 'D5 concluída pela parceira em ' . $completedAt->format('d/m/Y') . '. Prazo da fiscalização: ' . self::ruleText()
            . ' a partir da conclusão da D5 (vence ' . $due['at']->format('d/m/Y') . ').'
            . ($dispatchLag !== null ? ' Despachada para a fiscalização ' . DateLabel::since(max(0, $dispatchLag)) . ' depois da conclusão.' : '')
            . ($done ? ' Fiscalização já finalizada.' : '');

        return [
            'completedAt' => $completedAt,
            'dueAt'       => $due['at'],
            'left'        => $done ? null : $due['left'],
            'business'    => $due['business'],
            'tone'        => $done ? 'muted' : $due['tone'],
            'sub'         => $done ? 'fiscalizada' : (string) DateLabel::left($due['left'], $due['business']),
            'hint'        => $hint,
            'dispatchLag' => $dispatchLag,
        ];
    }

    /** "5 dias úteis (despacho fiscal 2 + fiscalização 3)". */
    public static function ruleText(): string
    {
        return SupervisionDueWindow::days() . ' ' . SicodeRules::postWorkProcessDayUnit()
            . ' (despacho fiscal ' . SicodeRules::postWorkProcessLimit('fiscal_dispatch') . ' + fiscalização ' . SicodeRules::postWorkProcessLimit('fiscalization') . ')';
    }
}
