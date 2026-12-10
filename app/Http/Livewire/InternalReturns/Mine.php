<?php

namespace App\Http\Livewire\InternalReturns;

use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnFilters;
use Livewire\{Component, WithPagination};

/**
 * "Meus RIs" (docs/ri/PLANO_RI.md §3.9): o que está comigo para resolver, o que eu pedi (acompanhamento da origem) e os retornos sem
 * ação das origens que eu despacho. Só leitura pelo InternalReturnQuery; as ações ficam no Detalhe (InternalReturns\Show).
 */
class Mine extends Component
{
    use WithPagination;

    public const TABS = ['resolver' => 'Para resolver', 'pedidos' => 'Meus pedidos', 'sem-acao' => 'Retornos sem ação'];

    protected $paginationTheme = 'bootstrap';

    public string $aba = 'resolver';

    public string $search = '';

    public bool $late = false;

    public function queryString(): array
    {
        return ['aba' => ['except' => 'resolver'], 'search' => ['except' => '', 'as' => 'busca'], 'late' => ['except' => false, 'as' => 'atrasados']];
    }

    public function mount(): void
    {
        $this->aba = array_key_exists($this->aba, self::TABS) ? $this->aba : 'resolver';
    }

    public function setTab(string $tab): void
    {
        $this->aba = array_key_exists($tab, self::TABS) ? $tab : 'resolver';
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
        $userId  = (string) auth()->id();
        $filters = new InternalReturnFilters(search: $this->search ?: null, breached: $this->late ?: null, perPage: 25);

        $page = match ($this->aba) {
            'pedidos'  => $query->requestedBy($userId, $filters),
            'sem-acao' => $query->unattendedForDispatcher($userId, $filters),
            default    => $query->openFor($userId, $filters),
        };

        return view('livewire.internal-returns.mine', [
            'list'      => $page,
            'counts'    => $query->countsFor($userId),
            'canPanel'  => auth()->user()->can('management') || auth()->user()->can('admin'),
            'dispatchs' => $query->dispatchServicesFor($userId),
            'hasOrigin' => $query->originsDispatchedBy($userId) !== [],
        ]);
    }
}
