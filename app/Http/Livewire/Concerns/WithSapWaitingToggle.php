<?php

namespace App\Http\Livewire\Concerns;

use App\Models\Production;
use App\Support\Ops\{ReportSapPending, SapUnchanged};
use Illuminate\Database\Eloquent\Builder;

/**
 * Acompanhamentos (Desenho, Análises, Pré-análise, Cadastro, Incorporação, Reverso, Medição, Fiscalização, Publicação): a finalizada fica
 * na fila de quem fez até o SAP mudar/confirmar. Muitas vezes é só espera, então o usuário pode esconder essas linhas
 * (`?ocultar_finalizadas=1`); escondidas, o botão diz quantas são e quantas já estão vermelhas (24 h ou mais). O componente precisa de
 * `$service` (Service). A regra de "aguarda o SAP" de cada atividade é um `$hold` que recebe a consulta de `productions` (com `notes`
 * ligada) e põe as condições da finalizada que ainda fica.
 */
trait WithSapWaitingToggle
{
    public bool $hideSapWaiting = false;

    public function toggleSapWaiting(): void
    {
        $this->hideSapWaiting = !$this->hideSapWaiting;
        $this->resetPage();
    }

    /** Medição (0050), Fiscalização (0030) e Publicação (0020): espera a operação confirmada nas ordens do informe. */
    protected function reportSapHold(string $stage): \Closure
    {
        return fn (Builder $done) => SapUnchanged::inServicePile($done->whereRaw(ReportSapPending::sql($stage)), $this->service);
    }

    /** Atividades por nota: espera o SAP mudar de status. */
    protected function noteSapHold(): \Closure
    {
        return fn (Builder $done) => SapUnchanged::applyNoteHold($done, $this->service);
    }

    /** Fila do usuário: abertas e, se não estiverem escondidas, as finalizadas que ainda esperam o SAP. */
    protected function sapWaitingScope(Builder $query, string|\Closure $hold): Builder
    {
        $hold = is_string($hold) ? $this->reportSapHold($hold) : $hold;

        return $query->where(fn ($q) => $q->where('productions.completed', false)
            ->when(!$this->hideSapWaiting, fn ($w) => $w->orWhere(fn ($done) => $hold($done))));
    }

    /** @return array{total: int, late: int} finalizadas do usuário que esperam o SAP (todas, sem os filtros da tela) */
    protected function sapWaitingCounts(string|\Closure $hold, string|int $userId): array
    {
        $hold  = is_string($hold) ? $this->reportSapHold($hold) : $hold;
        $query = Production::query()->join('notes', 'productions.note_id', '=', 'notes.id')
            ->where('productions.service_id', $this->service->uuid)->where('productions.user_id', $userId)->where('productions.completed', true);

        $row = $hold($query)->toBase()
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN productions.completed_at IS NULL OR productions.completed_at <= ? THEN 1 ELSE 0 END) AS late', [now()->subHours(SapUnchanged::PENDING_HOURS)])
            ->first();

        return ['total' => (int) ($row->total ?? 0), 'late' => (int) ($row->late ?? 0)];
    }
}
