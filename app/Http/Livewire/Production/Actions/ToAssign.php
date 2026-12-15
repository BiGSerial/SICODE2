<?php

namespace App\Http\Livewire\Production\Actions;

use App\Custom\Notestatus;
use App\Models\{Company, Production, User};
use App\Services\Dispatch\DispatchWorkflowService;
use App\Support\Errors\{CodedException, ErrorCode, UnexpectedError};
use App\Support\SicodeRules;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Atribuir responsável a uma atividade (menu "⋮" da linha) ou a várias (barra de seleção dos controles), no padrão `.ops-modal`
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md §11). A regra é a do `DispatchWorkflowService::assignProduction` (empresa acessível, usuário da
 * empresa, atividade não encerrada); em massa, a tela mostra antes quais ficam de fora e por quê, e atribui as demais uma a uma
 * (cada uma mantém o próprio Retorno Interno). Atividade com responsável, aberta pelo menu da linha: pergunta se desatribui (como antes).
 */
class ToAssign extends Component
{
    /** Status da atividade (Notestatus) que a atribuição em massa deixa de fora, salvo "Incluir as em pausa". */
    public const STATUS_PAUSED = 4;

    /** Linhas listadas no modal em massa (o resumo conta todas). */
    public const LIST_LIMIT = 60;

    public bool $open = false;

    public bool $mass = false;

    /** @var array<int, int> */
    public array $productionIds = [];

    public $companySelected = null;

    public $userSelected = null;

    public bool $ri = false;

    public bool $includePaused = false;

    /** Busca do responsável (nome) e, em massa, da nota na lista de selecionadas. */
    public string $userSearch = '';

    public string $rowSearch = '';

    protected $listeners = [
        'toAssign',
        'toAssignMany',
        '700e54930f6ada5cdd88f7d276f022319f0a488b' => 'executeRemoveAssign',
    ];

    // ---------- Abrir ----------

    /** Menu da linha: com responsável (EDP) pergunta se desatribui; sem responsável (ou parceira), abre o modal. */
    public function toAssign($production): void
    {
        $production = Production::with('note:id,note', 'user:id,name')->find(is_array($production) ? ($production['id'] ?? null) : $production);

        if (!$production) {
            return;
        }

        $this->resetModal();
        $this->productionIds = [(int) $production->id];

        if ($production->user_id && !auth()->user()?->contract) {
            $this->askRemoveAssign($production);

            return;
        }

        if (!SicodeRules::userCanAccessCompany(auth()->user(), $production->company_id)) {
            $this->warn('Você não tem permissão para atribuir atividade desta empresa.');

            return;
        }

        $this->ri              = (bool) $production->d5;
        $this->companySelected = $production->company_id ? (string) $production->company_id : null;
        $this->open            = true;
    }

