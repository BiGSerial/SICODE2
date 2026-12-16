<?php

namespace App\Http\Livewire\InternalReturns;

use App\Enum\InternalReturnStatus as Status;
use App\Models\Service;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnFilters;
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use Livewire\{Component, WithPagination};

/**
 * Pool do RI (lista de controle, docs/PADRAO_LISTAS_OPERACIONAIS.md §10): todos os RIs abertos, como o controle do despacho.
 * Modo `despacho` = todos (quem despacha, gerência, administração); modo `meus` = só os do usuário (pediu, está com ele ou executa).
 * Leitura pelo InternalReturnQuery::pool; as ações ficam no Detalhe do RI e na fila do despacho de cada destino.
 */
class Pool extends Component
{
    use WithPagination;

    /** Ação feita no modal do RI: a lista se atualiza. */
    protected $listeners = ['internalReturnChanged' => '$refresh'];

    public const PAGE_SIZES = [25, 50, 100, 250];

    protected $paginationTheme = 'bootstrap';

    public string $mode = 'meus';

    public string $search = '';

    public string $situacao = '';

    public bool $atrasados = false;

    public string $origem = '';

    public string $destino = '';

    public $perPage = 50;

    public function queryString(): array
    {
        return [
            'search'    => ['except' => '', 'as' => 'busca'],
            'situacao'  => ['except' => ''],
            'atrasados' => ['except' => false],
            'origem'    => ['except' => ''],
            'destino'   => ['except' => ''],
            'perPage'   => ['except' => 50, 'as' => 'pagina'],
        ];
    }

    public function mount(string $mode = 'meus'): void
    {
        $this->mode = $mode === 'despacho' ? 'despacho' : 'meus';
        abort_if($this->mode === 'despacho' && !self::canSeeAll(), 403);
        $this->perPage = in_array((int) $this->perPage, self::PAGE_SIZES, true) ? (int) $this->perPage : 50;
    }

    public static function canSeeAll(): bool
    {
        return (bool) auth()->user()?->can('internal_returns.pool_dispatch');
    }

    public function setSituacao(string $status): void
    {
        $this->situacao  = $this->situacao === $status ? '' : $status;
        $this->atrasados = false;
        $this->resetPage();
    }

    public function toggleLate(): void
    {
        $this->atrasados = !$this->atrasados;
        $this->situacao  = '';
        $this->resetPage();
    }

    public function clearAll(): void
    {
        $this->reset(['search', 'situacao', 'atrasados', 'origem', 'destino']);
        $this->resetPage();
    }

    public function updated($name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function render()
    {
        $query   = app(InternalReturnQuery::class);
        $userId  = $this->mode === 'meus' ? (string) auth()->id() : null;
        $status  = Status::tryFrom($this->situacao);
        $filters = new InternalReturnFilters(
            statuses: $status ? [$status] : [],
            search: $this->search ?: null,
            originKey: $this->origem ?: null,
            destinationServiceId: $this->destino ?: null,
            breached: $this->atrasados ?: null,
            perPage: (int) $this->perPage,
        );

        return view('livewire.internal-returns.pool', [
            'list'         => $query->pool($filters, $userId),
            'counts'       => $query->poolCounts($filters, $userId),
            'stages'       => Status::active(),
            'origins'      => collect(app(InternalReturnOrigins::class)->all())->map(fn ($o) => $o->label())->sort()->all(),
            'destinations' => Service::query()->whereIn('uuid', $query->openDestinationIds())->orderBy('service')->pluck('service', 'uuid')->all(),
            'dispatches'   => $query->dispatchServicesFor((string) auth()->id())->flip(),
            'hasCriteria'  => $this->search !== '' || $this->situacao !== '' || $this->atrasados || $this->origem !== '' || $this->destino !== '',
        ]);
    }
}
