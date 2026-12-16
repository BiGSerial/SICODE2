<?php

namespace App\Http\Livewire\Dispatchs;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\WithNoteListFilters;
use App\Models\{City, Production, Service, User};
use App\Services\Dispatchs\DispatchHistoryRowPresenter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Livewire\{Component, WithPagination};

/**
 * Histórico de despachos de uma atividade: o que o despachante (ou, para o superadm, os despachantes escolhidos) já despachou.
 * Lista de consulta no padrão das listas operacionais (docs/PADRAO_LISTAS_OPERACIONAIS.md): busca simples e em massa, tipo
 * (Nota/OV/Ambos), período do despacho (atalhos ou entre datas) e os filtros das listas de Notas (Empreiteira, Rubrica, Região,
 * Regional, Município) mais Atribuído e Despachante, tudo na URL. Linha pronta no `DispatchHistoryRowPresenter`.
 */
class Historic extends Component
{
    use TextFormatter;
    use WithNoteListFilters {
        WithNoteListFilters::listFilterDefinitions as noteListFilterDefinitions;
        WithNoteListFilters::listFilterOptions as noteListFilterOptions;
    }
    use WithPagination;

    /** Atalhos de período do despacho; `range` = entre datas. Sem atalho = todo o histórico. */
    public const PERIODS = [
        ''      => 'Todos',
        '7d'    => 'Últimos 7 dias',
        '30d'   => 'Últimos 30 dias',
        'month' => 'Mês atual',
        'range' => 'Entre datas',
    ];

    protected $paginationTheme = 'bootstrap';

    public $service;

    public int $perPage = 50;

    public string $search = '';

    /** Tipo: '1' Nota, '2' OV, '' ambos. */
    public string $typeNote = '';

    public string $period = '';

    public ?string $dateFrom = null;

    public ?string $dateTo = null;

    public ?string $advancedSearch = null;

    /** @var array<int, string> */
    public array $multiSearch = [];

    protected $queryString = [
        'search'      => ['except' => '', 'as' => 'buscar'],
        'typeNote'    => ['except' => '', 'as' => 'tipo'],
        'period'      => ['except' => '', 'as' => 'periodo'],
        'dateFrom'    => ['except' => '', 'as' => 'de'],
        'dateTo'      => ['except' => '', 'as' => 'ate'],
        'multiSearch' => ['except' => [], 'as' => 'notas'],
        'page'        => ['except' => 1, 'as' => 'p'],
        'perPage'     => ['except' => 50, 'as' => 'pp'],
        'filters'     => ['except' => [], 'as' => 'f'],
    ];

    public function mount(string $service): void
    {
        $this->service = Service::where('uuid', $service)->firstOrFail();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function updatedTypeNote(): void
    {
        $this->resetPage();
    }

    public function setPeriod(string $period): void
    {
        $this->period = array_key_exists($period, self::PERIODS) ? $period : '';

        if ($this->period !== 'range') {
            $this->dateFrom = null;
            $this->dateTo   = null;
        }

        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->period = 'range';
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->period = 'range';
        $this->resetPage();
    }

    /** Busca em massa: uma nota/OV ou ordem por linha (ou separadas por espaço, vírgula, ponto e vírgula). */
    public function buscarMulti(): void
    {
        if (!trim((string) $this->advancedSearch)) {
            return;
        }

        $this->multiSearch = array_values(array_unique(array_map('trim', $this->formatTextToArray($this->advancedSearch))));

        if ($this->multiSearch) {
            $this->search         = '';
            $this->advancedSearch = null;
            $this->resetPage();
            $this->dispatchBrowserEvent('hideModal');
        }
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->resetPage();
    }

    /** "Limpar filtros": filtros, busca (simples e em massa), tipo e período. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->filters        = [];
        $this->search         = '';
        $this->multiSearch    = [];
        $this->advancedSearch = null;
        $this->typeNote       = '';
        $this->period         = '';
        $this->dateFrom       = null;
        $this->dateTo         = null;
        $this->resetPage();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || $this->search !== '' || $this->multiSearch || $this->typeNote !== '' || $this->period !== '';
    }

    /** Intervalo do período escolhido (`[início, fim]`, cada ponta pode faltar no "entre datas"), ou null sem período. */
    public function periodRange(): ?array
    {
        $today = Carbon::today();

        return match ($this->period) {
            '7d'    => [$today->copy()->subDays(6), $today->copy()->endOfDay()],
            '30d'   => [$today->copy()->subDays(29), $today->copy()->endOfDay()],
            'month' => [$today->copy()->startOfMonth(), $today->copy()->endOfDay()],
            'range' => ($this->dateFrom || $this->dateTo) ? [
                $this->dateFrom ? Carbon::parse($this->dateFrom)->startOfDay() : null,
                $this->dateTo ? Carbon::parse($this->dateTo)->endOfDay() : null,
            ] : null,
            default => null,
        };
    }

    protected function listFilterDefinitions(): array
    {
        $definitions = $this->noteListFilterDefinitions() + [
            'assigned' => ['label' => 'Atribuído'],
        ];

        if ($this->isSuperAdmin()) {
            $definitions['dispatcher'] = ['label' => 'Despachante'];
        }

        return $definitions;
    }

    protected function listFilterOptions(): array
    {
        $options = $this->noteListFilterOptions() + [
            'assigned' => $this->rememberFilterOptions('assigned', fn () => $this->userOptions('user_id')),
        ];

        if ($this->isSuperAdmin()) {
            $options['dispatcher'] = $this->rememberFilterOptions('dispatcher', fn () => $this->userOptions('dispatch_by'));
        }

        return $options;
    }

    /** As opções dependem da atividade e de quem vê (o despachante comum só vê o que ele despachou). */
    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->service->uuid . ':' . ($this->isSuperAdmin() ? 'all' : auth()->id());
    }

