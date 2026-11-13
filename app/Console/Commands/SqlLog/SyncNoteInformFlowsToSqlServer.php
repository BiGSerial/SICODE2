<?php

namespace App\Console\Commands\SqlLog;

use App\Console\Commands\Concerns\ShowsProgress;
use App\Models\SicodeSql\LogNoteInformFlows;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB, Log};

class SyncNoteInformFlowsToSqlServer extends Command
{
    use ShowsProgress;

    private const SQLSERVER_BIND_LIMIT  = 2000;
    private const SQLSERVER_BIND_BUFFER = 50;

    private array $columnLimits = [];

    protected $signature = 'sicode:sync-log-note-inform-flows
        {--hours=2 : Janela de horas olhando updated_at}
        {--all : Sincroniza todos os registros}
        {--rebase : Limpa o log de destino e o republica integralmente}
        {--prune : Remove do log as linhas que não existem mais (ou estão inativas) na origem; automático com --all/--if-empty}
        {--yesterday-only : Sincroniza somente updated_at do dia anterior completo}
        {--chunk=500 : Tamanho do lote lido do MySQL}
        {--if-empty : Faz sync completo se a tabela destino estiver vazia}
        {--dry-run : Só simula, sem gravar no SQL Server}
        {--force : Permite executar fora de produção}';

    protected $description = 'Sincroniza note_inform_flows para SQL Server (dbo.log_note_inform_flows_sync).';

    public function handle(): int
    {
        if ((env('APP_QA') || env('APP_ENV') === 'local') && !$this->option('force')) {
            $this->info('<bg=blue;fg=white> INFO </> <fg=white;options=bold> NÃO É AMBIENTE DE PRODUÇÃO, ABORTANDO LOG PARA SQL SERVER </>');
            $this->line('Use --dry-run --force para validar a leitura local sem gravar, ou --force se este ambiente tiver acesso ao SQL Server.');

            return self::SUCCESS;
        }

        $hours          = max(1, (int) $this->option('hours'));
        $chunk          = max(50, (int) $this->option('chunk'));
        $since          = now()->subHours($hours);
        $yesterdayOnly  = (bool) $this->option('yesterday-only');
        $yesterdayStart = Carbon::yesterday()->startOfDay();
        $yesterdayEnd   = Carbon::yesterday()->endOfDay();
        $dryRun         = (bool) $this->option('dry-run');
        $rebase         = (bool) $this->option('rebase');

        if ($rebase && $yesterdayOnly) {
            $this->error('A opcao --rebase exige a republicacao completa, sem --yesterday-only.');

            return self::FAILURE;
        }

        $destConn    = (new LogNoteInformFlows())->getConnectionName();
        $destIsEmpty = false;

        if ($this->option('if-empty')) {
            try {
                $destIsEmpty = LogNoteInformFlows::query()->count() === 0;
            } catch (\Throwable) {
                $destIsEmpty = true;
            }
        }

        $full = (bool) $this->option('all') || $rebase || $destIsEmpty;

        $this->info('Sync Note Inform Flows -> SQL Server');
        $this->line("Destino: {$destConn}.dbo.log_note_inform_flows_sync");
        $this->line('Modo: ' . $this->describeMode($full, $yesterdayOnly, $yesterdayStart, $yesterdayEnd, $since));

        if ($rebase) {
            if ($dryRun) {
                $this->line('Rebase: SIMULADO (o log de destino será preservado).');
            } else {
                try {
                    $deleted = LogNoteInformFlows::query()->delete();
                    $this->warn("Rebase: {$deleted} registros removidos do log de destino.");
                } catch (\Throwable $e) {
                    $this->error('Não foi possível limpar o log de destino: ' . $e->getMessage());
                    report($e);

                    return self::FAILURE;
                }
            }
        }

        $this->newLine();

        $this->loadColumnLimits();

        $query = DB::table('note_inform_flows as nif')
            ->leftJoin('companies as c', 'c.id', '=', 'nif.company_id')
            ->leftJoin('users as fu', 'fu.id', '=', 'nif.fiscal_user_id')
            ->leftJoin('companies as fuc', 'fuc.id', '=', 'fu.company_id')
            ->leftJoin('productions as mp', 'mp.id', '=', 'nif.measurement_production_id')
            ->leftJoin('users as pu', 'pu.id', '=', 'mp.user_id')
            ->leftJoin('companies as puc', 'puc.id', '=', 'pu.company_id')
            ->when(!$full && $yesterdayOnly, fn ($q) => $q->whereBetween('nif.updated_at', [$yesterdayStart, $yesterdayEnd]))
            ->when(!$full && !$yesterdayOnly, fn ($q) => $q->where('nif.updated_at', '>=', $since))
            ->orderBy('nif.id')
            ->select([
                'nif.*',
                'c.name as company_informe_name',
                'fuc.name as fiscal_user_company_name',
                'pu.name as payment_user_name',
                'puc.name as payment_user_company_name',
            ]);

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Nada para sincronizar.');
            $this->pruneDestination($full || (bool) $this->option('prune'), $dryRun);

            return self::SUCCESS;
        }

