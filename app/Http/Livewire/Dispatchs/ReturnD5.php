<?php

namespace App\Http\Livewire\Dispatchs;

use App\Enum\InternalReturnCancelledAs;
use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters};
use App\Jobs\Dispatchs\ExportReturnD5Job;
use App\Models\{City, File, Service, User};
use App\Services\Files\FileStorageService;
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Services\InternalReturn\Read\DispatchListQuery;
use App\Support\Errors\ErrorCode;
use Livewire\{Component, WithPagination};

/**
 * Fila e controle do despacho do RI no destino (docs/ri/PLANO_RI.md §3.9). Lista operacional: docs/PADRAO_LISTAS_OPERACIONAIS.md.
 * O componente guarda o estado da tela e as ações; leitura e gravação são do módulo de Retorno Interno (InternalReturnQuery::dispatchList,
 * a mesma consulta do Excel, e InternalReturns para atribuir, transferir e cancelar).
 */
class ReturnD5 extends Component
{
    use ShowsErrorAlert;
    use WithListFilters;
    use WithPagination;

    public const PAGE_SIZES = [25, 50, 100, 250, 500];

    protected $paginationTheme = 'bootstrap';

    public $perPage = 50;

    public $service;

    public $search = '';

    /** Origem do retorno (`DispatchListQuery::ORIGINS`); vazio = todas. */
    public $origin = '';

    /** Atalho "Sem atribuição": só retornos que ainda não têm atividade. */
    public $notAtt = false;

    /** Usuário escolhido na Ocupação (menu lateral). */
    public $filterUser = '';

    /** @var array<int, string> ids marcados (caixas `wire:model.defer`; a contagem é do navegador) */
    public $selected = [];

    public $sortField = 'created_at';

    /** RI com o modal de cancelamento aberto. */
    public ?int $cancelId = null;

    public string $cancelReason = '';

    public $sortDirection = 'asc';

    /**
     * Atividade que só pede RI (não recebe, ex.: Medição): a tela vira o controle dos RIs que ela pediu (origens da configuração),
     * só leitura; atribuir, trocar e cancelar ficam com o despacho de quem recebe. Vazio = fila do destino (padrão).
     *
     * @var list<string>
     */
    public array $requestedOrigins = [];

    protected $queryString = [
        'search'        => ['except' => '', 'as' => 'busca'],
        'perPage'       => ['as' => 'pagina'],
        'origin'        => ['except' => '', 'as' => 'origem'],
        'filterUser'    => ['except' => ''],
        'sortField'     => ['except' => 'created_at', 'as' => 'ordenar'],
        'sortDirection' => ['except' => 'asc'],
        'notAtt'        => ['except' => false],
        'filters'       => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list',
        'refreshComponent'      => '$refresh',
        'internalReturnChanged' => '$refresh',
        'cleanAll'              => 'closeall',
        'filterUser'            => 'filterUser',
    ];

    public function mount($service, bool $asked = false): void
    {
        $this->service = Service::where('uuid', $service)->firstOrFail();

        $settings = app(\App\Services\InternalReturn\Support\InternalReturnSettings::class);

        // Lado de quem pede: pelo menu "RIs pedidos" ou porque a atividade não recebe RI.
        if ($asked || !$settings->receives((string) $this->service->uuid)) {
            $this->requestedOrigins = $settings->originsControlledBy($this->service->folder, \App\Services\InternalReturn\Models\OriginSetting::CONTROL_DISPATCH); // configurador: o despacho acompanha
            abort_if(!$this->requestedOrigins, 404);
        }

        $this->perPage = in_array((int) $this->perPage, self::PAGE_SIZES, true) ? (int) $this->perPage : 50;
        $this->origin  = array_key_exists((string) $this->origin, DispatchListQuery::ORIGINS) ? $this->origin : '';
        $this->filters = $this->normalizeFilters($this->filters);
    }

    // ---------- Estado da tela ----------

