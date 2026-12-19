<?php

namespace App\Http\Livewire\Config\System;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{SystemNotice, User};
use App\Services\Maintenance\SystemNoticeService;
use App\Support\Errors\ErrorCode;
use Carbon\Carbon;
use Livewire\{Component, WithPagination};

/**
 * Administração → Sistema → Avisos e manutenção, seção "Avisos do sistema" (docs/admin/MANUTENCAO_PROGRAMADA.md). Só o superadm.
 * Escreve o aviso (ex.: acessar o novo endereço), escolhe os perfis que veem e o período; cancela o que está no ar.
 */
class Notices extends Component
{
    use ShowsErrorAlert;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $title = '';

    public string $message = '';

    public string $linkUrl = '';

    public string $linkLabel = '';

    public array $profiles = [];

    public string $startsAt = '';

    public string $endsAt = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        $this->startsAt = now()->format('Y-m-d\TH:i');
        $this->endsAt   = now()->addDays(7)->setTime(23, 59)->format('Y-m-d\TH:i');
    }

    public function create(SystemNoticeService $service): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        try {
            $service->create([
                'title'      => $this->title,
                'message'    => $this->message,
                'link_url'   => $this->linkUrl,
                'link_label' => $this->linkLabel,
                'profiles'   => $this->profiles,
                'starts_at'  => Carbon::parse($this->startsAt),
                'ends_at'    => Carbon::parse($this->endsAt),
            ], auth()->user());

            $this->reset(['title', 'message', 'linkUrl', 'linkLabel', 'profiles']);
            $this->resetPage();
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Aviso publicado', 'text' => 'Aparece na próxima tela aberta, uma vez de manhã e uma à tarde, no período escolhido.', 'timer' => 4000]);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível publicar o aviso', ErrorCode::AdminUnexpected, ['title' => $this->title]);
        }
    }

    public function cancel(int $id, SystemNoticeService $service): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        try {
            $service->cancel(SystemNotice::findOrFail($id), auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível cancelar o aviso', ErrorCode::AdminUnexpected, ['notice_id' => $id]);
        }
    }

    /** Quantas pessoas ativas o aviso alcança com os perfis marcados (nenhum = todos). */
    private function reach(): int
    {
        $profiles = array_values(array_intersect($this->profiles, array_keys(SystemNotice::PROFILES)));

        return User::query()
            ->when($profiles, fn ($q) => $q->where(function ($q) use ($profiles) {
                foreach ($profiles as $p) {
                    $p === 'internal'
                        ? $q->orWhere(fn ($w) => $w->where('onlyparner', false)->orWhereNull('onlyparner'))
                        : $q->orWhere($p, true);
                }
            }))
            ->count();
    }

    public function render()
    {
        return view('livewire.config.system.notices', [
            'reach'   => $this->reach(),
            'notices' => SystemNotice::query()->with(['CreatedBy:id,name', 'CanceledBy:id,name'])->latest('starts_at')->paginate(10, ['*'], 'avisos'),
            'options' => SystemNotice::PROFILES,
            'maxDays' => SystemNoticeService::MAX_DAYS,
        ]);
    }
}