        $this->line("Registros para enviar: {$total}");

        $bar = $this->createProgressBar($total);
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% %elapsed:6s% %message%');
        $bar->setMessage('Preparando...');
        $bar->start();

        $sent    = 0;
        $written = 0;
        $removed = 0;

        try {
            DB::disableQueryLog();

            $query->chunkById($chunk, function (Collection $rows) use (&$sent, &$written, &$removed, $bar, $dryRun) {
                $payload       = [];
                $columnsPerRow = 0;

                $inactiveIds = [];

                foreach ($rows as $row) {
                    // Informe excluído/cancelado fica inativo na origem: não pertence ao log, que só
                    // publica fluxos ativos (e remove o que já tinha sido publicado).
                    if (!$row->active) {
                        $inactiveIds[] = (int) $row->id;
                        $sent++;
                        $bar->setMessage("id_local={$row->id} (inativo)");
                        $bar->advance();

                        continue;
                    }

                    $mapped        = $this->mapRow($row);
                    $columnsPerRow = $columnsPerRow ?: count($mapped);
                    $payload[]     = $mapped;
                    $sent++;

                    $bar->setMessage("id_local={$row->id}");
                    $bar->advance();
                }

                if ($dryRun) {
                    return;
                }

                $removed += $this->deleteFromDestination($inactiveIds);

                if (empty($payload)) {
                    return;
                }

                foreach (array_chunk($payload, $this->safeBatchSizeForSqlServer($columnsPerRow)) as $batch) {
                    LogNoteInformFlows::query()->upsert(
                        $batch,
                        ['id_local'],
                        $this->upsertColumns()
                    );

                    $written += count($batch);
                }
            }, 'nif.id', 'id');

            $bar->finish();
            $this->newLine(2);
            $this->info('Sync finalizado.');
            $this->line("Preparados: {$sent}" . ($dryRun ? ' (dry-run)' : ''));
            $this->line("Gravados (upsert): {$written}");
            $this->line("Removidos (inativos na origem): {$removed}");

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

    /**
     * Remove do destino as linhas que não existem mais entre os fluxos ativos da origem
     * (informe excluído, cancelado ou fluxo substituído) — o upsert sozinho nunca apaga nada.
     */
    private function pruneDestination(bool $enabled, bool $dryRun): void
    {
        if (!$enabled) {
            return;
        }

        $sourceIds = array_flip(DB::table('note_inform_flows')->where('active', true)->pluck('id')->map(fn ($id) => (int) $id)->all());
        $orphans   = LogNoteInformFlows::query()
            ->pluck('id_local')
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => isset($sourceIds[$id]))
            ->values()
            ->all();

        if ($dryRun) {
            $this->line('Órfãos no destino: ' . count($orphans) . ' (dry-run, nada removido)');

            return;
        }

        $this->line('Órfãos removidos do destino: ' . $this->deleteFromDestination($orphans));
    }

    /** @param array<int, int> $ids */
    private function deleteFromDestination(array $ids): int
    {
        $deleted = 0;

        foreach (array_chunk($ids, 1000) as $chunk) {
            $deleted += LogNoteInformFlows::query()->whereIn('id_local', $chunk)->delete();
        }

        return $deleted;
    }

