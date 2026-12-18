<?php

namespace App\Console\Commands\SqlLog;

use App\Console\Commands\Concerns\ShowsProgress;
use App\Models\AdsExtraction;
use App\Models\SicodeSql\LogAdsItens;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Publica ads_items (linhas lidas das ADS) em dbo.log_ads_itens, com o informe, a origem (Parceira | Fiscal: de quem é o
 * arquivo) e o canal (só onde foi processado). Todas as versões vão para o log; a vigente de cada origem tem is_current = 1.
 *
 * ads_items não muda depois de gravado; o que muda é a leitura (is_current, superseded_*), que atualiza ads_extractions.updated_at.
 * Por isso o incremental olha a leitura e republica todas as linhas dela.
 */
class SyncAdsItensToSqlServer extends Command
{
    use ShowsProgress;

    private const SQLSERVER_BIND_LIMIT  = 2000;
    private const SQLSERVER_BIND_BUFFER = 50;

    protected $signature = 'sicode:sync-log-ads-itens
        {--hours=2 : Janela de horas olhando ads_extractions.updated_at}
        {--all : Sincroniza todas as linhas}
        {--rebase : Limpa o log de destino e o republica integralmente}
        {--prune : Remove do log as linhas que não existem mais na origem; automático com --all/--if-empty}
        {--chunk=1000 : Tamanho do lote lido do MySQL}
        {--if-empty : Faz sync completo se a tabela destino estiver vazia}
        {--dry-run : Só simula, sem gravar no SQL Server}
        {--force : Permite executar fora de produção}';

    protected $description = 'Sincroniza as linhas lidas das ADS (ads_items) para SQL Server (dbo.log_ads_itens).';

    public function handle(): int
    {
        if ((env('APP_QA') || env('APP_ENV') === 'local') && !$this->option('force')) {
            $this->info('<bg=blue;fg=white> INFO </> <fg=white;options=bold> NÃO É AMBIENTE DE PRODUÇÃO, ABORTANDO LOG PARA SQL SERVER </>');
            $this->line('Use --dry-run --force para validar a leitura local sem gravar, ou --force se este ambiente tiver acesso ao SQL Server.');

            return self::SUCCESS;
        }

        $since  = now()->subHours(max(1, (int) $this->option('hours')));
        $chunk  = max(100, (int) $this->option('chunk'));
        $dryRun = (bool) $this->option('dry-run');
        $rebase = (bool) $this->option('rebase');

        $destIsEmpty = false;

        if ($this->option('if-empty')) {
            try {
                $destIsEmpty = !LogAdsItens::query()->exists();
            } catch (\Throwable) {
                $destIsEmpty = true;
            }
        }

        $full = (bool) $this->option('all') || $rebase || $destIsEmpty;

        $this->info('Sync ADS itens -> SQL Server');
        $this->line('Destino: sqlsrv2.dbo.log_ads_itens');
        $this->line('Modo: ' . ($full ? 'FULL' : "INCREMENTAL (leitura atualizada >= {$since->toDateTimeString()})"));

        if ($rebase) {
            if ($dryRun) {
                $this->line('Rebase: SIMULADO (o log de destino será preservado).');
            } else {
                try {
                    $this->warn('Rebase: ' . LogAdsItens::query()->delete() . ' registros removidos do log de destino.');
                } catch (\Throwable $e) {
                    $this->error('Não foi possível limpar o log de destino: ' . $e->getMessage());
                    report($e);

                    return self::FAILURE;
                }
            }
        }

        $query = $this->query()->when(!$full, fn ($q) => $q->where('ex.updated_at', '>=', $since));
        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Nada para sincronizar.');
            $this->pruneDestination($full || (bool) $this->option('prune'), $dryRun);

            return self::SUCCESS;
        }

        $this->line("Linhas para enviar: {$total}");

        $bar = $this->createProgressBar($total);
        $bar->start();

        $written = 0;

