<?php

namespace App\Console\Commands\InternalReturn;

use App\Services\InternalReturn\InternalReturnMaintenance;
use Illuminate\Console\Command;

/** Rotina do RI (docs/ri/PLANO_RI.md §3.7). Sem `--remind`: estouro, aceite tácito e executor excluído. Com `--remind`: lembrete diário. */
class Tick extends Command
{
    protected $signature = 'internal-returns:tick {--remind : envia o lembrete diário (executores e solicitantes)}';

    protected $description = 'Retorno Interno: estouro de prazo, aceite tácito, executor excluído e lembrete diário.';

    public function handle(InternalReturnMaintenance $maintenance): int
    {
        if ($this->option('remind')) {
            $r = $maintenance->remindDaily();
            $this->info("Lembretes: {$r['executors']} executor(es), {$r['requesters']} solicitante(s).");

            return self::SUCCESS;
        }

        $s = $maintenance->tick();
        $this->info("Estouros: {$s['breached']} · aceites tácitos: {$s['tacit']} · de volta à fila: {$s['requeued']} · falhas: {$s['failed']}");

        return $s['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
