<?php

namespace App\Http\Livewire\Construction\Hiring;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\{WithListFilters, WithLocationFilterOptions};
use App\Models\{Note, Service};
use App\Services\Hiring\{HiringLocation, HiringLookupQuery, HiringLookupRowPresenter, HiringTimeline};
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\{Component, WithPagination};

/**
 * Consulta de notas/OV da Contratação (`construction/{service}/lookatnotes`) e Consultas → Situação de contratação
 * (`reports/lookatnotes`, sem atividade). Variante de controle das listas (docs/PADRAO_LISTAS_OPERACIONAIS.md §10): só
 * consulta, sem ação de fluxo. Busca simples e em massa (nota ou ordem), Nota/OV/Ambos, cartões de situação na Contratação e
 * os filtros Empreiteira (cenTrab da operação 0010), Rubrica, Região, Regional e Município, tudo na URL.
 * Consulta única em `HiringLookupQuery`; linha pronta em `HiringLookupRowPresenter`.
 */
class Lookatnotes extends Component
{
    use TextFormatter;
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    /** Atividade da Contratação; null na tela de Consultas. */
    public $service = null;

    public int $perPage = 50;

    public string $search = '';

    /** Tipo: '1' Nota, '2' OV, '' ambos. */
    public string $typeNote = '';

    /** Situação na Contratação (chave de `HiringLookupQuery::SITUATIONS`), '' = todas. */
    public string $situation = '';

    public ?string $advancedSearch = null;

    /** @var array<int, string> */
    public array $multiSearch = [];

    /** Obra com a linha do tempo aberta (id da nota). */
    public ?int $timelineNoteId = null;

    protected $queryString = [
        'search'      => ['except' => '', 'as' => 'buscar'],
        'typeNote'    => ['except' => '', 'as' => 'tipo'],
        'situation'   => ['except' => '', 'as' => 'situacao'],
        'multiSearch' => ['except' => [], 'as' => 'notas'],
        'page'        => ['except' => 1, 'as' => 'p'],
        'perPage'     => ['except' => 50, 'as' => 'pp'],
        'filters'     => ['except' => [], 'as' => 'f'],
    ];

    /** Índice do recorte (ids + situação) resolvido uma vez por requisição. */
    private ?Collection $indexMemo = null;

    public function mount(?string $service = null): void
    {
        $this->service = $service ? Service::where('uuid', $service)->firstOrFail() : null;

        if (!isset(HiringLookupQuery::SITUATIONS[$this->situation])) {
            $this->situation = '';
        }

        if (!in_array($this->typeNote, ['', '1', '2'], true)) {
            $this->typeNote = '';
        }

        $this->multiSearch = HiringLookupQuery::tokens($this->multiSearch);
        $this->filters     = $this->normalizeFilters($this->filters);
    }

    public function updatedSearch(): void
    {
        if (trim($this->search) !== '') {
            $this->multiSearch = [];
        }

        $this->resetPage();
    }

    public function updatedTypeNote(): void
    {
        if (!in_array($this->typeNote, ['', '1', '2'], true)) {
            $this->typeNote = '';
        }

        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array($this->perPage, [25, 50, 100, 200], true) ? $this->perPage : 50;
        $this->resetPage();
    }

    /** Cartão de situação: liga o filtro; clicar de novo (ou em "Obras") desliga. */
    public function toggleSituation(string $situation): void
    {
        $this->situation = isset(HiringLookupQuery::SITUATIONS[$situation]) && $this->situation !== $situation ? $situation : '';
        $this->resetPage();
    }

