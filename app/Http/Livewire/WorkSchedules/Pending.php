<?php

namespace App\Http\Livewire\WorkSchedules;

use App\Http\Livewire\Concerns\{WithListFilters, WithLocationFilterOptions};
use App\Jobs\WorkSchedules\PendingWorksExportJob;
use App\Services\WorkSchedules\{PendingWorkRowPresenter, PendingWorksQuery, WorkResponsibles, WorkScheduleRequestService, WorkScheduleRoles};
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\{Component, WithPagination};

/**
 * Caixa "Sem programação" (docs/programacao/README.md): a carteira de obras que ainda não têm programação oficial. Quem programa
 * escolhe as obras e as envia à parceira para ela propor as datas ("Fluxo"); o responsável só acompanha.
 * Padrão da tela: docs/PADRAO_LISTAS_OPERACIONAIS.md. Consulta em PendingWorksQuery (a mesma do Excel); linha em PendingWorkRowPresenter.
 */
class Pending extends Component
{
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    public const PAGE_SIZES = [25, 50, 100, 250, 500];

    protected $paginationTheme = 'bootstrap';

    public string $search = '';

    /** Tipo da obra: chave de PendingWorksQuery::TYPES. */
    public string $type = '';

    /** Atalho pelo fim planejado: chave de PendingWorksQuery::DEADLINES. */
    public string $prazo = '';

    /** Atalho pelo envio à parceira: chave de PendingWorksQuery::SENDINGS. */
    public string $envio = '';

    public int $perPage = 100;

    /** @var array<int, string> obras marcadas para enviar à parceira (ids de notes) */
    public array $selected = [];

    public bool $selectAll = false;

    /** Modal "Enviar à parceira" aberto. */
    public bool $sending = false;

    /** Orientação do programador para a parceira (vale para todas as obras do envio). */
    public string $message = '';

    protected $queryString = [
        'search'  => ['except' => '', 'as' => 'buscar'],
        'type'    => ['except' => '', 'as' => 'tipo'],
        'prazo'   => ['except' => ''],
        'envio'   => ['except' => ''],
        'filters' => ['except' => [], 'as' => 'f'],
    ];

    private ?WorkResponsibles $responsiblesMemo = null;

    /** Vale para toda requisição do componente, não só para a abertura da página. */
    public function boot(): void
    {
        abort_unless((bool) auth()->user()?->can('work_schedule.view'), 403);
    }

    public function mount(): void
    {
        $this->filters = $this->normalizeFilters($this->filters);

        ['search' => $this->search, 'type' => $this->type, 'deadline' => $this->prazo, 'sending' => $this->envio] = app(PendingWorksQuery::class)->normalize($this->criteria());
    }

    // ---------- Filtros (WithListFilters) ----------

    protected function listFilterDefinitions(): array
    {
        $depends = ['regional' => ['region'], 'city' => ['region', 'regional']];

        return collect(PendingWorksQuery::FILTERS)
            ->map(fn (string $label, string $key) => ['label' => $label, 'depends' => $depends[$key] ?? []])
            ->all();
    }

    protected function listFilterOptions(): array
    {
        return $this->rememberFilterOptions('universo', fn () => app(PendingWorksQuery::class)->options())
            + $this->locationFilterOptions()
            + [
                'programmer'  => $this->peopleOptions($this->responsibles()->programmersByBase(), $this->responsibles()->programmersByCompany()),
                'responsible' => $this->peopleOptions($this->responsibles()->responsiblesByBase(), $this->responsibles()->responsiblesByCompany()),
            ];
    }

    /**
     * Pessoas das regionais (e, para o responsável, das empresas) que o usuário enxerga. Fora do cache: quem muda no cadastro do usuário
     * aparece na hora.
     *
     * @param array<string, array<int, array{id: string, name: string}>> $byBase
     * @param array<string, array<int, array{id: string, name: string}>> $byCompany
     *
     * @return array<int, array{v: string, l: string}>
     */
    private function peopleOptions(array $byBase, array $byCompany = []): array
    {
        $roles     = app(WorkScheduleRoles::class);
        $bases     = $roles->visibleBases(auth()->user());
        $companies = $bases === null ? $byCompany : array_intersect_key($byCompany, array_flip($roles->visibleCompanies(auth()->user())));

        return collect($bases === null ? $byBase : array_intersect_key($byBase, array_flip($bases)))
            ->concat($companies)
            ->flatten(1)
            ->unique('id')
            ->sortBy('name')
            ->map(fn (array $person) => ['v' => $person['id'], 'l' => $person['name']])
            ->values()
            ->all();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->type !== '' || $this->prazo !== '' || $this->envio !== '';
    }

