<?php

namespace App\Http\Livewire\InternalReturns;

use App\Enum\{InternalReturnAction as Action, InternalReturnCancelledAs, InternalReturnStatus as Status};
use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{File, Production, ServiceUser, User};
use App\Services\Files\FileStorageService;
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Data\{ComplementData, DeliveryData, InternalReturnRef, InternalReturnView};
use App\Support\Errors\ErrorCode;
use Livewire\{Component, WithFileUploads};
use Throwable;

/**
 * Detalhe do RI (docs/ri/PLANO_RI.md §3.9): o pedido, a situação, o histórico e a conversa solicitante ↔ executor (com anexos e as
 * conversas anteriores da mesma Nota × atividade). As ações aparecem conforme o papel de quem vê e a matriz estado × ação;
 * toda ação passa pelo contrato InternalReturns (que valida de novo a permissão).
 */
class Show extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    public int $reclaimId;

    public string $tab = 'conversa';

    public string $message = '';

    /** @var array<int, \Livewire\TemporaryUploadedFile> */
    public $attachments = [];

    /** validate | return | complement | cancel | deliver | route | '' */
    public string $acting = '';

    public string $reason = '';

    public string $routeTo = '';

    public function mount(int $reclaimId): void
    {
        abort_unless(app(InternalReturnQuery::class)->canView(InternalReturnRef::of($reclaimId), (string) auth()->id()), 403);
        $this->reclaimId = $reclaimId;
    }

    private function ref(): InternalReturnRef
    {
        return InternalReturnRef::of($this->reclaimId);
    }

    public function open(string $action): void
    {
        $this->acting  = in_array($action, ['validate', 'return', 'complement', 'cancel', 'deliver', 'route'], true) ? $action : '';
        $this->reason  = '';
        $this->routeTo = '';
        $this->attachments = [];
    }

    public function closeAction(): void
    {
        $this->acting = '';
    }

    public function start(): void
    {
        $this->run(fn ($api, $ref, $user) => $api->start($ref, $user), 'RI iniciado');
    }

    public function confirm(): void
    {
        $this->validate(['attachments.*' => 'file|max:51200']);

        $files = array_values($this->attachments ?: []);
        $msg   = match ($this->acting) {
            'validate'   => 'RI validado e encerrado',
            'return'     => 'RI devolvido para correção',
            'complement' => 'Pedido complementado',
            'cancel'     => 'RI cancelado',
            'deliver'    => 'RI entregue à origem',
            'route'      => 'Retorno encaminhado',
            default      => null,
        };

        if (!$msg) {
            return;
        }

        $ok = $this->run(function (InternalReturns $api, InternalReturnRef $ref, User $user) use ($files) {
            match ($this->acting) {
                'validate'   => $api->validate($ref, $user),
                'return'     => $api->returnForFix($ref, $user, $this->reason, $files),
                'complement' => $api->complement($ref, $user, new ComplementData($this->reason, null, null, $files)),
                'cancel'     => $api->cancel($ref, $user, $this->cancelAs(), $this->reason),
                'deliver'    => $api->deliver($ref, $user, new DeliveryData($this->reason ?: null, $files)),
                'route'      => $api->route($ref, $user, User::query()->findOrFail($this->routeTo)),
            };
        }, $msg);

        if ($ok) {
            $this->acting      = '';
            $this->reason      = '';
            $this->attachments = [];
        }
    }

    public function send(): void
    {
        $this->validate(['attachments.*' => 'file|max:51200']);

        if ($this->run(fn ($api, $ref, $user) => $api->postMessage($ref, $user, $this->message, array_values($this->attachments ?: [])), null)) {
            $this->message     = '';
            $this->attachments = [];
        }
    }

    /** Baixa um anexo da conversa deste RI (ou dos RIs anteriores da mesma Nota × atividade). */
    public function download(int $fileId)
    {
        $allowed = app(InternalReturnQuery::class)->conversation($this->ref())->flatMap(fn ($m) => array_column($m->files, 'id'))->contains($fileId);
        abort_unless($allowed, 403);

        $file    = File::query()->findOrFail($fileId);
        $storage = app(FileStorageService::class);

        return $storage->exists($file) ? $storage->download($file) : null;
    }

    private function run(callable $action, ?string $success): bool
    {
        try {
            $action(app(InternalReturns::class), $this->ref(), auth()->user());
        } catch (Throwable $e) {
            $this->errorAlert($e, 'Não foi possível concluir', ErrorCode::InternalReturnUnexpected, ['reclaim_id' => $this->reclaimId]);

            return false;
        }

        if ($success) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $success, 'timer' => 2500]);
        }

        return true;
    }

    private function cancelAs(): InternalReturnCancelledAs
    {
        $view = app(InternalReturnQuery::class)->find($this->ref());

        return $view && (string) $view->requestedBy === (string) auth()->id() ? InternalReturnCancelledAs::ORIGIN
            : ($this->isDestinationDispatcher($view) ? InternalReturnCancelledAs::DISPATCHER : InternalReturnCancelledAs::ORIGIN);
    }

    private function isDestinationDispatcher(?InternalReturnView $view): bool
    {
        return $view && ServiceUser::query()->where('service_id', $view->destinationServiceId)->where('user_id', auth()->id())->where('dispatch', true)->exists();
    }

    /** Ações disponíveis para quem vê (a regra final é do módulo). @return array<string, bool> */
    private function actions(InternalReturnView $view): array
    {
        $user       = auth()->user();
        $me         = (string) $user->id;
        $status     = $view->effectiveStatus;
        $admin      = (bool) ($user->admin || $user->superadm);
        $requester  = (string) $view->requestedBy === $me;
        $originDisp = $view->originKey && in_array($view->originKey, app(InternalReturnQuery::class)->originsDispatchedBy($me), true);
        $destDisp   = $this->isDestinationDispatcher($view);
        $prodUser   = $view->productionId ? (string) Production::query()->whereKey($view->productionId)->value('user_id') : null;
        $executor   = (string) $view->executorUserId === $me || $prodUser === $me;

        return [
            'start'      => !$view->isLegacy() && $executor && Action::START->allowedFrom($status),
            'deliver'    => ($executor || $destDisp || $admin) && Action::DELIVER->allowedFrom($status),
            'validate'   => !$view->isLegacy() && ($requester || $originDisp || $admin) && Action::VALIDATE->allowedFrom($status),
            'return'     => !$view->isLegacy() && ($requester || $originDisp || $admin) && Action::RETURN_FOR_FIX->allowedFrom($status),
            'complement' => !$view->isLegacy() && $requester && Action::COMPLEMENT->allowedFrom($status),
            'cancel'     => ($requester || $originDisp || $destDisp || $admin) && Action::CANCEL->allowedFrom($status),
            'route'      => ($originDisp || $admin) && Action::ROUTE->allowedFrom($status),
            'message'    => Action::POST_MESSAGE->allowedFrom($status),
        ];
    }

    public function render()
    {
        $query = app(InternalReturnQuery::class);
        $view  = $query->find($this->ref());
        abort_unless($view, 404);

        $timeline = $query->timeline($this->ref());
        $names    = User::withTrashed()->whereIn('id', $timeline->pluck('actorId')->merge($timeline->pluck('holderUserId'))->filter()->unique())->pluck('name', 'id');

        return view('livewire.internal-returns.show', [
            'ri'           => $view,
            'can'          => $this->actions($view),
            'conversation' => $query->conversation($this->ref()),
            'timeline'     => $timeline,
            'names'        => $names,
            'routeOptions' => $this->acting === 'route' && $view->originKey
                ? app(\App\Services\InternalReturn\Support\InternalReturnOrigins::class)->get($view->originKey)->dispatchers()->sortBy('name')
                : collect(),
            'states'       => Status::class,
        ]);
    }
}
