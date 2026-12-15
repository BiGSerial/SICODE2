<?php

namespace App\Http\Livewire\Closure\Inbox;

use App\Http\Livewire\Concerns\{PicksInternalReturnCategory, ShowsErrorAlert};
use App\Models\{Company, Order, ServiceUser, Subcategory, User};
use App\Services\Closure\{ClosureArea, ClosureInternalReturnService};
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * Modal "Despachar para antecipar" do Em acompanhamento (despacho de Medição/Fiscalização): o despachante escolhe um usuário da
 * atividade e o que resolver; vira um RI do Encerramento já na pilha dele (ClosureInternalReturnService::anticipate).
 */
class Anticipate extends Component
{
    use PicksInternalReturnCategory;
    use ShowsErrorAlert;

    public string $area = ClosureArea::MEASUREMENT;

    public ?int $orderId = null;

    public string $companyId = '';

    public string $userId = '';

    public string $message = '';

    protected $listeners = ['closureAnticipateOpen' => 'open'];

    public function mount(string $area): void
    {
        $this->area = $area;
    }

    public function open(int $orderId): void
    {
        $this->guard();
        $this->close();

        // Ordem fora do recorte da caixa (id vem do navegador): não abre.
        if (!in_array($orderId, app(\App\Services\Closure\Queries\ClosureInboxQuery::class)->accompanyingIds($this->area, []), true)) {
            return;
        }

        $this->orderId   = $orderId;
        $mine            = (string) auth()->user()->company_id;
        $this->companyId = $this->companies()->contains(fn ($c) => (string) $c->id === $mine) ? $mine : '';
    }

    public function close(): void
    {
        $this->reset(['orderId', 'companyId', 'userId', 'message']);
        $this->resetRiCategory();
        $this->resetErrorBag();
    }

    public function updatedCompanyId(): void
    {
        $this->userId = '';
    }

    public function submit(): void
    {
        $this->guard();

        $this->validate($this->riCategoryRules() + [
            'userId'  => 'required',
            'message' => 'required|string|max:2000',
        ], $this->riCategoryMessages() + [
            'userId.required'  => 'Escolha quem vai resolver.',
            'message.required' => 'Diga o que precisa ser resolvido.',
        ]);

        $order       = Order::query()->find($this->orderId);
        $service     = ClosureArea::service($this->area);
        $executor    = User::query()->find($this->userId);
        $subcategory = Subcategory::query()->find($this->riSubcategoryId);

        if (!$order || !$service || !$executor || !$subcategory) {
            $this->close();

            return;
        }

        try {
            app(ClosureInternalReturnService::class)->anticipate($order, $service, $executor, auth()->user(), $this->message, $subcategory);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível despachar', ErrorCode::InternalReturnUnexpected, ['order_id' => $order->id, 'area' => $this->area]);

            return;
        }

        $this->close();
        $this->emitUp('closureAnticipated');
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Despachado para ' . $executor->name, 'html' => '<p class="mb-0">A obra está em <strong>Meus RIs</strong> do usuário. Quem assumir a Ordem no Encerramento acompanha e valida.</p>', 'timer' => 4500]);
    }

    protected function riDestination(): ?string
    {
        return ClosureArea::service($this->area)?->uuid;
    }

    /** Empresas com usuário que atende a atividade. */
    private function companies(): Collection
    {
        return Company::query()->whereIn('id', User::query()->whereIn('id', $this->linkedUsers())->select('company_id'))->orderBy('name')->get(['id', 'name']);
    }

    private function linkedUsers(): \Illuminate\Database\Eloquent\Builder
    {
        return ServiceUser::query()->where('service_id', (string) $this->riDestination())->where('service', true)->select('user_id');
    }

    private function guard(): void
    {
        abort_unless(ClosureArea::hasInbox($this->area) && auth()->user()?->can('closure.inbox.' . strtolower($this->area) . '.dispatch'), 403);
    }

    public function render()
    {
        $order = $this->orderId ? Order::query()->with('Note:id,note')->find($this->orderId) : null;

        return view('livewire.closure.inbox.anticipate', [
            'order'     => $order,
            'companies' => $order ? $this->companies() : collect(),
            'users'     => $order && $this->companyId !== '' ? User::query()->where('company_id', $this->companyId)->whereIn('id', $this->linkedUsers())->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
