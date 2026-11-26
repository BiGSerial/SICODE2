<?php

namespace App\Http\Livewire\Quality;

use App\Enum\QualityProcessStatus;
use App\Http\Livewire\Quality\Concerns\WithQualityListFilters;
use App\Models\QualityProcess;
use App\Services\Quality\{QualityNoteFilters, QualityQueues};
use Illuminate\Database\Eloquent\Builder;
use Livewire\{Component, WithPagination};

/**
 * Filas da Gestão (Em andamento, Aguardando N2, …) e Histórico da Qualidade, no padrão de listas operacionais
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md, variante de controle: sem ação em lote).
 * `mode` = queue | history. Na fila, `fila` escolhe a definição de QualityQueues; no histórico, `situacao` filtra o status.
 */
class Processes extends Component
{
    use WithPagination;
    use WithQualityListFilters;

    public const PER_PAGE = 25;

    protected $paginationTheme = 'bootstrap';

    public string $mode = 'queue';

    public string $fila = '';

    public string $status = '';

    public function queryString(): array
    {
        return $this->qualityQueryString() + [
            'fila'   => ['except' => ''],
            'status' => ['except' => '', 'as' => 'situacao'],
        ];
    }

    public function mount(string $mode = 'queue', ?string $fila = null): void
    {
        $this->mode = $mode === 'history' ? 'history' : 'queue';
        $this->fila = $this->fila ?: (string) $fila;

        // Links antigos (?status=COMPLETED) continuam funcionando no histórico.
        if ($this->mode === 'history' && $this->status === '' && ($legacy = request()->query('status'))) {
            $this->status = (string) $legacy;
        }
    }

    public function setStatus(string $status): void
    {
        $this->status = $this->status === $status || !QualityProcessStatus::tryFrom($status) ? '' : $status;
        $this->resetPage();
    }

    protected function qualityFilterKeys(): array
    {
        return [...($this->qualityCompanies()->count() > 1 ? ['company'] : []), 'phase', 'rubrica', 'nstats', 'region', 'regional', 'city'];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . auth()->id();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->dtFrom || $this->dtTo || $this->status !== '';
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'dtFrom', 'dtTo', 'status']);
        $this->clearListFilters();
    }

    private function query(QualityQueues $queues): array
    {
        $user  = auth()->user();
        $query = QualityProcess::query()->visibleTo($user)->with(['Note', 'Company', 'CurrentDesigner', 'N1User', 'CompletedBy']);
        $def   = null;

        if ($this->mode === 'queue') {
            [$this->fila, $def] = $queues->apply($query, $user, $this->fila);
        }

        $input   = $this->qualityInput();
        $filters = app(QualityNoteFilters::class);
        $term    = $input['q'] ?? '';

        $query->when($term !== '', fn (Builder $q) => $q->whereHas('Note', fn ($n) => $n->where(fn ($w) => $w->where('note', 'like', "%{$term}%")->orWhere('numPedido', 'like', "%{$term}%")->orWhere('material', 'like', "%{$term}%"))))
            ->when(!empty($input['company_id']), fn (Builder $q) => $q->whereIn('company_id', $input['company_id']))
            ->when(!empty($input['phase']), fn (Builder $q) => $q->whereIn('phase', $input['phase']))
            ->when($this->mode === 'history' && $this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->when($filters->active($input), fn (Builder $q) => $q->whereHas('Note', fn ($n) => $filters->apply($n, $input)));

        return [$query->latest('updated_at'), $def];
    }

    public function render(QualityQueues $queues)
    {
        [$query, $definition] = $this->query($queues);
        $user                 = auth()->user();

        return view('livewire.quality.processes', [
            'processes'    => $query->paginate(self::PER_PAGE),
            'definition'   => $definition,
            'definitions'  => $this->mode === 'queue' ? $queues->definitions($user) : [],
            'counts'       => $this->mode === 'queue' ? $queues->counts($user) : [],
            'multiCompany' => $this->qualityCompanies()->count() > 1,
        ]);
    }
}
