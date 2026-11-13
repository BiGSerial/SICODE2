<?php

namespace App\Services\Dispatchs;

use App\Custom\Notestatus;
use App\Models\{Production, User};
use App\Support\Ops\Tone;
use Carbon\Carbon;

/** Linha do Histórico de despachos (`Dispatchs\Historic`): tudo o que a view desenha, já com tom semântico. */
class DispatchHistoryRowPresenter
{
    /** @return array<string, mixed> */
    public function present(Production $production): array
    {
        $note   = $production->Note;
        $status = $production->status === null ? null : Notestatus::status($production->status);

        return [
            'id'          => (int) $production->id,
            'note'        => $note?->note,
            'ri'          => (bool) $production->d5,
            'material'    => $note?->material,
            // Quem despachou, quem atribuiu e quem recebeu: nome e, embaixo, a empresa (a do usuário recebedor cai na da produção).
            'people' => [
                'dispatcher' => $this->person($production->Dispatcher),
                'assigner'   => $this->person($production->Att),
                'user'       => $this->person($production->User, $production->Company?->name),
            ],
            'dispatchAt'  => $production->dispatch_at,
            'attAt'       => $production->att_at,
            'completedAt' => $production->completed_at,
            'duration'    => $production->dispatch_at && $production->completed_at
                ? $production->dispatch_at->diffForHumans($production->completed_at, true, false, 2)
                : null,
            'stopped' => $production->stopped
                ? Carbon::now()->startOfDay()->addSeconds((int) $production->stopped)->diffForHumans(Carbon::now()->startOfDay(), true, false, 2)
                : null,
            'status' => [
                'label' => $status?->status ? strtr($status->status, ['Nao' => 'Não', 'Atribuido' => 'Atribuído']) : ($production->completed ? 'Concluído' : 'Em andamento'),
                'tone'  => $status ? Tone::forProductionStatus($production->status) : ($production->completed ? 'green' : 'amber'),
            ],
            'transferred' => (bool) $production->transferred,
            'rejected'    => (bool) $production->rejected,
            'result'      => $production->Analise?->conclusion,
        ];
    }

    /** @return array{name: ?string, company: ?string} */
    private function person(?User $user, ?string $fallbackCompany = null): array
    {
        return [
            'name'    => $user?->name,
            'company' => $user?->Company?->name ?? $fallbackCompany,
        ];
    }
}