        try {
            DB::disableQueryLog();

            $query->chunkById($chunk, function (Collection $rows) use (&$written, $bar, $dryRun) {
                $payload = $rows->map(fn ($row) => $this->mapRow($row))->all();
                $bar->advance(count($payload));

                if ($dryRun) {
                    return;
                }

                $columns = array_keys($payload[0]);
                $batch   = max(1, (int) floor((self::SQLSERVER_BIND_LIMIT - self::SQLSERVER_BIND_BUFFER) / count($columns)));

                foreach (array_chunk($payload, $batch) as $part) {
                    LogAdsItens::query()->upsert($part, ['id_local'], array_values(array_diff($columns, ['id_local'])));
                    $written += count($part);
                }
            }, 'ai.id', 'id');

            $bar->finish();
            $this->newLine(2);
            $this->info('Sync finalizado.');
            $this->line("Preparadas: {$total}" . ($dryRun ? ' (dry-run)' : ''));
            $this->line("Gravadas (upsert): {$written}");

            $this->pruneDestination($full || (bool) $this->option('prune'), $dryRun);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $bar->clear();
            $this->newLine();
            $this->error('Erro no sync: ' . $e->getMessage());
            report($e);

            return self::FAILURE;
        }
    }

    private function query()
    {
        return DB::table('ads_items as ai')
            ->join('ads_extractions as ex', 'ex.id', '=', 'ai.ads_extraction_id')
            ->join('ads_operations as op', 'op.id', '=', 'ai.ads_operation_id')
            ->join('ads_materials as mt', 'mt.id', '=', 'ai.ads_material_id')
            ->leftJoin('notes as n', 'n.id', '=', 'ex.note_id')
            ->leftJoin('files as f', 'f.id', '=', 'ex.file_id')
            ->leftJoin('users as u', 'u.id', '=', 'ex.processed_by')
            ->select([
                'ai.*',
                'ex.work_report_id', 'ex.source', 'ex.channel', 'ex.version', 'ex.is_current', 'ex.sha256', 'ex.orders',
                'ex.total_material as extraction_total', 'ex.items_count', 'ex.against_partner_extraction_id',
                'ex.superseded_at', 'ex.superseded_by', 'ex.created_at as extraction_created_at', 'ex.updated_at as extraction_updated_at',
                'op.code as operation_code', 'op.description as operation_description',
                'mt.code as material_code', 'mt.description as material_description', 'mt.unit as material_unit',
                'n.note as note_number', 'f.file_name', 'u.name as processed_by_name',
            ]);
    }

    private function mapRow(object $row): array
    {
        return [
            'id_local'    => (int) $row->id,
            'inform_id'   => (int) $row->work_report_id,
            'note_number' => $this->cut($row->note_number, 80),
            'origem'      => $row->source === AdsExtraction::SOURCE_FISCAL ? 'Fiscal' : 'Parceira',
            'canal'       => match ($row->channel) {
                AdsExtraction::CHANNEL_AUTO     => 'Fila',
                AdsExtraction::CHANNEL_DELIVERY => 'Entrega do fiscal',
                AdsExtraction::CHANNEL_MANUAL   => 'Medição',
                default                         => $this->cut($row->channel, 20),
            },
            'extraction_id'               => (int) $row->ads_extraction_id,
            'versao'                      => (int) $row->version,
            'is_current'                  => (bool) $row->is_current,
            'arquivo'                     => $this->cut($row->file_name, 255),
            'sha256'                      => $row->sha256,
            'ordens_checklist'            => $this->cut($this->ordersText($row->orders), 500),
            'total_ads'                   => $row->extraction_total,
            'itens_ads'                   => $row->items_count,
            'fiscal_contra_extraction_id' => $row->against_partner_extraction_id,
            'processado_por'              => $this->cut($row->processed_by_name, 255),
            'processado_em'               => $row->extraction_created_at,
            'substituida_em'              => $row->superseded_at,
            'substituida_por'             => $row->superseded_by,
            'linha_planilha'              => (int) $row->row_number,
            'order_number'                => $row->order_number,
            'operacao'                    => $row->operation_code,
            'operacao_descricao'          => $this->cut($row->operation_description, 255),
            'material'                    => $row->material_code,
            'material_descricao'          => $this->cut($row->material_description, 255),
            'unidade'                     => $row->material_unit,
            'planejado'                   => $row->planned,
            'aplicado'                    => $row->applied,
            'adicionado'                  => $row->added,
            'removido'                    => $row->removed,
            'total_material'              => $row->total_material,
            'custo_unitario'              => $row->unit_cost,
            'sem_valor'                   => $row->total_material === null,
            'source_created_at'           => $row->extraction_created_at,
            'source_updated_at'           => $row->extraction_updated_at,
            'synced_at'                   => now(),
        ];
    }

    /** Ordens do Check-list em texto ("2000..., 1800..."), sem JSON. */
    private function ordersText(?string $orders): ?string
    {
        $decoded = json_decode((string) $orders, true);

        if (!is_array($decoded)) {
            return null;
        }

        $numbers = collect($decoded)->map(fn ($o) => is_array($o) ? ($o['number'] ?? $o['order'] ?? null) : $o)->filter()->unique();

        return $numbers->isEmpty() ? null : $numbers->implode(', ');
    }

    private function cut(?string $value, int $max): ?string
    {
        return $value === null ? null : mb_substr($value, 0, $max);
    }

    /** Remove do destino as linhas que não existem mais em ads_items (o upsert sozinho nunca apaga nada). */
    private function pruneDestination(bool $enabled, bool $dryRun): void
    {
        if (!$enabled) {
            return;
        }

        $source = array_flip(DB::table('ads_items')->pluck('id')->map(fn ($id) => (int) $id)->all());

        try {
            $orphans = LogAdsItens::query()->pluck('id_local')->map(fn ($id) => (int) $id)->reject(fn (int $id) => isset($source[$id]))->values()->all();
        } catch (\Throwable $e) {
            if (!$dryRun) {
                throw $e;
            }

            $this->line('Órfãos no destino: não verificado (dry-run sem acesso ao SQL Server).');

            return;
        }

        if ($dryRun) {
            $this->line('Órfãos no destino: ' . count($orphans) . ' (dry-run, nada removido)');

            return;
        }

        $deleted = 0;

        foreach (array_chunk($orphans, 1000) as $chunk) {
            $deleted += LogAdsItens::query()->whereIn('id_local', $chunk)->delete();
        }

        $this->line("Órfãos removidos do destino: {$deleted}");
    }
}
