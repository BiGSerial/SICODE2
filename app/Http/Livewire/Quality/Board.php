<?php

namespace App\Http\Livewire\Quality;

use App\Http\Livewire\Quality\Concerns\WithQualityListFilters;
use App\Services\Quality\{QualityBoard, QualityBulkSearch};
use Illuminate\Support\Collection;
use Livewire\{Component, WithPagination};

/**
 * Abas de trabalho do N1 (Minhas obras) e do N2 (Decisões), no padrão de listas operacionais
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md): busca, filtros e ordenação na URL; tabela .ops-table; seleção em lote.
 * As ações em lote continuam postando nas rotas do controller (n1.dispatch / n1.reassign), com a mesma regra do fluxo.
 */
class Board extends Component
{
    use WithPagination;
    use WithQualityListFilters;

    public const PER_PAGE = 20;

    public const ORDERS = ['antigas' => 'Mais antigas primeiro', 'recentes' => 'Mais recentes primeiro', 'nota' => 'Por Nota'];

    protected $paginationTheme = 'bootstrap';

    /** n1 | n2 */
    public string $level = 'n1';

    public string $tab = '';

    public string $ordem = 'antigas';

    public function queryString(): array
    {
        return $this->qualityQueryString() + ['ordem' => ['except' => 'antigas', 'as' => 'ordem']];
    }

    public function mount(string $level, string $tab): void
    {
        $this->level = $level === 'n2' ? 'n2' : 'n1';
        $this->tab   = $tab;
        $this->ordem = isset(self::ORDERS[$this->ordem]) ? $this->ordem : 'antigas';
    }

    public function updatingOrdem(): void
    {
        $this->resetPage();
    }

    protected function qualityFilterKeys(): array
    {
        $keys = $this->companies()->count() > 1 ? ['company'] : [];

        if (!($this->level === 'n1' && $this->tab === 'despachar')) {
            $keys = [...$keys, 'designer', 'phase'];
        }

        return [...$keys, 'rubrica', 'nstats', 'region', 'regional', 'city'];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->level . ':' . auth()->id();
    }

    protected function qualityDesigners(): Collection
    {
        return collect($this->context()['designers'] ?? [])->flatten(1)->unique('id')->sortBy('name')->values();
    }

    private function definitions(): array
    {
        return $this->level === 'n2' ? QualityBoard::N2_TABS : QualityBoard::N1_TABS;
    }

    private function bulkScope(): string
    {
        return $this->level . '.' . $this->tab;
    }

    private ?array $contextMemo = null;

    private function context(): array
    {
        return $this->contextMemo ??= $this->level === 'n1' ? app(QualityBoard::class)->n1Context(auth()->user()) : ['companies' => $this->qualityCompanies()];
    }

    private function companies(): Collection
    {
        return collect($this->context()['companies'] ?? []);
    }

    /** Entrada da consulta (a mesma que o despacho "todas do filtro" recebe em `filter_query`). */
    public function boardInput(): array
    {
        return $this->qualityInput() + ['ordem' => $this->ordem];
    }

    public function render(QualityBoard $board, QualityBulkSearch $bulk)
    {
        $user  = auth()->user();
        $tabs  = $board->tabs($user, $this->definitions());
        $notes = $bulk->get($this->bulkScope());
        $query = $board->listQuery($user, $this->definitions(), $this->tab, $this->boardInput() + ['notes' => $notes]);
        $rows  = $query->paginate(self::PER_PAGE);

        $found  = $notes ? (clone $query)->reorder()->with('Note:id,note,numPedido')->get()->flatMap(fn ($p) => [$p->Note?->note, $p->Note?->numPedido])->filter() : collect();
        $report = $notes ? $bulk->missingReport($notes, $found, $user) : [];

        return view('livewire.quality.board', [
            'rows'        => $rows,
            'tabs'        => $tabs,
            'current'     => $tabs[$this->tab],
            'companies'   => $this->companies(),
            'context'     => $this->context(),
            'bulkScope'   => $this->bulkScope(),
            'bulkNotes'   => $notes,
            'bulkReport'  => $report,
            'filterQuery' => http_build_query($this->boardInput()),
        ]);
    }
}
