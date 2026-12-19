<?php

namespace App\Http\Livewire\Config\System;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\ScheduledMaintenance;
use App\Services\Maintenance\MaintenanceService;
use App\Support\Errors\ErrorCode;
use Carbon\Carbon;
use Livewire\{Component, WithPagination};

/**
 * Administração → Sistema → Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md). Só o superadm (rota com `can:superadm`).
 * Agenda o aviso com contagem regressiva e o down automático desta região; cancela a agendada e libera a em andamento.
 */
class Maintenance extends Component
{
    use ShowsErrorAlert;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public string $startsAt = '';

    public int $expectedMinutes = 60;

    public string $message = MaintenanceService::DEFAULT_MESSAGE;

    public function mount(): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        $this->startsAt = now()->addHours(3)->startOfHour()->format('Y-m-d\TH:i');
    }

    public function schedule(MaintenanceService $service): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        try {
            $service->schedule(Carbon::parse($this->startsAt), (int) $this->expectedMinutes, $this->message, auth()->user());
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Manutenção agendada', 'text' => 'O aviso aparece para todos 2 h antes, com a contagem regressiva.', 'timer' => 4000]);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível agendar', ErrorCode::AdminUnexpected, ['starts_at' => $this->startsAt]);
        }
    }

    public function cancel(int $id, MaintenanceService $service): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        try {
            $service->cancel(ScheduledMaintenance::findOrFail($id), auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível cancelar', ErrorCode::AdminUnexpected, ['maintenance_id' => $id]);
        }
    }

    public function release(int $id, MaintenanceService $service): void
    {
        abort_unless(auth()->user()?->superadm, 403);

        try {
            $service->release(ScheduledMaintenance::findOrFail($id), auth()->user());
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Sistema liberado', 'text' => 'O SICODE voltou para todos.', 'timer' => 4000]);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível liberar', ErrorCode::AdminUnexpected, ['maintenance_id' => $id]);
        }
    }

    public function render()
    {
        $current = ScheduledMaintenance::query()
            ->whereIn('status', [ScheduledMaintenance::SCHEDULED, ScheduledMaintenance::ACTIVE])
            ->with('CreatedBy:id,name')
            ->orderBy('starts_at')
            ->first();

        return view('livewire.config.system.maintenance', [
            'current' => $current,
            'bypass'  => $current ? url($current->secret) : null,
            'history' => ScheduledMaintenance::query()->with(['CreatedBy:id,name', 'ReleasedBy:id,name', 'CanceledBy:id,name'])->latest('starts_at')->paginate(15),
            'limits'  => ['lead' => MaintenanceService::MIN_LEAD_MINUTES, 'min' => MaintenanceService::MIN_DURATION, 'max' => MaintenanceService::MAX_DURATION],
        ]);
    }
}