    private function mapRow(object $row): array
    {
        return $this->truncateRow([
            'id_local'                          => (int) $row->id,
            'flow_key'                          => $row->flow_key,
            'flow_type'                         => $row->flow_type,
            'inform_type'                       => $row->inform_type,
            'note_number'                       => $row->note_number,
            'ovi'                               => $row->ovi,
            'note_type'                         => $this->noteTypeLabel($row->note_type),
            'final_scope'                       => $this->finalScopeLabel($row->final_scope),
            'order_number'                      => $row->order_number,
            'final_scope_orders'                => $this->scopeOrdersText($row->final_scope_orders),
            'company_informe_name'              => $row->company_informe_name,
            'current_stage'                     => $row->current_stage,
            'blocking_reason'                   => $row->blocking_reason,
            'regulatory_deadline_applies'       => (bool) $row->regulatory_deadline_applies,
            'informed_at'                       => $row->informed_at,
            'final_cycle_started_at'            => $row->final_cycle_started_at,
            'final_cycle_ended_at'              => $row->final_cycle_ended_at,
            'is_validated_by_publication'       => (bool) $row->is_validated_by_publication,
            'publication_validated_at'          => $row->publication_validated_at,
            'has_ads'                           => (bool) $row->has_ads,
            'ads_type'                          => $row->ads_type,
            'ads_is_tacit'                      => (bool) $row->ads_is_tacit,
            'ads_sent_at'                       => $row->ads_sent_at,
            'ads_amount'                        => $row->ads_amount,
            'op20_order_number'                 => $row->op20_order_number,
            'op20_finished_at'                  => $row->op20_finished_at,
            'fiscalization_type'                => $row->fiscalization_type,
            'fiscalization_entered_at'          => $row->fiscalization_entered_at,
            'fiscal_assigned_at'                => $row->fiscal_assigned_at,
            'fiscal_user_name'                  => $row->fiscal_user_name,
            'fiscal_user_company_name'          => $row->fiscal_user_company_name,
            'fiscalization_completed_at'        => $row->fiscalization_completed_at,
            'fiscalization_closed_in_sicode'    => (bool) $row->fiscalization_closed_in_sicode,
            'fiscalization_closed_in_sicode_at' => $row->fiscalization_closed_in_sicode_at,
            'fiscalization_closed_in_sap'       => (bool) $row->fiscalization_closed_in_sap,
            'fiscalization_closed_in_sap_at'    => $row->fiscalization_closed_in_sap_at,
            'baixa_fiscal_status'               => $row->baixa_fiscal_status,
            'measurement_type'                  => $row->measurement_type,
            'measurement_entered_at'            => $row->measurement_entered_at,
            'measurement_assigned_at'           => $row->measurement_assigned_at,
            'payment_user_name'                 => $row->payment_user_name,
            'payment_user_company_name'         => $row->payment_user_company_name,
            'measurement_completed_at'          => $row->measurement_completed_at,
            'measurement_exited_at'             => $row->measurement_exited_at,
            'measurement_closed_in_sap'         => (bool) $row->measurement_closed_in_sap,
            'measurement_closed_in_sap_at'      => $row->measurement_closed_in_sap_at,
            'baixa_measurement_status'          => $row->baixa_measurement_status,
            'has_d5'                            => (bool) $row->has_d5,
            'five_note_number'                  => $row->five_note_number,
            'five_note_created_at'              => $row->five_note_created_at,
            'd5_fiscal_user_name'               => $row->d5_fiscal_user_name,
            'd5_fiscalization_entered_at'       => $row->d5_fiscalization_entered_at,
            'd5_fiscalization_completed_at'     => $row->d5_fiscalization_completed_at,
            'd5_payment_user_name'              => $row->d5_payment_user_name,
            'd5_measurement_entered_at'         => $row->d5_measurement_entered_at,
            'd5_measurement_completed_at'       => $row->d5_measurement_completed_at,
            'd5_measurement_exited_at'          => $row->d5_measurement_exited_at,
            'active'                            => (bool) $row->active,
            'source_created_at'                 => $row->source_created_at,
            'source_updated_at'                 => $row->source_updated_at,
            'calculated_at'                     => $row->calculated_at,
            'synced_at'                         => now(),
            'resolver_payload'                  => $row->resolver_payload,
        ]);
    }

    private function noteTypeLabel(mixed $noteType): ?string
    {
        return match ((int) $noteType) {
            1       => 'Nota',
            2       => 'OV',
            default => null,
        };
    }

    private function finalScopeLabel(?string $scope): ?string
    {
        return match ($scope) {
            'network'    => 'Rede',
            'connection' => 'Ligação',
            'general'    => 'Geral',
            default      => null,
        };
    }

