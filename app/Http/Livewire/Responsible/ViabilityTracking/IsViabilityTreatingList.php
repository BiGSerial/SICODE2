<?php

namespace App\Http\Livewire\Responsible\ViabilityTracking;

use App\Exports\Viability\ViabilitiesRejectedExport;
use App\Models\Viability;
use App\Services\Viability\ViabilityTrackingProfile;
use Illuminate\Database\Eloquent\Builder;
use Livewire\WithPagination;

/**
 * "Em tratativa" de viabilidade do Responsável e da Engenharia: viabilidades rejeitadas e não concluídas, em duas abas,
 * "Aguardando resposta" (status 4, Aguardando Contratante: cabe à EDP responder) e "Em tratativa" (as demais).
 * Lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10); a resposta é o modal `responsible.actions.viab-resp-responsible`.
 */
trait IsViabilityTreatingList
{
    use WithPagination;
    use WithViabilityTrackingFilters;

    /** awaiting | treating */
    public string $tab = 'awaiting';

    protected function awaitingStatus(): int
    {
        return 4;
    }

    protected function getListeners(): array
    {
        return ['refresh' => '$refresh', 'refresh_list' => '$refresh'];
    }

    protected function queryString(): array
    {
        return [
            'search'  => ['except' => '', 'as' => 'buscar'],
            'tab'     => ['except' => 'awaiting', 'as' => 'aba'],
            'page'    => ['except' => 1, 'as' => 'p'],
            'perPage' => ['except' => 50, 'as' => 'pp'],
            'filters' => ['except' => [], 'as' => 'f'],
        ];
    }

    public function mount(): void
    {
        $this->authorizeTracking();

        $this->tab     = $this->validTab($this->tab);
        $this->filters = $this->normalizeFilters((array) $this->filters);
    }

    private function validTab($tab): string
    {
        return $tab === 'treating' ? 'treating' : 'awaiting';
    }

    public function updatedTab(): void
    {
        $this->tab = $this->validTab($this->tab);
        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = $this->validTab($tab);
        $this->resetPage();
    }

    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->multinotas    = [];
        $this->advanceSearch = '';
        $this->clearListFilters();
    }

    /** Escopo da tela legada: rejeitadas, não concluídas; fora o superadm, só as da hierarquia do usuário (engenheiro da viabilidade). */
    protected function visibleViabilities(): Builder
    {
        $query = Viability::query()
            ->where('viabilities.rejected', true)
            ->where('viabilities.completed', false);

        if (!auth()->user()->superadm) {
            $query->whereIn('viabilities.engineer_id', auth()->user()->visibleUserIdsForWork());
        }

        return $query;
    }

    /** Recorte com busca e filtros, sem a aba (base da lista, do Excel e da contagem). */
    protected function treatingBaseQuery(): Builder
    {
        return $this->applyTrackingFilters($this->applyTrackingSearch($this->visibleViabilities()));
    }

    protected function treatingQuery(?string $tab = null): Builder
    {
        $awaiting = $this->validTab($tab ?? $this->tab) === 'awaiting';

        return $this->treatingBaseQuery()
            ->where('viabilities.status', $awaiting ? '=' : '!=', $this->awaitingStatus())
            ->orderBy('viabilities.updated_at')
            ->orderBy('viabilities.id');
    }

    /** Contagem das duas abas numa consulta só, no mesmo recorte. */
    protected function treatingCounts(): array
    {
        $row = $this->treatingBaseQuery()->toBase()
            ->selectRaw('COALESCE(SUM(viabilities.status = ?), 0) as awaiting', [$this->awaitingStatus()])
            ->selectRaw('COALESCE(SUM(viabilities.status != ?), 0) as treating', [$this->awaitingStatus()])
            ->first();

        return ['awaiting' => (int) ($row->awaiting ?? 0), 'treating' => (int) ($row->treating ?? 0)];
    }

    /** Excel da aba atual, com a mesma busca e os mesmos filtros da tela. */
    public function export_excel()
    {
        $this->authorizeTracking();

        $name = $this->tab === 'awaiting' ? 'viabilidades_rejeitadas_para_responder' : 'viabilidades_rejeitadas_aguardando_resolucao';

        return (new ViabilitiesRejectedExport($this->treatingQuery()))->download(date('Ymd_His') . '-' . $name . '.xlsx');
    }

    /** Pode abrir a resposta desta linha? "Aguardando resposta": os dois perfis; "Em tratativa": só quem tem `open_treating`. */
    public function canOpenResponse(bool $awaiting): bool
    {
        return $awaiting || $this->canTracking('open_treating');
    }

    /** Abre o modal de resposta conferindo, no servidor, a visibilidade da viabilidade e a capacidade do perfil. */
    public function openResponse($id): void
    {
        $this->authorizeTracking();

        $viability = $this->visibleViabilities()->whereKey((int) $id)->first(['viabilities.id', 'viabilities.status']);

        if (!$viability || !$this->canOpenResponse((int) $viability->status === $this->awaitingStatus())) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Esta viabilidade não está disponível para resposta nesta tela.',
                'timer'    => 4000,
            ]);

            return;
        }

        $this->emitTo('responsible.actions.viab-resp-responsible', 'getInfoResponse', $viability->id);
    }

    public function render()
    {
        $awaiting = $this->tab === 'awaiting';

        $lists = $this->treatingQuery()->paginate($this->perPage);
        $lists->getCollection()->load(array_merge($this->trackingRowRelations(), ['Form:id,viability_id,reason', 'Engineer:id,name,email']));

        return view('livewire.responsible.viability-tracking.treating', [
            'lists'        => $lists,
            'tacitFileIds' => $this->tacitFileIdsFor($lists),
            'counts'       => $this->treatingCounts(),
            'awaiting'     => $awaiting,
            'canOpen'      => $this->canOpenResponse($awaiting),
            'hasCriteria'  => $this->hasTrackingCriteria(),
            'area'         => ViabilityTrackingProfile::area($this->trackingProfile()),
            'listRoute'    => route(ViabilityTrackingProfile::route($this->trackingProfile(), 'viab_list')),
        ]);
    }
}
