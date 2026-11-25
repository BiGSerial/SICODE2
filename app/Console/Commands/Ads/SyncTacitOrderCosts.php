<?php

namespace App\Console\Commands\Ads;

use App\Services\Ads\OrderServiceCostResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Grava `orders.service_cost` (custo orçado da base de custos do SAP, base da multa) das ordens de informes com ADS tácita
 * que ainda não têm custo. Ordem cancelada fica de fora (não entra na base da multa).
 */
class SyncTacitOrderCosts extends Command
{
    protected $signature = 'ads:sync-tacit-costs
        {--from= : Só informes com data a partir de (Y-m-d); padrão: todos}
        {--to= : Só informes com data até (Y-m-d); padrão: todos}
        {--chunk=500 : Ordens por consulta à base de custos}';

    protected $description = 'Busca na base de custos do SAP o custo das ordens das ADS tácitas que ainda estão sem custo (base da multa).';

    public function handle(OrderServiceCostResolver $resolver): int
    {
        $from  = $this->option('from') ?: null;
        $to    = $this->option('to') ?: null;
        $range = $from || $to ? ' (informes de ' . ($from ?? 'início') . ' a ' . ($to ?? 'hoje') . ')' : '';

        $ids = DB::table('adsforms as af')
            ->join('order_work_report as owr', 'owr.work_report_id', '=', 'af.work_report_id')
            ->join('orders as o', 'o.id', '=', 'owr.order_id')
            ->join('work_reports as wr', 'wr.id', '=', 'af.work_report_id')
            ->where('af.tacit', true)
            ->where('o.canceled', false)
            ->whereNull('o.service_cost')
            ->when($from, fn ($q) => $q->whereDate('wr.informed_at', '>=', $from))
            ->when($to, fn ($q) => $q->whereDate('wr.informed_at', '<=', $to))
            ->distinct()
            ->pluck('o.id')
            ->all();

        if ($ids === []) {
            $this->info('Nenhuma ordem de ADS tácita sem custo' . $range . '.');

            return self::SUCCESS;
        }

        $this->info(count($ids) . ' ordem(ns) de ADS tácita sem custo' . $range . '.');
        $bar   = $this->output->createProgressBar(count($ids));
        $total = 0;

        foreach (array_chunk($ids, max(50, (int) $this->option('chunk'))) as $chunk) {
            try {
                $total += $resolver->fillMissing($chunk);
            } catch (Throwable $e) {
                $bar->clear();
                $this->error('Base de custos indisponível: ' . mb_substr($e->getMessage(), 0, 200));
                $this->line("Gravadas até aqui: {$total}.");

                return self::FAILURE;
            }

            $bar->advance(count($chunk));
        }

        $bar->finish();
        $this->newLine();
        $this->info("Custo gravado em {$total} ordem(ns).");

        return self::SUCCESS;
    }
}
