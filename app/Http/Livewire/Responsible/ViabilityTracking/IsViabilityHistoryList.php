<?php

namespace App\Http\Livewire\Responsible\ViabilityTracking;

use App\Exports\Viability\HistoricReport;
use App\Models\Viability;
use App\Services\Viability\ViabilityTrackingProfile;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\WithPagination;

/**
 * Histórico de viabilidade do Responsável e da Engenharia (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10).
 * O componente só diz o perfil (`trackingProfile()`); escopo, filtros, período, Excel e view são os mesmos.
 */
trait IsViabilityHistoryList
{
    use WithPagination;
    use WithViabilityTrackingFilters;

    /** Colunas de data aceitas no período. */
    private static array $historyDateColumns = ['sended_at', 'returned_at', 'completed_at'];

    public $date_in = '';

    public $date_out = '';

    public $month = '';

    public $dateBy = 'sended_at';

    protected function getListeners(): array
    {
        return ['refresh_list' => '$refresh'];
    }

    protected function queryString(): array
    {
        return [
            'search'   => ['except' => '', 'as' => 'buscar'],
            'page'     => ['except' => 1, 'as' => 'p'],
            'perPage'  => ['except' => 50, 'as' => 'pp'],
            'dateBy'   => ['except' => 'sended_at', 'as' => 'por'],
            'date_in'  => ['except' => '', 'as' => 'de'],
            'date_out' => ['except' => '', 'as' => 'ate'],
            'filters'  => ['except' => [], 'as' => 'f'],
        ];
    }

    public function mount(): void
    {
        $this->authorizeTracking();

        $this->filters  = $this->normalizeFilters((array) $this->filters);
        $this->dateBy   = $this->validDateBy($this->dateBy);
        $this->date_in  = $this->validDate($this->date_in);
        $this->date_out = $this->validDate($this->date_out);
    }

    private function validDateBy($column): string
    {
        return in_array($column, self::$historyDateColumns, true) ? $column : 'sended_at';
    }

    private function validDate($value): string
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    public function updatedDateBy(): void
    {
        $this->dateBy = $this->validDateBy($this->dateBy);
        $this->resetPage();
    }

    public function updatedDateIn(): void
    {
        $this->date_in = $this->validDate($this->date_in);
        $this->resetPage();
    }

    public function updatedDateOut(): void
    {
        $this->date_out = $this->validDate($this->date_out);
        $this->resetPage();
    }

    /** Mês de referência preenche o período (só Engenharia, como na tela legada). */
    public function updatedMonth(): void
    {
        if (!$this->canTracking('month') || !preg_match('/^\d{4}-\d{2}$/', (string) $this->month)) {
            $this->month = '';

            return;
        }

        $this->date_in  = Carbon::parse($this->month . '-01')->startOfMonth()->format('Y-m-d');
        $this->date_out = Carbon::parse($this->month . '-01')->endOfMonth()->format('Y-m-d');
        $this->resetPage();
    }

    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->multinotas    = [];
        $this->advanceSearch = '';
        $this->month         = '';
        $this->date_in       = '';
        $this->date_out      = '';
        $this->dateBy        = 'sended_at';
        $this->clearListFilters();
    }

    private function hasHistoryCriteria(): bool
    {
        return $this->hasTrackingCriteria() || $this->date_in || $this->date_out;
    }

    /** Escopo da tela legada: superadm vê tudo; os demais, as viabilidades das empresas do usuário. */
    protected function visibleViabilities(): Builder
    {
        $query = Viability::query();
        $user  = auth()->user();

        if (!$user->superadm) {
            $companyIds = $user->Companies->pluck('id')
                ->push($user->company_id)
                ->filter()
                ->map(fn ($id) => (string) $id)
                ->unique()
                ->values()
                ->all();

            $companyIds ? $query->whereIn('viabilities.company_id', $companyIds) : $query->whereRaw('0 = 1');
        }

        return $query;
    }

    /** Uma consulta só para tela e Excel. */
    protected function historyQuery(): Builder
    {
        $query  = $this->applyTrackingSearch($this->visibleViabilities());
        $column = 'viabilities.' . $this->validDateBy($this->dateBy);

        if ($this->date_in && $this->date_out) {
            $query->whereBetween($column, [$this->date_in, $this->date_out]);
        } elseif ($this->date_in) {
            $query->where($column, '>=', $this->date_in);
        } elseif ($this->date_out) {
            $query->where($column, '<=', $this->date_out);
        }

        $this->applyTrackingFilters($query);

        // Ordem de cada tela legada: Responsável = concluídas mais recentes primeiro; Engenharia = pela data do período, crescente.
        return ViabilityTrackingProfile::normalize($this->trackingProfile()) === ViabilityTrackingProfile::ENGINEER
            ? $query->orderBy($column)->orderBy('viabilities.id')
            : $query->orderByDesc('viabilities.completed_at')->orderBy('viabilities.id');
    }

    public function export_excel()
    {
        $this->authorizeTracking();

        $rows = $this->historyQuery()
            ->orderByDesc('viabilities.sended_at')
            ->with(['Note:id,note,rubrica,lexp', 'Note.Orders:id,note_id,ordem', 'Justification', 'Company:id,name'])
            ->get();

        return (new HistoricReport($rows))->download(date('YmdHis-') . 'HistViabExport.xlsx');
    }

    public function render()
    {
        $lists = $this->historyQuery()
            ->paginate($this->perPage);

        $lists->getCollection()->load(array_merge($this->trackingRowRelations(), ['Justification']));

        return view('livewire.responsible.viability-tracking.history', [
            'lists'        => $lists,
            'tacitFileIds' => $this->tacitFileIdsFor($lists),
            'hasCriteria'  => $this->hasHistoryCriteria(),
            'area'         => ViabilityTrackingProfile::area($this->trackingProfile()),
            'listRoute'    => route(ViabilityTrackingProfile::route($this->trackingProfile(), 'viab_list')),
        ]);
    }
}