    /** "Limpar tudo": filtros, busca e atalhos. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'type', 'prazo', 'envio']);
        $this->clearListFilters();
    }

    public function updated(string $name): void
    {
        if (in_array($name, ['search', 'type', 'prazo', 'envio', 'perPage'], true)) {
            $this->perPage = in_array($this->perPage, self::PAGE_SIZES, true) ? $this->perPage : 100;
            $this->resetPage();
            $this->selectAll = false;
        }
    }

    // ---------- Envio à parceira ----------

    private function canProgram(): bool
    {
        return app(WorkScheduleRoles::class)->canProgram(auth()->user());
    }

    /** Marca (ou desmarca) as obras da página que ainda podem ir para a parceira. */
    public function setSelectAll(): void
    {
        abort_unless($this->canProgram(), 403);

        $page     = $this->pageRows()->where('canSend', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $selected = array_values(array_diff(array_map('strval', $this->selected), $page));

        $this->selected = $this->selectAll ? array_values(array_unique([...$selected, ...$page])) : $selected;
    }

    public function clearSelection(): void
    {
        $this->reset(['selected', 'selectAll']);
    }

    public function openSend(): void
    {
        abort_unless($this->canProgram(), 403);

        if (!$this->selected) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Marque ao menos uma obra para enviar.', 'timer' => 2500]);

            return;
        }

        $this->message = '';
        $this->sending = true;
    }

    public function closeSend(): void
    {
        $this->sending = false;
        $this->message = '';
    }

    /** Envia as obras marcadas; as que não podem ir voltam com o motivo, sem barrar as outras. */
    public function send(): void
    {
        abort_unless($this->canProgram(), 403);

        $result = app(WorkScheduleRequestService::class)->sendMany(auth()->user(), $this->selected, $this->message);

        $this->closeSend();
        $this->clearSelection();

        $skipped = collect($result['skipped'])->map(fn (string $reason, string $note) => e($note) . ': ' . e($reason))->take(10);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => $result['sent'] ? 'success' : 'warning',
            'title'    => $result['sent'] === 1 ? '1 obra enviada à parceira' : $result['sent'] . ' obras enviadas à parceira',
            'html'     => $skipped->isEmpty()
                ? 'A parceira vê a obra no portal dela e propõe a data. A proposta aparece em "Enviadas à parceira", aba Para aprovar.'
                : 'Não foram enviadas:<br>' . $skipped->implode('<br>') . (count($result['skipped']) > 10 ? '<br>e mais ' . (count($result['skipped']) - 10) : ''),
            'timer' => $skipped->isEmpty() ? 4000 : null,
        ]);
    }

    // ---------- Excel ----------

    public function exportToExcel(): void
    {
        PendingWorksExportJob::dispatch($this->criteria(), (string) auth()->id())
            ->onConnection((string) config('queue.channels.exports.connection', 'database'))
            ->onQueue((string) config('queue.channels.exports.queue', 'exports'));

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação em andamento',
            'html'     => 'O Excel sai com todas as obras dos filtros atuais. Você recebe uma notificação quando o arquivo estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    /** @return array<string, mixed> */
    private function criteria(): array
    {
        return ['search' => $this->search, 'type' => $this->type, 'deadline' => $this->prazo, 'sending' => $this->envio, 'filters' => $this->filters];
    }

    private ?LengthAwarePaginator $pageMemo = null;

    private ?Collection $rowsMemo = null;

    /** A página atual (uma consulta por requisição: a tela e o "selecionar todas" leem a mesma). */
    private function page(): LengthAwarePaginator
    {
        return $this->pageMemo ??= app(PendingWorksQuery::class)->query(auth()->user(), $this->criteria())->paginate($this->perPage);
    }

    private function pageRows(): Collection
    {
        return $this->rowsMemo ??= (new PendingWorkRowPresenter(app(PendingWorksQuery::class), $this->responsibles()))->page($this->page()->getCollection());
    }

    private function responsibles(): WorkResponsibles
    {
        return $this->responsiblesMemo ??= app(WorkResponsibles::class);
    }

    public function render()
    {
        $rows     = $this->pageRows();
        $sendable = $rows->where('canSend', true)->pluck('id')->map(fn ($id) => (string) $id)->all();

        // O mestre fica marcado quando todas as obras que podem ir, nesta página, estão marcadas.
        $this->selectAll = $sendable !== [] && array_diff($sendable, array_map('strval', $this->selected)) === [];

        return view('livewire.work-schedules.pending', [
            'lists'       => $this->page(),
            'rows'        => $rows,
            'hasCriteria' => $this->hasCriteria(),
            'hasScope'    => app(WorkScheduleRoles::class)->hasScope(auth()->user()),
            'canProgram'  => $this->canProgram(),
            // Os cartões contam com os mesmos critérios da lista, menos o próprio envio.
            'sendingCounts' => app(PendingWorksQuery::class)->sendingCounts(auth()->user(), $this->criteria()),
        ]);
    }
}