    public function getListsProperty()
    {
        return $this->baseQuery()
            ->with([
                'Note:id,note,rubrica,material',
                'User:id,name,company_id',
                'User.Company:id,name',
                'Dispatcher:id,name,company_id',
                'Dispatcher.Company:id,name',
                'Att:id,name,company_id',
                'Att.Company:id,name',
                'Company:id,name',
                'Analise:id,production_id,conclusion',
            ])
            ->select([
                'productions.id',
                'productions.note_id',
                'productions.user_id',
                'productions.company_id',
                'productions.dispatch_by',
                'productions.att_by',
                'productions.dispatch_at',
                'productions.att_at',
                'productions.completed_at',
                'productions.completed',
                'productions.rejected',
                'productions.status',
                'productions.stopped',
                'productions.d5',
                'productions.transferred',
            ])
            ->orderByDesc('productions.dispatch_at')
            ->orderByDesc('productions.id')
            ->paginate($this->perPage);
    }

    private function baseQuery(): Builder
    {
        $search    = trim($this->search);
        $range     = $this->periodRange();
        $rubricas  = $this->filterValues('rubrica');
        $cityCodes = $this->locationCityCodes();
        $multi     = $this->multiSearch;
        $typeNote  = $this->typeNote;

        return Production::query()
            ->where('productions.service_id', $this->service->uuid)
            ->whereNotNull('productions.dispatch_at')
            ->whereIn('productions.dispatch_by', $this->visibleDispatcherIds())
            ->when($this->filterValues('assigned'), fn ($q, $users) => $q->whereIn('productions.user_id', $users))
            ->when($this->filterValues('company'), fn ($q, $companies) => $q->whereIn('productions.company_id', $companies))
            ->when($range && $range[0], fn ($q) => $q->where('productions.dispatch_at', '>=', $range[0]))
            ->when($range && $range[1], fn ($q) => $q->where('productions.dispatch_at', '<=', $range[1]))
            ->when($typeNote !== '' || $rubricas || $cityCodes !== null, function ($q) use ($typeNote, $rubricas, $cityCodes) {
                $q->whereHas('Note', function (Builder $note) use ($typeNote, $rubricas, $cityCodes) {
                    $note->when($typeNote !== '', fn ($n) => $n->where('type_note', $typeNote))
                        ->when($rubricas, fn ($n) => $n->whereIn('rubrica', $rubricas))
                        ->when($cityCodes !== null, fn ($n) => $n->whereIn('nexp', $cityCodes));
                });
            })
            ->when($multi, function ($q) use ($multi) {
                $q->where(function (Builder $nested) use ($multi) {
                    $nested->whereHas('Note', fn (Builder $note) => $note->whereIn('note', $multi))
                        ->orWhereHas('Note.Orders', fn (Builder $order) => $order->whereIn('ordem', $multi));
                });
            })
            ->when($search !== '', function ($q) use ($search) {
                $q->whereHas('Note', function (Builder $note) use ($search) {
                    $note->where(function (Builder $n) use ($search) {
                        $n->where('note', 'like', '%' . $search . '%')
                            ->orWhere('material', 'like', '%' . $search . '%')
                            ->orWhere('rubrica', 'like', '%' . $search . '%');
                    });
                });
            });
    }

    /** Municípios (código `nexp`) da Região / Regional / Município marcados, ou null sem filtro de localidade. */
    private function locationCityCodes(): ?array
    {
        $region   = $this->filterValues('region');
        $regional = $this->filterValues('regional');
        $city     = $this->filterValues('city');

        if (!$region && !$regional && !$city) {
            return null;
        }

        return City::query()
            ->when($region, fn ($q) => $q->whereIn('regiao', $region))
            ->when($regional, fn ($q) => $q->whereIn('baseConstrucao', $regional))
            ->when($city, fn ($q) => $q->whereIn('rdMunicipio', $city))
            ->pluck('rdMunicipio')->filter()->unique()->values()->all();
    }

    /** O despachante vê os próprios despachos; o superadm vê os dos despachantes filtrados (sem filtro, os dele). */
    private function visibleDispatcherIds(): array
    {
        $chosen = $this->isSuperAdmin() ? $this->filterValues('dispatcher') : [];

        return $chosen ?: [(string) auth()->id()];
    }

    private function isSuperAdmin(): bool
    {
        return (bool) auth()->user()?->can('superadm');
    }

    /** Usuários que aparecem na coluna `$column` (`user_id` = atribuído, `dispatch_by` = despachante), inativos marcados. */
    private function userOptions(string $column): array
    {
        return User::withTrashed()
            ->whereIn('id', function ($q) use ($column) {
                $q->select($column)
                    ->from('productions')
                    ->where('service_id', $this->service->uuid)
                    ->whereNotNull($column)
                    ->whereNotNull('dispatch_at')
                    ->when(!$this->isSuperAdmin(), fn ($q) => $q->where('dispatch_by', auth()->id()));
            })
            ->orderBy('name')
            ->get(['id', 'name', 'deleted_at'])
            ->map(fn (User $user) => ['v' => (string) $user->id, 'l' => $user->name . ($user->trashed() ? ' (inativo)' : '')])
            ->all();
    }

    public function render()
    {
        $lists     = $this->lists;
        $presenter = app(DispatchHistoryRowPresenter::class);

        return view('livewire.dispatchs.historic', [
            'lists' => $lists,
            'rows'  => $lists->getCollection()->map(fn (Production $production) => $presenter->present($production)),
        ]);
    }
}