    /** Busca em massa: uma nota/OV ou ordem por linha (ou separadas por espaço, vírgula, ponto e vírgula). */
    public function buscarMulti(): void
    {
        if (!trim((string) $this->advancedSearch)) {
            return;
        }

        $this->multiSearch = HiringLookupQuery::tokens($this->formatTextToArray($this->advancedSearch));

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

    /** "Limpar filtros": filtros, busca (simples e em massa), tipo e situação. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search         = '';
        $this->multiSearch    = [];
        $this->advancedSearch = null;
        $this->typeNote       = '';
        $this->situation      = '';
        $this->clearListFilters();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->multiSearch || $this->typeNote !== '' || $this->situation !== '';
    }

    /** Linha do tempo da obra: só de obra que está na consulta. */
    public function openTimeline(int $noteId): void
    {
        $this->timelineNoteId = $this->index()->contains('id', $noteId) ? $noteId : null;
    }

    public function closeTimeline(): void
    {
        $this->timelineNoteId = null;
    }

    /** @return array{note: Note, steps: list<array<string, mixed>>}|null */
    public function getTimelineProperty(): ?array
    {
        $note = $this->timelineNoteId && $this->index()->contains('id', $this->timelineNoteId) ? Note::find($this->timelineNoteId) : null;
        $user = auth()->user();

        return $note ? ['note' => $note, 'steps' => app(HiringTimeline::class)->forNote($note, !$user->contract && !$user->onlyparner)] : null;
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'company'  => ['label' => 'Empreiteira'],
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->rememberFilterOptions('contractor', fn () => HiringLookupQuery::contractorOptions()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    /** Critérios da tela no formato do `HiringLookupQuery`. */
    public function queryFilters(): array
    {
        return [
            'search'      => $this->search,
            'mass'        => $this->multiSearch,
            'type'        => $this->typeNote,
            'situation'   => $this->situation,
            'contractors' => $this->filterValues('company'),
            'rubricas'    => $this->filterValues('rubrica'),
            'regions'     => $this->filterValues('region'),
            'regionals'   => $this->filterValues('regional'),
            'cities'      => $this->filterValues('city'),
        ];
    }

    /** Ids + situação do recorte (sem o filtro de situação), uma consulta por requisição. */
    private function index(): Collection
    {
        return $this->indexMemo ??= HiringLookupQuery::index($this->queryFilters());
    }

    public function getCountsProperty(): array
    {
        return HiringLookupQuery::counts($this->index());
    }

    public function getListsProperty(): LengthAwarePaginator
    {
        $rows = $this->situation !== ''
            ? $this->index()->where('situation', $this->situation)->values()
            : $this->index();

        $perPage = in_array($this->perPage, [25, 50, 100, 200], true) ? $this->perPage : 50;
        $last    = max(1, (int) ceil($rows->count() / $perPage));
        $page    = min(max(1, (int) $this->getPage()), $last);
        $slice   = $rows->forPage($page, $perPage);

        $notes = Note::query()
            ->whereIn('id', $slice->pluck('id'))
            ->with([
                'Orders' => fn ($q) => $q->select('id', 'note_id', 'ordem', 'statusSist')
                    ->where('statusSist', 'not like', 'ENT%')
                    ->where('statusSist', 'not like', 'ENC%')
                    ->orderBy('ordem'),
                'Orders.Operations' => fn ($q) => $q->select('id', 'order_id', 'operacao', 'cenTrab', 'status')->where('operacao', '0010'),
                'Approval:id,note_id,approved,approved_at,created_at',
                'Viabilities' => fn ($q) => $q->select('id', 'note_id', 'company_id', 'hired', 'hired_at', 'completed', 'created_at')->orderBy('id'),
                'Viabilities.Company:id,name',
            ])
            ->get()
            ->keyBy('id');

        $presenter = app(HiringLookupRowPresenter::class);
        $locations = app(HiringLocation::class)->forNotes($slice->pluck('id'));
        $returns   = HiringLookupRowPresenter::analysisReturns($notes);
        $items     = $slice->filter(fn ($row) => $notes->has($row['id']))
            ->map(fn ($row) => $presenter->present($notes[$row['id']], $row['situation'], $locations[$row['id']] ?? null, $returns->get($row['id'])))
            ->values();

        return new LengthAwarePaginator($items, $rows->count(), $perPage, $page, ['pageName' => 'page']);
    }

    public function render()
    {
        return view('livewire.construction.hiring.lookatnotes', [
            'lists'      => $this->lists,
            'counts'     => $this->counts,
            'situations' => HiringLookupQuery::SITUATIONS,
            'timeline'   => $this->timeline,
        ]);
    }
}
