<?php

namespace App\Http\Livewire\Concerns;

use App\Services\Ops\DueWindow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Vencimento da atividade numa lista (Medição, Fiscalização…): cartões e atalhos No prazo · Vencendo · Vencidos que ligam e desligam
 * independentes (`prazos`, na URL `prazo[]`), cabeçalho "Vencimento" que ordena crescente → decrescente → padrão (`sortDue`, na URL
 * `venc`) e o id como último critério, para as linhas não trocarem de lugar quando o resto empata. Tudo no banco (`DueWindow`).
 * O componente diz a regra (`dueWindow()`) e o desempate (`dueTieColumns()`).
 */
trait WithDueWindow
{
    /** @var array<int, string> Sem tipo: a URL antiga (`?prazo=vencido`) traz texto; `normalizeDueWindow()` acerta. */
    public $prazos = [];

    /** '' (ordem padrão da lista), 'asc' ou 'desc'. */
    public string $sortDue = '';

    abstract protected function dueWindow(): DueWindow;

    /** @return array<int, string> */
    protected function dueTieColumns(): array
    {
        return ['notes.id'];
    }

    public function togglePrazo(string $key): void
    {
        if (!array_key_exists($key, DueWindow::PRAZOS)) {
            return;
        }

        $this->prazos = in_array($key, (array) $this->prazos, true)
            ? array_values(array_diff((array) $this->prazos, [$key]))
            : array_values(array_intersect(array_keys(DueWindow::PRAZOS), [...(array) $this->prazos, $key]));

        $this->afterDueWindowChanged();
    }

    public function sortByDue(): void
    {
        $this->sortDue = match ($this->sortDue) {
            ''      => 'asc',
            'asc'   => 'desc',
            default => '',
        };

        $this->afterDueWindowChanged();
    }

    /** Normaliza o que veio da URL (inclusive o `?prazo=vencido` antigo, de um valor só). */
    protected function normalizeDueWindow(): void
    {
        $this->prazos  = array_values(array_intersect(array_keys(DueWindow::PRAZOS), array_map('strval', (array) $this->prazos)));
        $this->sortDue = in_array($this->sortDue, ['asc', 'desc'], true) ? $this->sortDue : '';
    }

    /** Filtro dos atalhos e ordenação pelo vencimento; sem ordenação pelo vencimento, só o desempate (depois da ordem da lista). */
    protected function applyDueWindow(Builder $query): Builder
    {
        $window = $this->dueWindow();
        $window->filter($query, (array) $this->prazos);

        if ($this->sortDue !== '') {
            return $window->orderBy($query, $this->sortDue, $this->dueTieColumns());
        }

        foreach ($this->dueTieColumns() as $column) {
            $query->orderBy($column, 'ASC');
        }

        return $query;
    }

    /**
     * Contagem dos cartões no recorte atual SEM o filtro de prazo (os cartões mostram quanto há em cada faixa). Cache curto por recorte:
     * trocar de página ou ordenar não paga a contagem de novo.
     *
     * @return array{no_prazo: int, vencendo: int, vencido: int, sem_prazo: int}
     */
    protected function dueCounts(Builder $recorte): array
    {
        $key = 'due-counts:' . static::class . ':' . md5($recorte->toSql() . json_encode($recorte->getBindings()) . now()->toDateString());

        return Cache::remember($key, 60, fn () => $this->dueWindow()->counts($recorte));
    }

    /** Linha já apresentada (com `due.tone` ou `dueTone`) passa no filtro dos atalhos ligados? */
    protected function rowMatchesPrazos(array $row): bool
    {
        if (!$this->prazos) {
            return true;
        }

        $tones = array_map(fn ($key) => DueWindow::PRAZOS[$key]['tone'], (array) $this->prazos);

        return in_array($row['due']['tone'] ?? $row['dueTone'] ?? null, $tones, true);
    }

    protected function afterDueWindowChanged(): void
    {
        if (property_exists($this, 'selected')) {
            $this->selected = [];
        }

        foreach (['selectall', 'selectAll'] as $flag) {
            if (property_exists($this, $flag)) {
                $this->{$flag} = false;
            }
        }

        $this->resetPage();
    }
}
