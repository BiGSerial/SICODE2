<?php

namespace App\Http\Livewire\InternalReturns;

use App\Enum\InternalReturnStatus;
use App\Models\Service;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnFilters;
use App\Services\InternalReturn\Support\InternalReturnSettings;
use Livewire\{Component, WithPagination};

/**
 * "Meus RIs" (docs/ri/PLANO_RI.md §3.9): o que está comigo para resolver, o que eu pedi (acompanhamento da origem) e os retornos sem
 * ação das origens que eu despacho. Só leitura pelo InternalReturnQuery; as ações ficam no Detalhe (InternalReturns\Show).
 */
class Mine extends Component
{
    use WithPagination;

    /** Ação feita no modal do RI: a lista se atualiza. */
    protected $listeners = ['internalReturnChanged' => '$refresh'];

    public const TABS = ['resolver' => 'Para resolver', 'pedidos' => 'Meus pedidos', 'sem-acao' => 'Retornos sem ação'];

    protected $paginationTheme = 'bootstrap';

    public string $aba = 'resolver';

    public string $search = '';

    public bool $late = false;

    /**
     * Recorte por atividade (menu da atividade → Retorno interno): `resolver` = RIs com o usuário neste destino;
     * `solicitados` = RIs que o usuário pediu pelas origens desta atividade. Sem recorte = visão geral (HOME).
     */
    public ?string $service = null;

    public ?string $scope = null;

    /** Origens do recorte (atividade de serviço ou área com menu próprio, ex.: Engenharia). @var list<string> */
    public array $origins = [];

    public function queryString(): array
    {
        return ['aba' => ['except' => 'resolver'], 'search' => ['except' => '', 'as' => 'busca'], 'late' => ['except' => false, 'as' => 'atrasados']];
    }

    public function mount(?string $service = null, ?string $scope = null, ?string $area = null): void
    {
        $settings      = app(InternalReturnSettings::class);
        $this->service = $service;
        $this->scope   = in_array($scope, ['resolver', 'solicitados'], true) ? $scope : null;

        if ($this->scope === 'solicitados') {
            $this->origins = $service ? $settings->originsControlledBy(Service::query()->where('uuid', $service)->value('folder'), \App\Services\InternalReturn\Models\OriginSetting::CONTROL_REQUESTER) : [];
        } elseif ($area) {
            $this->scope   = 'solicitados';
            $this->origins = $settings->originsOfArea($area);
        }

        $tabs = $this->tabs();

        // Visão geral sem aba escolhida na URL: abre na primeira aba que tem algo (não numa lista vazia com trabalho em outra).
        if (!$this->scope && !request()->has('aba')) {
            $this->aba = self::firstTabWithWork(app(InternalReturnQuery::class)->countsFor((string) auth()->id()));
        }

        $this->aba = array_key_exists($this->aba, $tabs) ? $this->aba : array_key_first($tabs);
    }

    /** Cartão "Com prazo estourado": os RIs para resolver, só os atrasados. */
    public function showLate(): void
    {
        $this->aba  = 'resolver';
        $this->late = true;
        $this->resetPage();
    }

    /** Cartão "Na fila do seu despacho": com uma atividade só, abre a fila de RI dela (com mais, os botões ficam logo abaixo). */
    public function openDispatch()
    {
        $queue = app(InternalReturnQuery::class)->dispatchQueueFor((string) auth()->id());

        return count($queue) === 1 ? redirect()->route('dispatch.d5', ['service' => $queue[0]['service']]) : null;
    }

    /** Aba de "Meus RIs" onde está o trabalho: resolver, validar (Meus pedidos) ou retornos sem ação; senão, Para resolver. */
    public static function firstTabWithWork(\App\Services\InternalReturn\Data\InternalReturnCounts $counts): string
    {
        return match (true) {
            $counts->toExecute > 0  => 'resolver',
            $counts->toValidate > 0 => 'pedidos',
            $counts->unattended > 0 => 'sem-acao',
            default                 => 'resolver',
        };
    }

    /** Clicar no selo do RI abre o Detalhe (pedido, conversa e histórico). */
    public function openRi(int $id)
    {
        $this->emitTo('internal-returns.show', 'openRi', $id);
    }

    public function setTab(string $tab): void
    {
        $tabs      = $this->tabs();
        $this->aba = array_key_exists($tab, $tabs) ? $tab : array_key_first($tabs);
        $this->resetPage();
    }

    /** Abas do recorte: no destino, só "Para resolver"; na origem, os pedidos (e os sem ação, para quem despacha a origem). */
    private function tabs(): array
    {
        return match ($this->scope) {
            'resolver'    => ['resolver' => 'Para resolver'],
            'solicitados' => ['pedidos' => 'RIs solicitados'] + (array_intersect($this->origins, app(InternalReturnQuery::class)->originsDispatchedBy((string) auth()->id())) ? ['sem-acao' => self::TABS['sem-acao']] : []),
            default       => self::TABS,
        };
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
        $filters = new InternalReturnFilters(
            search: $this->search ?: null,
            destinationServiceId: $this->scope === 'resolver' ? $this->service : null,
            breached: $this->late ?: null,
            perPage: 25,
            originKeys: $this->scope === 'solicitados' ? ($this->origins ?: ['-']) : [],
        );

        $page = match ($this->aba) {
            'pedidos'  => $query->requestedBy($userId, $filters),
            'sem-acao' => $query->unattendedForDispatcher($userId, $filters),
            default    => $query->openFor($userId, $filters),
        };

        return view('livewire.internal-returns.mine', [
            'list'      => $page,
            'ahead'     => $query->withOriginEffect($page->getCollection()->map(fn ($ri) => $ri->ref->id)->all(), 'anticipated'),
            'counts'    => $this->scope ? null : $query->countsFor($userId),
            'scoped'    => $this->scope ? $this->scopedCounts($query, $userId, $filters) : null,
            'tabs'      => $this->tabs(),
            'title'     => $this->scope ? ($this->scope === 'resolver' ? 'Meus RIs' : 'RIs solicitados') . ($this->service ? ' · ' . Service::query()->where('uuid', $this->service)->value('service') : '') : 'Meus RIs',
            'canPanel'  => auth()->user()->can('management') || auth()->user()->can('admin'),
            'dispatchs' => $query->dispatchServicesFor($userId),
            'queue'     => $this->scope ? [] : $query->dispatchQueueFor($userId),
            'hasOrigin' => $query->originsDispatchedBy($userId) !== [],
        ]);
    }

    /** Números do recorte (os mesmos filtros da lista, sem a busca). @return array<string, int> */
    private function scopedCounts(InternalReturnQuery $query, string $userId, InternalReturnFilters $filters): array
    {
        $base = fn (array $extra = []) => new InternalReturnFilters(...array_merge([
            'destinationServiceId' => $filters->destinationServiceId,
            'originKeys'           => $filters->originKeys,
            'perPage'              => 1,
        ], $extra));

        if ($this->scope === 'resolver') {
            return [
                'open'     => $query->openFor($userId, $base())->total(),
                'breached' => $query->openFor($userId, $base(['breached' => true]))->total(),
            ];
        }

        return [
            'open'       => $query->requestedBy($userId, $base(['statuses' => array_values(array_filter(InternalReturnStatus::active(), fn ($s) => $s !== InternalReturnStatus::DELIVERED))]))->total(),
            'toValidate' => $query->requestedBy($userId, $base(['statuses' => [InternalReturnStatus::DELIVERED]]))->total(),
        ];
    }
}