    public function updated($name): void
    {
        // A seleção (`selected`, caixas `wire:model.defer`) chega como atualização antes da ação em lote: não pode ser zerada aqui.
        if ($name === 'page' || str_starts_with((string) $name, 'selected')) {
            return;
        }

        $this->resetPage();
        $this->selected = [];
    }

    public function setNotAtt(): void
    {
        $this->notAtt   = !$this->notAtt;
        $this->selected = [];
        $this->resetPage();
    }

    public function sortBy($field): void
    {
        if (!in_array($field, DispatchListQuery::SORTABLE, true)) {
            return;
        }

        $this->sortDirection = $this->sortField === $field && $this->sortDirection === 'asc' ? 'desc' : 'asc';
        $this->sortField     = $field;
        $this->resetPage();
    }

    public function filterUser($user_id): void
    {
        $this->filterUser = $user_id;
        $this->selected   = [];
        $this->resetPage();
    }

    public function cleanUser(): void
    {
        $this->filterUser = '';
        $this->selected   = [];
        $this->resetPage();
    }

    /** "Limpar tudo": filtros, busca, origem, atalho e usuário. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search     = '';
        $this->origin     = '';
        $this->notAtt     = false;
        $this->filterUser = '';
        $this->filters    = [];

        $this->afterListFiltersChanged();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function refresh_list(): void
    {
        $this->selected = [];
        $this->resetPage();
    }

    /** Chamado pelos modais de atribuição (`cleanAll`) depois de agir. */
    public function closeall(): void
    {
        $this->dispatchBrowserEvent('hideModal');

        $this->selected = [];
        $this->resetPage();
        $this->emit('refresh_list');
    }

    // ---------- Ações ----------

    public function openCancel(int $id): void
    {
        abort_if((bool) $this->requestedOrigins, 403); // quem pede só acompanha: atribuir e cancelar são do despacho do destino

        $this->cancelId     = $id;
        $this->cancelReason = '';
    }

    public function closeCancel(): void
    {
        $this->cancelId = null;
    }

