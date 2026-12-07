<?php

namespace App\Http\Livewire\D5\Concerns;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\WithListFilters;
use App\Models\{City, Company, Note};
use App\Services\D5\WaitingResolution\{D5ResolutionProfile, D5ResolutionQuery, D5ResolutionRowPresenter};
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\WithPagination;

/**
 * Base da lista "Notas D5 aguardando resolução" (Responsável e Engenharia), no padrão de listas operacionais
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md). O componente só diz o perfil (`profile()`); o que o perfil não libera é ignorado
 * aqui (etapa, Meta/Passivo, período por conclusão, Rubrica), mesmo vindo pela URL ou por chamada direta.
 *
 * Trait Livewire não declara `$queryString` nem `$listeners`: usa `queryString()` e `getListeners()`.
 */
trait ListsD5AwaitingResolution
{
    use TextFormatter;
    use WithListFilters {
        afterListFiltersChanged as private afterD5ListFiltersChanged;
    }
    use WithPagination;

    public $perPage = 100;

    public $search = '';

    public $advanceSearch = '';

    /** Busca em massa já separada (nota ou D5). */
    public array $multiSearch = [];

    /** Tipo da nota: '' ambos, '1' Nota, '2' OV. */
    public $type = '';

    /** Etapa escolhida (só Engenharia). */
    public $statusFilter = '';

    /** Meta / Passivo (só Engenharia): '' ambos, 'meta', 'passive'. */
    public $passiveMode = '';

    /** Período por: dispatch | completed | both (só Engenharia escolhe; o Responsável é sempre pelo despacho). */
    public $periodColumn = 'dispatch';

    public $periodFrom = '';

    public $periodTo = '';

    public array $selected = [];

    abstract protected function profile(): D5ResolutionProfile;

    /** Quantidades por página oferecidas no rodapé. */
    public function perPageSizes(): array
    {
        return [25, 50, 100, 200, 500];
    }

    protected function queryString(): array
    {
        $query = [
            'search'     => ['except' => '', 'as' => 'buscar'],
            'type'       => ['except' => '', 'as' => 'tipo'],
            'periodFrom' => ['except' => '', 'as' => 'de'],
            'periodTo'   => ['except' => '', 'as' => 'ate'],
            'filters'    => ['except' => [], 'as' => 'f'],
            'page'       => ['except' => 1, 'as' => 'p'],
            'perPage'    => ['except' => 100, 'as' => 'pp'],
        ];

        if ($this->profile()->isEngineer()) {
            $query += [
                'statusFilter' => ['except' => '', 'as' => 'status'],
                'passiveMode'  => ['except' => '', 'as' => 'passivo'],
                'periodColumn' => ['except' => 'dispatch', 'as' => 'periodo'],
            ];
        }

        return $query;
    }

    protected function getListeners()
    {
        return array_merge(parent::getListeners(), [
            'refresh_list' => '$refresh',
            'getCopy'      => 'copyDone',
        ]);
    }

    /** Valida o que veio da URL: valor fora do perfil volta ao padrão. Chamar no `mount()` do componente. */
    protected function bootD5Criteria(): void
    {
        $this->filters = $this->normalizeFilters($this->filters);
        $this->normalizeD5Criteria();
    }

    private function normalizeD5Criteria(): void
    {
        $profile = $this->profile();

        $this->type         = in_array((string) $this->type, ['1', '2'], true) ? (string) $this->type : '';
        $this->statusFilter = $profile->allowsStage((string) $this->statusFilter) ? (string) $this->statusFilter : '';
        $this->passiveMode  = $profile->canFilterPassive() && in_array((string) $this->passiveMode, ['meta', 'passive'], true) ? (string) $this->passiveMode : '';
        $this->periodColumn = $profile->canChoosePeriodColumn() && in_array((string) $this->periodColumn, ['completed', 'both'], true) ? (string) $this->periodColumn : 'dispatch';
        $this->periodFrom   = $this->validDate($this->periodFrom);
        $this->periodTo     = $this->validDate($this->periodTo);
        $this->perPage      = in_array((int) $this->perPage, $this->perPageSizes(), true) ? (int) $this->perPage : 100;
    }

    private function validDate(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }

    // ---------- Consulta ----------

    protected function d5Query(): D5ResolutionQuery
    {
        return new D5ResolutionQuery($this->profile(), auth()->user());
    }

    /** Critérios da tela, no formato do D5ResolutionQuery (o Excel da Engenharia lê os mesmos). */
    protected function d5Criteria(): array
    {
        return [
            'search'        => (string) $this->search,
            'multi'         => $this->multiSearch,
            'type'          => (string) $this->type,
            'passive'       => (string) $this->passiveMode,
            'period_column' => (string) $this->periodColumn,
            'from'          => (string) $this->periodFrom,
            'to'            => (string) $this->periodTo,
            'company'       => $this->filterValues('company'),
            'city'          => $this->filterValues('city'),
            'rubrica'       => $this->filterValues('rubrica'),
        ];
    }

