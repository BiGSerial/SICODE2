<?php

namespace App\Console\Commands\System;

use App\Services\Maintenance\MaintenanceService;
use Illuminate\Console\Command;

/** Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md): a cada minuto, põe em manutenção a que chegou a hora. */
class MaintenanceTick extends Command
{
    protected $signature = 'sicode:maintenance-tick';

    protected $description = 'Manutenção programada: executa o down na hora marcada e registra a volta feita fora da tela.';

    public function handle(MaintenanceService $maintenance): int
    {
        $done = $maintenance->tick();

        // Roda a cada minuto: o log do agendador só ganha linha quando algo aconteceu.
        if ($done !== 'Nada a fazer.') {
            $this->line(now()->format('d/m/Y H:i:s') . ' ' . $done);
        }

        return self::SUCCESS;
    }
}
