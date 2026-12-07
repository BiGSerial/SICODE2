<?php

namespace App\Http\Livewire\Responsible\Concerns;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Jobs\Viability\ExportViabilityReviewListJob;
use App\Models\{City, Company, File, Note, User};
use App\Services\Files\FileStorageService;
use App\Services\Viability\{ViabilityReviewProfile, ViabilityReviewQuery};
use Illuminate\Support\Facades\{DB, Gate};
use Livewire\WithPagination;

/**
 * Base das listas de viabilidade que o Responsável e a Engenharia dividem ("Avaliação de justificativas" e "Retorno
 * interno"), no padrão de listas operacionais (docs/PADRAO_LISTAS_OPERACIONAIS.md): busca com debounce e em massa,
 * filtros do `WithListFilters` na URL, Excel por Job e download de arquivos pelo `FileStorageService`.
 *
 * O componente diz o perfil (`viabilityProfileKey()`); o que é exclusivo de um perfil é decidido em
 * `ViabilityReviewProfile` e conferido aqui no servidor (filtro de outro perfil é descartado; ação confere a capacidade).
 * Sem `$queryString` no trait (colide com `Livewire\Component`): o método `queryString()` faz esse papel.
 */
trait ReviewsViabilityList
{
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public $perPage = 50;

    public $search = '';

    public $multiSearch = '';

    /** 'responsible' | 'engineer' */
    abstract protected function viabilityProfileKey(): string;

    /** Lista do Job de Excel (`ExportViabilityReviewListJob::JUSTIFICATIONS` ou `INTERN_RETURNS`). */
    abstract protected function exportList(): string;

    /** Chaves de filtro da tela, antes do recorte por perfil. */
    abstract protected function reviewFilterKeys(): array;

    protected function queryString(): array
    {
        return [
            'search'  => ['except' => '', 'as' => 'buscar'],
            'page'    => ['except' => 1, 'as' => 'p'],
            'perPage' => ['except' => 50, 'as' => 'pp'],
            'filters' => ['except' => [], 'as' => 'f'],
        ];
    }

    /** A resposta do retorno interno (`responsible.actions.return-intern-response`) avisa por `emitUp('refresh')`. */
    protected function getListeners()
    {
        return [
            'refresh'      => '$refresh',
            'refresh_list' => '$refresh',
        ];
    }

    public function mount(): void
    {
        $this->authorizeProfile();

        $this->perPage = $this->validPerPage($this->perPage);
        $this->filters = $this->normalizeFilters($this->filters);
    }

    protected function profile(): ViabilityReviewProfile
    {
        return ViabilityReviewProfile::for($this->viabilityProfileKey());
    }

    /** Gate do perfil e, se pedida, a capacidade; vale em toda ação (o botão escondido não basta). */
    protected function authorizeProfile(?string $capability = null): void
    {
        Gate::authorize($this->profile()->gate());

        abort_if($capability !== null && !$this->profile()->allows($capability), 403, 'Ação não disponível para este perfil.');
    }

    public function can(string $capability): bool
    {
        return $this->profile()->allows($capability);
    }

    protected function reviewQuery(): ViabilityReviewQuery
    {
        return new ViabilityReviewQuery(auth()->user(), $this->profile(), ViabilityReviewQuery::parseTerms($this->search), $this->filters);
    }

    private function validPerPage($value): int
    {
        return in_array((int) $value, [25, 50, 100, 250, 500], true) ? (int) $value : 50;
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->validPerPage($this->perPage);
        $this->resetPage();
    }

    /** Busca em massa (modal): os termos colados viram a busca da tela, com número exato. */
    public function applyMultiSearch(): void
    {
        $this->search      = implode(' ', ViabilityReviewQuery::parseTerms($this->multiSearch));
        $this->multiSearch = '';
        $this->resetPage();
    }

    /** "Limpar filtros": busca e filtros. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search      = '';
        $this->multiSearch = '';
        $this->clearListFilters();
    }

    protected function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '';
    }

    public function exportToExcel(): void
    {
        $this->authorizeProfile('export');

        ExportViabilityReviewListJob::dispatch($this->exportList(), $this->viabilityProfileKey(), (string) $this->search, $this->filters, (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação em andamento',
            'html'     => 'A lista está sendo gerada em Excel, com a busca e os filtros atuais. Você será avisado na Central de Notificações quando o arquivo estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    public function downloadFile($id)
    {
        $this->authorizeProfile();

        if ($file = File::find($id)) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ARQUIVO INEXISTENTE!',
                'timer'    => 5000,
            ]);
        }
    }

    /** Arquivos da linha: os da Nota ou os anexados à viabilidade (`ViabilityReviewProfile::justificationFiles`). */
    protected function rowFiles($viability, string $source = 'note')
    {
        return $source === 'viability' ? $viability->Files : $viability->Note?->Files;
    }

    /**
     * Ids (chave => 0) dos anexos de ADS tácita entre os arquivos da página, em uma consulta só, para o
     * `<x-files.select-download-list>` não consultar uma vez por linha.
     */
    protected function tacitFileIdsForPage($lists, string $source = 'note'): array
    {
        $ids = collect($lists->items())
            ->flatMap(fn ($viability) => $this->rowFiles($viability, $source)?->pluck('id') ?? [])
            ->unique()
            ->values()
            ->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('adsforms_files as af')
            ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->whereIn('af.file_id', $ids)
            ->where('a.tacit', true)
            ->whereNotNull('a.work_report_id')
            ->pluck('af.file_id')
            ->flip()
            ->all();
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->viabilityProfileKey();
    }

    protected function listFilterDefinitions(): array
    {
        $all = [
            'company'     => ['label' => 'Empreiteira'],
            'responsible' => ['label' => 'Responsável'],
            'rubrica'     => ['label' => 'Rubrica'],
            'region'      => ['label' => 'Região'],
            'city'        => ['label' => 'Município', 'depends' => ['region']],
        ];

        $profile = $this->profile();
        $keys    = array_filter($this->reviewFilterKeys(), fn ($key) => !in_array($key, ['company', 'responsible'], true) || $profile->allows('filter_' . $key));

        return array_intersect_key($all, array_flip($keys));
    }

    protected function listFilterOptions(): array
    {
        $options = [];

        foreach (array_keys($this->listFilterDefinitions()) as $key) {
            $options[$key] = match ($key) {
                'company' => $this->rememberFilterOptions('company', fn () => Company::query()->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all()),
                'responsible' => $this->rememberFilterOptions('responsible', fn () => User::query()->where('responsible', true)->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->all()),
                'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()->whereNotNull('rubrica')->where('rubrica', '!=', '')
                    ->distinct()->orderBy('rubrica')->pluck('rubrica')->map(fn ($v) => ['v' => (string) $v, 'l' => (string) $v])->all()),
                'region' => $this->rememberFilterOptions('region', fn () => City::query()->whereNotNull('regiao')->where('regiao', '!=', '')
                    ->distinct()->orderBy('regiao')->pluck('regiao')->map(fn ($v) => ['v' => (string) $v, 'l' => (string) $v])->all()),
                'city' => $this->rememberFilterOptions('city', fn () => City::query()->whereNotNull('cidade')->select('cidade', 'regiao')->orderBy('cidade')->get()
                    ->unique('cidade')->map(fn ($c) => ['v' => (string) $c->cidade, 'l' => (string) $c->cidade, 'p' => ['region' => (string) $c->regiao]])->values()->all()),
                default => [],
            };
        }

        return $options;
    }
}