    public function getListsProperty(): LengthAwarePaginator
    {
        return $this->d5Query()->list($this->d5Criteria(), (string) $this->statusFilter)->paginate($this->perPage);
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function presentRows(LengthAwarePaginator $lists): Collection
    {
        return (new D5ResolutionRowPresenter($this->profile()))->present($lists);
    }

    /** Contagem por etapa (Engenharia): `'' => total` + uma por etapa. */
    protected function stageCounts(): array
    {
        return $this->d5Query()->stageCounts($this->d5Criteria());
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || filled($this->search) || $this->multiSearch !== [] || $this->type !== ''
            || $this->passiveMode !== '' || $this->periodFrom !== '' || $this->periodTo !== '';
    }

    /** Hook para a tela reagir a qualquer mudança de critério (a Consulta geral D5 redesenha os gráficos). */
    protected function d5CriteriaChanged(): void
    {
    }

    private function criteriaUpdated(): void
    {
        $this->normalizeD5Criteria();
        $this->resetPage();
        $this->selected = [];
        $this->d5CriteriaChanged();
    }

    protected function afterListFiltersChanged(): void
    {
        $this->afterD5ListFiltersChanged();
        $this->d5CriteriaChanged();
    }

    // ---------- Busca, tipo, período ----------

    public function updatedSearch(): void
    {
        if (!filled($this->search)) {
            $this->multiSearch   = [];
            $this->advanceSearch = '';
        }

        $this->criteriaUpdated();
    }

    public function updatedType(): void
    {
        $this->criteriaUpdated();
    }

    public function updatedPassiveMode(): void
    {
        $this->criteriaUpdated();
    }

    public function updatedPeriodColumn(): void
    {
        $this->criteriaUpdated();
    }

    public function updatedPeriodFrom(): void
    {
        $this->criteriaUpdated();
    }

    public function updatedPeriodTo(): void
    {
        $this->criteriaUpdated();
    }

    public function updatedPerPage(): void
    {
        $this->normalizeD5Criteria();
        $this->resetPage();
    }

    /** Etapa escolhida na lista (vazio = todas). Fora do perfil (ou Responsável) volta para todas. */
    public function setStage(string $stage): void
    {
        $this->statusFilter = $this->profile()->allowsStage($stage) ? $stage : '';
        $this->resetPage();
        $this->selected = [];
    }

    public function updatedStatusFilter(): void
    {
        $this->setStage((string) $this->statusFilter);
    }

    public function buscarMulti(): void
    {
        $this->search      = '';
        $this->multiSearch = array_values(array_map('trim', $this->formatTextToArray((string) $this->advanceSearch)));
        $this->criteriaUpdated();
    }

    public function clearSearch(): void
    {
        $this->search        = '';
        $this->advanceSearch = '';
        $this->multiSearch   = [];
        $this->criteriaUpdated();
    }

    /** "Limpar tudo": busca (simples e em massa), tipo, Meta/Passivo, período e filtros. Mantém a etapa e a quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->advanceSearch = '';
        $this->multiSearch   = [];
        $this->type          = '';
        $this->passiveMode   = '';
        $this->periodColumn  = 'dispatch';
        $this->periodFrom    = '';
        $this->periodTo      = '';
        $this->filters       = [];
        $this->criteriaUpdated();
        $this->dispatchBrowserEvent('ops-filters', ['sel' => (object) []]);
    }

    // ---------- Seleção em lote ----------

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** Copia as D5 marcadas (D5, nota, empreiteira, motivo) para colar no Excel; só as que estão no recorte da tela. */
    public function copySelected(): void
    {
        $ids = array_values(array_filter(array_map('intval', $this->selected)));

        if (!$ids) {
            return;
        }

        $rows = $this->d5Query()->list($this->d5Criteria(), (string) $this->statusFilter)
            ->whereIn('five_notes.id', $ids)
            ->with(['note:id,note', 'company:id,name'])
            ->get(['five_notes.id', 'five_notes.note_id', 'five_notes.company_id', 'five_notes.note_d5', 'five_notes.reason'])
            ->map(fn ($five) => [(string) $five->note_d5, (string) $five->note?->note, (string) $five->company?->name, (string) $five->reason])
            ->all();

        $this->dispatchBrowserEvent('copyToExcel', ['lists' => array_merge([['Nota D5', 'Nota', 'Empreiteira', 'Motivo']], $rows)]);
    }

    public function copyDone($message = null): void
    {
        $this->dispatchBrowserEvent('torrada', ['status' => 'success', 'menssage' => $message ?: 'Dados copiados para a área de transferência']);
    }

    // ---------- Filtros (WithListFilters) ----------

    protected function listFilterDefinitions(): array
    {
        return $this->profile()->filterDefinitions();
    }

    protected function listFilterOptions(): array
    {
        $definitions = $this->profile()->filterDefinitions();
        $options     = [];

        if (isset($definitions['company'])) {
            $options['company'] = $this->rememberFilterOptions('company', fn () => $this->companyFilterOptions());
        }

        if (isset($definitions['rubrica'])) {
            $options['rubrica'] = $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all());
        }

        if (isset($definitions['city'])) {
            $options['city'] = $this->rememberFilterOptions('city', fn () => City::query()
                ->whereNotNull('rdMunicipio')
                ->orderBy('cidade')
                ->get(['rdMunicipio', 'cidade', 'municipio'])
                ->map(fn ($c) => ['v' => (string) $c->rdMunicipio, 'l' => (string) ($c->cidade ?: $c->municipio ?: $c->rdMunicipio)])
                ->unique('v')->values()->all());
        }

        return $options;
    }

    /** Empreiteiras: o Responsável só escolhe entre as empresas dele (o superadm, entre todas). */
    private function companyFilterOptions(): array
    {
        $query = Company::query()->orderBy('name');

        if ($this->profile()->scopesByCompany() && !auth()->user()?->superadm) {
            $query->whereIn('id', $this->d5Query()->companyScopeIds() ?: ['']);
        }

        return $query->get(['id', 'name'])->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all();
    }

    protected function listFilterCacheScope(): string
    {
        $profile = $this->profile();

        return 'd5-resolution:' . $profile->key . ($profile->scopesByCompany() ? ':' . auth()->id() : '');
    }
}