    /** Despachante cancela o RI (decisões 13 e 24: inclusive pedido conflitante); a origem é avisada com o motivo. */
    public function confirmCancel(): void
    {
        abort_if((bool) $this->requestedOrigins, 403); // quem pede só acompanha: atribuir e cancelar são do despacho do destino

        try {
            app(InternalReturns::class)->cancel(InternalReturnRef::of((int) $this->cancelId), auth()->user(), InternalReturnCancelledAs::DISPATCHER, $this->cancelReason);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível cancelar o RI', ErrorCode::InternalReturnUnexpected, ['reclaim_id' => $this->cancelId]);

            return;
        }

        $this->cancelId = null;
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'RI cancelado', 'html' => 'A origem foi avisada com o motivo.', 'timer' => 3000]);
    }

    /** Clique no selo azul do RI: abre o Detalhe do RI do módulo (conversa, histórico e ações por papel). */
    public function openRi(int $id)
    {
        $this->emitTo('internal-returns.show', 'openRi', $id);
    }

    public function massAssign(): void
    {
        abort_if((bool) $this->requestedOrigins, 403); // quem pede só acompanha: atribuir e cancelar são do despacho do destino

        if (!$this->selected) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'SEM OBRAS SELECIONADAS',
                'html'     => 'Verifique a seleção das obras e tente novamente.',
                'timer'    => 5000,
            ]);

            return;
        }

        $this->emitTo('dispatchs.common.return-in-mass', 'goOpenMassAtt', $this->selected);
    }

    /** Excel por Job, nos mesmos filtros da tela; `$onlySelected` leva só as linhas marcadas. */
    public function exportToExcel(bool $onlySelected = false): void
    {
        // Só dispara o Job e avisa: a lista não muda, não precisa redesenhar (nem refazer as consultas).
        $this->skipRender();

        if ($onlySelected && !$this->selected) {
            return;
        }

        ExportReturnD5Job::dispatch(
            $this->criteria() + ['service_uuid' => $this->service->uuid, 'ids' => $onlySelected ? array_map('intval', $this->selected) : []],
            auth()->id()
        )
            ->onConnection((string) config('queue.channels.exports.connection', 'database'))
            ->onQueue((string) config('queue.channels.exports.queue', 'exports'));

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'EXPORTAÇÃO EM ANDAMENTO.',
            'html'     => "<div class='card'><div class='card-body'><p>A lista de retornos internos está sendo gerada em Excel" . ($onlySelected ? ' (só as linhas selecionadas)' : ', nos filtros atuais') . ". Você será notificado quando o arquivo estiver pronto para download.</p><p class='fw-bold'>Verifique sua Central de Notificação.</p></div></div>",
            'timer'    => 5000,
        ]);
    }

    public function downloadFile($id)
    {
        if ($file = File::find($id)) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }
        }
    }

    // ---------- Filtros (WithListFilters) ----------

    protected function listFilterDefinitions(): array
    {
        return [
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    protected function listFilterOptions(): array
    {
        $cities = $this->rememberFilterOptions('cities', fn () => City::query()
            ->whereNotNull('rdMunicipio')
            ->orderBy('municipio')
            ->get(['rdMunicipio', 'municipio', 'regiao', 'regional'])
            ->map(fn ($c) => [
                'v' => (string) $c->rdMunicipio,
                'l' => (string) ($c->municipio ?: $c->rdMunicipio),
                'p' => ['region' => (string) $c->regiao, 'regional' => (string) $c->regional],
            ])->unique('v')->values()->all());

        return [
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => collect(app(DispatchListQuery::class)->rubricas($this->service->uuid, $this->requestedOrigins))
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
            'region' => collect($cities)->pluck('p.region')->filter()->unique()->sort()->values()
                ->map(fn ($r) => ['v' => $r, 'l' => $r])->all(),
            'regional' => collect($cities)->map(fn ($c) => $c['p'])->filter(fn ($p) => $p['regional'] !== '')
                ->unique(fn ($p) => $p['region'] . '|' . $p['regional'])->sortBy('regional')->values()
                ->map(fn ($p) => ['v' => $p['regional'], 'l' => $p['regional'], 'p' => ['region' => $p['region']]])->all(),
            'city' => $cities,
        ];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->service->uuid;
    }

    // ---------- Consulta ----------

    /** @return array<string, mixed> critérios no formato do DispatchListQuery (tela e Excel) */
    private function criteria(): array
    {
        return [
            'requestedOrigins' => $this->requestedOrigins,
            'search'           => $this->search,
            'filters'          => $this->filters,
            'origin'           => $this->origin,
            'notAtt'           => (bool) $this->notAtt,
            'user'             => $this->filterUser,
            'sort'             => $this->sortField,
            'direction'        => $this->sortDirection,
        ];
    }

    public function render()
    {
        $lists = app(InternalReturnQuery::class)->dispatchList($this->service->uuid, $this->criteria(), (int) $this->perPage);
        $rows  = collect($lists->items());

        return view('livewire.dispatchs.return-d5', [
            'lists'       => $lists,
            'rows'        => $rows,
            'cancelRow'   => $this->cancelId ? $rows->firstWhere('id', $this->cancelId) : null,
            'hasCriteria' => $this->hasListFilters() || filled($this->search) || $this->origin !== '' || $this->notAtt || filled($this->filterUser),
            'userName'    => filled($this->filterUser) ? User::whereKey($this->filterUser)->value('name') : null,
            'origins'     => DispatchListQuery::ORIGINS,
            'asking'      => (bool) $this->requestedOrigins,
            'ahead'       => $this->requestedOrigins ? app(\App\Services\InternalReturn\Contracts\InternalReturnQuery::class)->withOriginEffect(collect($lists->items())->pluck('id')->map(fn ($id) => (int) $id)->all(), 'anticipated') : [],
            'tacitFiles'  => app(DispatchListQuery::class)->tacitFileIds($rows->flatMap(fn ($r) => $r['files']->pluck('id'))),
        ]);
    }
}