    /** Ordens do escopo em texto ("170..., 190...") para a planilha, sem JSON. */
    private function scopeOrdersText(?string $orders): ?string
    {
        $decoded = json_decode((string) $orders, true);

        if (!is_array($decoded)) {
            return null;
        }

        $numbers = collect($decoded)->pluck('number')->filter()->unique()->values();

        return $numbers->isEmpty() ? null : $numbers->implode(', ');
    }

    private function describeMode(bool $full, bool $yesterdayOnly, Carbon $yesterdayStart, Carbon $yesterdayEnd, Carbon $since): string
    {
        if ($full) {
            return 'FULL';
        }

        if ($yesterdayOnly) {
            return "ONTEM (updated_at entre {$yesterdayStart->toDateTimeString()} e {$yesterdayEnd->toDateTimeString()})";
        }

        return "INCREMENTAL (updated_at >= {$since->toDateTimeString()})";
    }

    private function upsertColumns(): array
    {
        return [
            'flow_key',
            'flow_type',
            'inform_type',
            'note_number',
            'ovi',
            'note_type',
            'final_scope',
            'order_number',
            'final_scope_orders',
            'company_informe_name',
            'current_stage',
            'blocking_reason',
            'regulatory_deadline_applies',
            'informed_at',
            'final_cycle_started_at',
            'final_cycle_ended_at',
            'is_validated_by_publication',
            'publication_validated_at',
            'has_ads',
            'ads_type',
            'ads_is_tacit',
            'ads_sent_at',
            'ads_amount',
            'op20_order_number',
            'op20_finished_at',
            'fiscalization_type',
            'fiscalization_entered_at',
            'fiscal_assigned_at',
            'fiscal_user_name',
            'fiscal_user_company_name',
            'fiscalization_completed_at',
            'fiscalization_closed_in_sicode',
            'fiscalization_closed_in_sicode_at',
            'fiscalization_closed_in_sap',
            'fiscalization_closed_in_sap_at',
            'baixa_fiscal_status',
            'measurement_type',
            'measurement_entered_at',
            'measurement_assigned_at',
            'payment_user_name',
            'payment_user_company_name',
            'measurement_completed_at',
            'measurement_exited_at',
            'measurement_closed_in_sap',
            'measurement_closed_in_sap_at',
            'baixa_measurement_status',
            'has_d5',
            'five_note_number',
            'five_note_created_at',
            'd5_fiscal_user_name',
            'd5_fiscalization_entered_at',
            'd5_fiscalization_completed_at',
            'd5_payment_user_name',
            'd5_measurement_entered_at',
            'd5_measurement_completed_at',
            'd5_measurement_exited_at',
            'active',
            'source_created_at',
            'source_updated_at',
            'calculated_at',
            'synced_at',
            'resolver_payload',
        ];
    }

    private function safeBatchSizeForSqlServer(int $columnsPerRow): int
    {
        if ($columnsPerRow <= 0) {
            return 1;
        }

        $maxByBinds = (int) floor((self::SQLSERVER_BIND_LIMIT - self::SQLSERVER_BIND_BUFFER) / $columnsPerRow);

        return max(1, $maxByBinds);
    }

    private function loadColumnLimits(): void
    {
        try {
            $rows = DB::connection('sqlsrv2')
                ->table('INFORMATION_SCHEMA.COLUMNS')
                ->select([
                    'COLUMN_NAME as column',
                    'CHARACTER_MAXIMUM_LENGTH as max_length',
                ])
                ->where('TABLE_SCHEMA', 'dbo')
                ->where('TABLE_NAME', 'log_note_inform_flows_sync')
                ->get();

            foreach ($rows as $row) {
                $limit = (int) ($row->max_length ?? 0);

                if ($limit > 0) {
                    $this->columnLimits[(string) $row->column] = $limit;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Nao foi possivel carregar metadados de tamanho de log_note_inform_flows_sync.', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function truncateRow(array $row): array
    {
        if (!$this->columnLimits) {
            return $row;
        }

        foreach ($row as $key => $value) {
            if (!isset($this->columnLimits[$key]) || !is_string($value)) {
                continue;
            }

            $limit = $this->columnLimits[$key];

            if ($limit > 0 && mb_strlen($value) > $limit) {
                $row[$key] = mb_substr($value, 0, $limit);
            }
        }

        return $row;
    }
}