    /** Barra de seleção dos controles: várias atividades de uma vez. */
    public function toAssignMany($ids): void
    {
        $ids = collect((array) $ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();

        if ($ids === []) {
            $this->warn('Nenhuma atividade foi selecionada para atribuição.');

            return;
        }

        $this->resetModal();
        $this->productionIds = $ids;
        $this->mass          = true;

        // Mesma empresa em todas: já vem escolhida.
        $companies             = $this->productions->pluck('company_id')->filter()->unique();
        $this->companySelected = $companies->count() === 1 ? (string) $companies->first() : null;
        $this->open            = true;
    }

    /** Busca nova: se o responsável escolhido saiu do resultado, limpa a escolha; com um só resultado, já escolhe. */
    public function updatedUserSearch(): void
    {
        $ids = $this->users->pluck('id')->map(fn ($id) => (string) $id);

        if ($this->userSelected && !$ids->contains((string) $this->userSelected)) {
            $this->userSelected = null;
        }

        if ($ids->count() === 1) {
            $this->userSelected = $ids->first();
        }
    }

    /** Linhas da lista em massa que batem com a busca de nota (o resumo e a atribuição continuam valendo para todas). */
    public function visibleRows(Collection $productions): Collection
    {
        $term = preg_replace('/\D+/', '', $this->rowSearch);

        return $term === '' ? $productions : $productions->filter(fn (Production $p) => str_contains((string) $p->note?->note, $term))->values();
    }

    public function updatedCompanySelected(): void
    {
        $this->userSelected = null;
        $this->userSearch   = '';

        if ($this->companySelected && !SicodeRules::userCanAccessCompany(auth()->user(), $this->companySelected)) {
            $this->companySelected = null;
        }
    }

    // ---------- Dados do modal ----------

    /** @return Collection<int, Production> */
    public function getProductionsProperty(): Collection
    {
        if ($this->productionIds === []) {
            return collect();
        }

        return Production::query()
            ->with(['note:id,note,lexp,rubrica,material,group4', 'service:id,uuid,service', 'user:id,name', 'company:id,name'])
            ->whereIn('id', $this->productionIds)
            ->get()
            ->sortBy(fn (Production $p) => array_search((int) $p->id, $this->productionIds, true))
            ->values();
    }

    public function getServiceUuidProperty(): ?string
    {
        return $this->productions->first()?->service_id;
    }

    /** Empresas com contrato na atividade (a parceira só vê as dela). */
    public function getCompaniesProperty(): Collection
    {
        if (!$this->serviceUuid) {
            return collect();
        }

        return Company::whereRelation('contracts.services', fn ($q) => $q->where('uuid', $this->serviceUuid))
            ->when(auth()->user()?->contract, function ($q) {
                $ids = SicodeRules::visibleCompanyIdsFor(auth()->user());

                return count($ids) ? $q->whereIn('id', $ids) : $q->whereRaw('0 = 1');
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /** Usuários da empresa escolhida habilitados na atividade (a atribuição só aceita alguém desta lista). */
    public function getUsersProperty(): Collection
    {
        if (!$this->companySelected || !$this->serviceUuid) {
            return collect();
        }

        $company = $this->companySelected;

        $term = trim($this->userSearch);

        // Só quem está HABILITADO na atividade (`service_users.service = true`, a mesma regra do modal de despacho); excluído fica de fora.
        return User::whereRelation('ToServices', fn ($q) => $q->where('service_id', $this->serviceUuid)->where('service', true))
            ->where(fn ($q) => $q->where('company_id', $company)->orWhereRelation('Companies', 'companies.id', $company))
            ->when($term !== '', fn ($q) => $q->where('name', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $term) . '%'))
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    /**
     * Por que uma atividade fica de fora da atribuição (null = vai ser atribuída). A mesma regra do serviço de despacho, dita antes.
     */
    public function exclusionReason(Production $production): ?string
    {
        return match (true) {
            (bool) $production->completed                                               => 'Finalizada',
            (int) $production->status === self::STATUS_PAUSED && !$this->includePaused  => 'Em pausa',
            !SicodeRules::userCanAccessCompany(auth()->user(), $production->company_id) => 'Sem permissão para a empresa',
            default                                                                     => null,
        };
    }

    /** @return array{eligible: Collection<int, Production>, excluded: Collection<int, Production>, paused: int} */
    public function getSplitProperty(): array
    {
        $productions = $this->productions;

        return [
            'eligible' => $productions->filter(fn (Production $p) => $this->exclusionReason($p) === null)->values(),
            'excluded' => $productions->reject(fn (Production $p) => $this->exclusionReason($p) === null)->values(),
            'paused'   => $productions->filter(fn (Production $p) => !$p->completed && (int) $p->status === self::STATUS_PAUSED)->count(),
        ];
    }

    // ---------- Atribuir ----------

    public function assign(): void
    {
        $this->validate(
            ['companySelected' => 'required', 'userSelected' => 'required'],
            ['companySelected.required' => 'Escolha a empresa.', 'userSelected.required' => 'Escolha o responsável.'],
        );

        $company = Company::find($this->companySelected);
        $user    = $this->users->firstWhere('id', $this->userSelected) ? User::find($this->userSelected) : null;

        if (!$company || !$user) {
            $this->addError('userSelected', 'Escolha um responsável da empresa selecionada.');

            return;
        }

        $eligible = $this->split['eligible'];

        if ($eligible->isEmpty()) {
            $this->warn('Nenhuma das atividades selecionadas pode ser atribuída.');

            return;
        }

        $service = app(DispatchWorkflowService::class);
        $done    = 0;
        $errors  = [];

        foreach ($eligible as $production) {
            try {
                // Em massa, cada atividade mantém o próprio Retorno Interno; na individual vale a caixa do modal.
                $service->assignProduction($production, $company, $user, auth()->user(), $this->mass ? (bool) $production->d5 : (bool) $this->ri);
                $done++;
            } catch (CodedException $e) {
                $errors[$e->userMessage()][] = $production->note?->note;
            } catch (\Throwable $e) {
                $errors[UnexpectedError::report($e, ErrorCode::DispatchUnexpected, ['production_id' => $production->id])][] = $production->note?->note;
            }
        }

        $skipped = $this->split['excluded']->count();
        $failed  = collect($errors)->flatten()->count();
        $detail  = collect($errors)->map(fn ($notes, $msg) => $msg . ': ' . implode(', ', array_filter($notes)))->implode('<br>');

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => $failed ? 'warning' : 'success',
            'title'    => $done === 1 && !$this->mass ? 'Atividade atribuída' : "{$done} atividade(s) atribuída(s) a {$user->name}",
            'html'     => trim(($skipped ? "{$skipped} ficaram de fora (finalizadas, em pausa ou sem permissão)." : '') . ($failed ? '<br>' . $detail : '')),
            'timer'    => $failed ? null : 3000,
        ]);

        $this->emitUp('refresh_list');
        $this->emitUp('massActionDone');
        $this->close();
    }

    public function close(): void
    {
        $this->resetModal();
        $this->resetErrorBag();
    }

    // ---------- Desatribuir (uma atividade, pelo menu da linha) ----------

    private function askRemoveAssign(Production $production): void
    {
        $this->dispatchBrowserEvent('alertar', [
            'title'         => 'Desatribuir usuário',
            'msg'           => "<p class='fw-bold'>Desatribuir <strong>" . e($production->user?->name) . '</strong> de <strong>' . e($production->note?->note) . '</strong>?</p>',
            'icon'          => 'question',
            'btnOktxt'      => 'Sim, desatribuir',
            'btnCanceltxt'  => 'Cancelar',
            'action'        => '700e54930f6ada5cdd88f7d276f022319f0a488b',
            'cancel_titulo' => 'Cancelado',
            'cancel_msg'    => 'Nenhum usuário foi desatribuído.',
        ]);
    }

    public function executeRemoveAssign(): void
    {
        $production = Production::find($this->productionIds[0] ?? null);

        if (!$production) {
            return;
        }

        try {
            app(DispatchWorkflowService::class)->unassignProduction($production, auth()->user());

            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Usuário desatribuído', 'timer' => 2500]);
            $this->emitUp('refresh_list');
        } catch (CodedException $e) {
            $this->warn($e->userMessage());
        } catch (\Throwable $e) {
            $message = UnexpectedError::report($e, ErrorCode::DispatchUnexpected, ['production_id' => $production->id]);
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'error', 'title' => $message, 'timer' => 10000]);
        }

        $this->resetModal();
    }

    public function statusLabel(Production $production): string
    {
        return Notestatus::status($production->status)->status;
    }

    public function render()
    {
        return view('livewire.production.actions.to-assign', [
            'productions' => $this->open ? $this->productions : collect(),
            'split'       => $this->open ? $this->split : ['eligible' => collect(), 'excluded' => collect(), 'paused' => 0],
            'companies'   => $this->open ? $this->companies : collect(),
            'users'       => $this->open ? $this->users : collect(),
        ]);
    }

    private function resetModal(): void
    {
        $this->open            = false;
        $this->mass            = false;
        $this->productionIds   = [];
        $this->companySelected = null;
        $this->userSelected    = null;
        $this->ri              = false;
        $this->includePaused   = false;
        $this->userSearch      = '';
        $this->rowSearch       = '';
    }

    private function warn(string $message): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => $message, 'timer' => 3500]);
    }
}
