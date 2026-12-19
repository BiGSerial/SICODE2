<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    private const SQLSERVER_SCHEDULE_LOGS = [
        'confirm-prod',
        'wpas-log',
        'collect-sqlsrv1-health',
        'sync-log-protest-jobs',
        'transfer-log',
        'notestop-log',
        'log-viability',
        'log-inform',
        'log-rejected-viab',
        'users-log',
        'log-inform-return',
        'reclaims',
        'informs-ads-log',
        'log-external-entities',
        'log-informs-smc',
        'sync-log-partials-informs',
        'sync-note-inform-flows-to-sqlserver',
        'sync-note-inform-flows-to-sqlserver-full',
        'sync-five-notes-report',
        'sync-log-ads-itens',
        'sync-log-ads-itens-full',
        'log-production',
        'log-production-yesterday',
        'log-hiring-and-hired-status',
        'log-hiring-and-hired-status-night',
        'sync-ads-requests',
        'ads-sync-tacit-costs',
    ];

    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        /*
        |--------------------------------------------------------------------------
        | Limpeza
        |--------------------------------------------------------------------------
        */

        // Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md): o down na hora marcada. Só roda com o sistema no ar (a volta é manual).
        $this->scheduleCommand($schedule, 'sicode:maintenance-tick', 'maintenance-tick')
            ->everyMinute();

        $this->scheduleCommand($schedule, 'exports:clear-old', 'exports-clear-old')
            ->dailyAt('00:00');

        $this->scheduleCommand($schedule, 'partner-users:disable-inactive', 'partner-users-disable-inactive')
            ->dailyAt('00:30');

        // Validade do certificado do Azure Blob (avisa 60/30/15/7 dias antes, uma vez por marco). Sem certificado, não faz nada.
        $this->scheduleCommand($schedule, 'sicode:azure-certificate-check', 'azure-certificate-check')
            ->dailyAt('07:30');

        // Arquivos salvos no servidor enquanto o Azure estava fora. Sem nada esperando, não faz nada.
        $this->scheduleCommand($schedule, 'sicode:storage-sync', 'storage-sync')
            ->everyFiveMinutes();

        // Busca de telas (Ctrl+K): o registro do que foi procurado vale 6 meses.
        $this->scheduleCommand($schedule, 'model:prune --model="App\Models\ScreenSearch"', 'screen-searches-prune')
            ->dailyAt('00:40');

        /*
        |--------------------------------------------------------------------------
        | Checagens principais
        |--------------------------------------------------------------------------
        */

        $this->scheduleCommand($schedule, 'sicode:chk_integridade', 'chk-integridade')
            ->cron('5 9-21 * * *');

        // A confirmação das Productions concluídas (SAP ou 24 h) tem agenda própria: dentro do chk_integridade ela só rodava quando a
        // integridade da Base OV estava sem erro, e com erro as concluídas ficavam "Finalizadas" no Controle por semanas.
        $this->scheduleCommand($schedule, 'sicode:confirm_prod', 'confirm-prod')
            ->cron('35 8-21 * * *');

        $this->scheduleCommand($schedule, 'sicode:wpas_log', 'wpas-log')
            ->cron('30 8-21 * * *');

        $this->scheduleCommand($schedule, 'sicode:collect-sqlsrv1-health', 'collect-sqlsrv1-health')
            ->cron('5 */2 * * *');

        /*
        |--------------------------------------------------------------------------
        | Atualizações de base e operações
        |--------------------------------------------------------------------------
        |
        | Mantém a lógica antiga do cron com &&:
        | só executa o próximo comando se o anterior terminar com sucesso.
        |
        */

        $this->scheduleSequentialCommands($schedule, [
            'sicode:upd_baseOrder',
            'sicode:upd_baseOperation',
            'sicode:operation-resp-upd',
        ], 'sync-base-orders-operations')
            ->cron('30 5,8,10,12,14,16,20 * * *');

        // Encerramento: detecta ENTE/ENCE/cancelamento logo após cada sync de Ordens/Operações do SAP.
        $this->scheduleCommand($schedule, 'closure:sync-closed', 'closure-sync-closed')
            ->cron('50 5,8,10,12,14,16,20 * * *');

        // Encerramento: data de entrada no status usuário (orders.statusUser), logo após o sync de Ordens. Só informativo.
        $this->scheduleCommand($schedule, 'closure:sync-status-user', 'closure-sync-status-user')
            ->cron('55 5,8,10,12,14,16,20 * * *');

        // Encerramento: varredura de segurança dos RI (o Reclaim também é concluído por UPDATE em massa/comandos, sem observer).
        $this->scheduleCommand($schedule, 'closure:sync-internal-returns', 'closure-sync-internal-returns')
            ->everyFifteenMinutes();

        // Retorno Interno: estouro de prazo, aceite tácito e executor excluído; lembrete diário nos dias úteis de manhã.
        $this->scheduleCommand($schedule, 'internal-returns:tick', 'internal-returns-tick')
            ->everyFifteenMinutes();

        $this->scheduleCommand($schedule, 'internal-returns:tick --remind', 'internal-returns-remind')
            ->weekdays()->at('08:00');

        $this->scheduleCommand($schedule, 'closure:promote-waiting', 'closure-promote-waiting')
            ->dailyAt('06:00');

        $this->scheduleCommand($schedule, 'sicode:upd_baseov --full', 'upd-baseov-full')
            ->dailyAt('05:05');

        $this->scheduleCommand($schedule, 'sicode:upd_baseov --full --prazos', 'upd-baseov-full-prazos')
            ->dailyAt('12:05');

        // Atualização incremental da Base OV no começo do expediente (janela padrão de 7 dias no status).
        $this->scheduleCommand($schedule, 'sicode:upd_baseov', 'upd-baseov-morning')
            ->cron('5 7,8 * * *');

        $this->scheduleCommand($schedule, 'sicode:sync-peps', 'sync-peps')
            ->cron('0 6,12 * * *');

        $this->scheduleCommand($schedule, 'sicode:pep-alerts-reconcile', 'pep-alerts-reconcile')
            ->cron('30 6,12 * * *');

        $this->scheduleCommand($schedule, 'sicode:upd_baseEP', 'upd-base-ep')
            ->cron('20 9-21 * * *');

        /*
        |--------------------------------------------------------------------------
        | Reclamações
        |--------------------------------------------------------------------------
        */

        $this->scheduleSequentialCommands($schedule, [
            'sicode:upd_protest',
            'sicode:upd_protestList',
        ], 'sync-protests')
            ->hourlyAt(10);

        $this->scheduleSequentialCommands($schedule, [
            'sicode:prune-protest-med --force',
            'sicode:check_protest_jobs_sla',
        ], 'prune-protest-and-check-sla')
            ->hourlyAt(15);

        $this->scheduleCommand($schedule, 'sicode:check_protest_jobs_sla', 'check-protest-jobs-sla')
            ->hourlyAt(1);

        $this->scheduleCommand($schedule, 'sicode:sync-log-protest-jobs', 'sync-log-protest-jobs')
            ->hourlyAt(20);

        /*
        |--------------------------------------------------------------------------
        | Atualizações de custos
        |--------------------------------------------------------------------------
        */

        $this->scheduleSequentialCommands($schedule, [
            'sicode:upd_costs_mot',
            'sicode:viab-values',
        ], 'sync-costs-and-viability-values')
            ->cron('10 10,13 * * *');

        /*
        |--------------------------------------------------------------------------
        | Logs horários
        |--------------------------------------------------------------------------
        */

        $this->scheduleCommand($schedule, 'sicode:transfer_log', 'transfer-log')
            ->hourlyAt(2);

        $this->scheduleCommand($schedule, 'sicode:notestop_log', 'notestop-log')
            ->hourlyAt(3);

        $this->scheduleCommand($schedule, 'sicode:log_viability', 'log-viability')
            ->hourlyAt(4);

        $this->scheduleCommand($schedule, 'sicode:log_inform', 'log-inform')
            ->hourlyAt(5);

        $this->scheduleCommand($schedule, 'sicode:log_rejected_viab', 'log-rejected-viab')
            ->hourlyAt(6);

        $this->scheduleCommand($schedule, 'sicode:users-log', 'users-log')
            ->hourlyAt(7);

        $this->scheduleCommand($schedule, 'sicode:log_InformReturn', 'log-inform-return')
            ->hourlyAt(8);

        $this->scheduleCommand($schedule, 'sicode:reclaims', 'reclaims')
            ->hourlyAt(9);

        $this->scheduleCommand($schedule, 'sicode:informs-ads-log', 'informs-ads-log')
            ->hourlyAt(11);

        $this->scheduleCommand($schedule, 'sicode:log_externalEntities', 'log-external-entities')
            ->cron('15 */3 * * *');

        $this->scheduleCommand($schedule, 'sicode:external-organ-releases:close', 'external-organ-releases-close')
            ->hourlyAt(21);

        $this->scheduleCommand($schedule, 'sicode:log_informs_smc', 'log-informs-smc')
            ->hourlyAt(16);

        $this->scheduleCommand($schedule, 'sicode:sync-log-partials-informs --hours=2 --if-empty', 'sync-log-partials-informs')
            ->hourlyAt(17);

        $this->scheduleSequentialCommands($schedule, [
            'sicode:sync-note-inform-flows --hours=2 --if-empty',
            'sicode:sync-log-note-inform-flows --hours=2 --if-empty',
        ], 'sync-note-inform-flows-to-sqlserver')
            ->hourlyAt(18);

        $this->scheduleSequentialCommands($schedule, [
            'sicode:sync-note-inform-flows --all',
            'sicode:sync-log-note-inform-flows --all',
        ], 'sync-note-inform-flows-to-sqlserver-full')
            ->cron('0 8,12,16 * * *');

        $this->scheduleCommand($schedule, 'sicode:sync-log-five-notes-report --hours=2 --if-empty', 'sync-five-notes-report')
            ->hourlyAt(19);

        // Linhas lidas das ADS (parceira e fiscal): incremental de hora em hora; completo de madrugada, que também tira do log o que saiu.
        $this->scheduleCommand($schedule, 'sicode:sync-log-ads-itens --hours=2 --if-empty', 'sync-log-ads-itens')
            ->hourlyAt(22);

        $this->scheduleCommand($schedule, 'sicode:sync-log-ads-itens --all', 'sync-log-ads-itens-full')
            ->dailyAt('01:22');

        /*
        |--------------------------------------------------------------------------
        | Produção
        |--------------------------------------------------------------------------
        */

        $this->scheduleCommand($schedule, 'sicode:log_production', 'log-production')
            ->cron('*/10 8-21 * * *');

        $this->scheduleCommand($schedule, 'sicode:log_production --yesterday-only', 'log-production-yesterday')
            ->dailyAt('00:30');

        /*
        |--------------------------------------------------------------------------
        | Contratação / Status de contratação
        |--------------------------------------------------------------------------
        */

        $this->scheduleSequentialCommands($schedule, [
            'sicode:log_hiring_status',
            'sicode:log_hired_status',
        ], 'log-hiring-and-hired-status')
            ->cron('12 5-23 * * *');

        $this->scheduleSequentialCommands($schedule, [
            'sicode:log_hiring_status',
            'sicode:log_hired_status --full',
        ], 'log-hiring-and-hired-status-night')
            ->dailyAt('01:12');

        /*
        |--------------------------------------------------------------------------
        | Confirmação tácita
        |--------------------------------------------------------------------------
        */

        $this->scheduleCommand($schedule, 'sicode:check_tacit', 'check-tacit')
            ->hourlyAt(33);

        $this->scheduleCommand($schedule, 'sicode:tacitInApproval', 'tacit-in-approval')
            ->hourly();

        $this->scheduleCommand($schedule, 'sicode:tacitToApproval', 'tacit-to-approval')
            ->dailyAt('00:01');

        $this->scheduleCommand($schedule, 'ads:generate-tacit', 'ads-generate-tacit')
            ->dailyAt('00:05');

        // Custo orçado (base de custos do SAP) das ordens das ADS tácitas ainda sem custo: base da multa na Situação de ADS.
        $this->scheduleCommand($schedule, 'ads:sync-tacit-costs', 'ads-sync-tacit-costs')
            ->dailyAt('01:00');

        $this->scheduleCommand($schedule, 'sicode:refresh-work-report-statuses', 'refresh-work-report-statuses')
            ->dailyAt('02:00');

        /*
        |--------------------------------------------------------------------------
        | Correções
        |--------------------------------------------------------------------------
        */

        $this->scheduleCommand($schedule, 'sicode:fix-operation-order', 'fix-operation-order')
            ->cron('0 10,17 * * *');

        /*
        |--------------------------------------------------------------------------
        | Sincronismo ADS
        |--------------------------------------------------------------------------
        */

        $this->scheduleCommand($schedule, 'sicode:sync_ads_requests', 'sync-ads-requests')
            ->everyThirtyMinutes();

        /*
        |--------------------------------------------------------------------------
        | Comandos comentados no cron antigo
        |--------------------------------------------------------------------------
        */

        // $this->scheduleCommand($schedule, 'sicode:fix-prazos', 'fix-prazos')
        //     ->dailyAt('07:00');

        // $this->scheduleCommand($schedule, 'sicode:fix-prazos --full', 'fix-prazos-full')
        //     ->dailyAt('12:05');

        /*
        |--------------------------------------------------------------------------
        | Jurídico - Subdemandas
        |--------------------------------------------------------------------------
        */
        $this->scheduleCommand($schedule, 'legal:subdemands:refresh-sla --limit=500', 'legal-subdemands-refresh-sla')
            ->everyFifteenMinutes();

        $this->scheduleCommand($schedule, 'legal:import-all', 'legal-import-all')
            ->cron('0 8,10,12,14,16,18 * * *');
    }

    /**
     * Agenda um comando artisan simples.
     */
    protected function scheduleCommand(Schedule $schedule, string $command, string $logName)
    {
        return $schedule->command($command)
            ->name($this->scheduleDisplayName($logName))
            ->skip(fn () => $this->shouldSkipSqlServerSchedule($command, $logName))
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path("logs/scheduler/{$logName}.log"));
    }

    /**
     * Agenda vários comandos artisan em sequência usando a mesma lógica do && no cron.
     *
     * Se um comando falhar, os próximos não executam.
     */
    protected function scheduleSequentialCommands(Schedule $schedule, array $commands, string $logName)
    {
        $php     = PHP_BINARY;
        $artisan = base_path('artisan');

        $chain = collect($commands)
            ->map(fn (string $command) => "{$php} {$artisan} {$command}")
            ->implode(' && ');

        return $schedule->exec($chain)
            ->name($this->scheduleDisplayName($logName))
            ->skip(fn () => $this->shouldSkipSqlServerSchedule(implode(' && ', $commands), $logName))
            ->withoutOverlapping(180)
            ->appendOutputTo(storage_path("logs/scheduler/{$logName}.log"));
    }

    protected function shouldSkipSqlServerSchedule(string $command, string $logName): bool
    {
        if (str_contains($command, '--force')) {
            return false;
        }

        if (!$this->isQaOrLocalEnvironment()) {
            return false;
        }

        return in_array($logName, self::SQLSERVER_SCHEDULE_LOGS, true);
    }

    protected function isQaOrLocalEnvironment(): bool
    {
        return filter_var(env('APP_QA'), FILTER_VALIDATE_BOOLEAN)
            || env('APP_ENV') === 'local'
            || app()->environment('local');
    }

    /**
     * Nome amigável usado no schedule:list e no monitor web.
     */
    protected function scheduleDisplayName(string $logName): string
    {
        return [
            'exports-clear-old'                        => 'Limpar Exports',
            'azure-certificate-check'                  => 'Validade do certificado do Azure',
            'maintenance-tick'                         => 'Manutenção programada',
            'chk-integridade'                          => 'Base OV',
            'confirm-prod'                             => 'Confirmar Productions concluídas',
            'wpas-log'                                 => 'Log de WPAs',
            'collect-sqlsrv1-health'                   => 'Data Lake SQL Server',
            'sync-base-orders-operations'              => 'Base Ordens e Operações',
            'upd-baseov-full'                          => 'Base OV Full (05:05)',
            'upd-baseov-full-prazos'                   => 'Base OV Full Prazos (12:05)',
            'upd-baseov-morning'                       => 'Base OV (07:05 e 08:05)',
            'closure-sync-closed'                      => 'Encerramento: detectar encerradas SAP',
            'closure-promote-waiting'                  => 'Encerramento: promover aguardando',
            'closure-sync-status-user'                 => 'Encerramento: data do status usuário',
            'closure-sync-internal-returns'            => 'Encerramento: sincronizar RI',
            'sync-peps'                                => 'Sincronizar PEPs',
            'pep-alerts-reconcile'                     => 'Lista de observação de PEP',
            'upd-base-ep'                              => 'Base EP',
            'sync-protests'                            => 'Sincronizar reclamações',
            'prune-protest-and-check-sla'              => 'Limpar MED e SLA',
            'check-protest-jobs-sla'                   => 'Checar SLA reclamações',
            'sync-log-protest-jobs'                    => 'Log reclamações SQL',
            'sync-costs-and-viability-values'          => 'Custos e valores viab.',
            'transfer-log'                             => 'Log transferências',
            'notestop-log'                             => 'Log notas paradas',
            'log-viability'                            => 'Log viabilidades',
            'log-inform'                               => 'Log Informes Final',
            'log-rejected-viab'                        => 'Log viab. rejeitadas',
            'users-log'                                => 'Log usuários',
            'log-inform-return'                        => 'Log Info. Rejeitados.',
            'reclaims'                                 => 'Log Retorno Interno',
            'informs-ads-log'                          => 'Log ADS Informes',
            'log-external-entities'                    => 'Log entidades externas',
            'external-organ-releases-close'            => 'Fechar Obras Liberadas OE',
            'log-informs-smc'                          => 'Log informes SMC',
            'sync-log-partials-informs'                => 'Log Informe parciais',
            'sync-note-inform-flows-to-sqlserver'      => 'Atualizar fluxo informes SQL',
            'sync-note-inform-flows-to-sqlserver-full' => 'Atualizar fluxo informes SQL (base completa)',
            'sync-five-notes-report'                   => 'Atualizar relatório D5 SQL',
            'sync-log-ads-itens'                       => 'Log itens das ADS SQL',
            'sync-log-ads-itens-full'                  => 'Log itens das ADS SQL (base completa)',
            'log-production'                           => 'Log produção',
            'log-production-yesterday'                 => 'Log produção (ontem)',
            'log-hiring-and-hired-status'              => 'Log contratação',
            'log-hiring-and-hired-status-night'        => 'Log contratação full',
            'check-tacit'                              => 'Checar tácita',
            'tacit-in-approval'                        => 'Tácita em aprovação',
            'tacit-to-approval'                        => 'Tácita para aprovação',
            'ads-generate-tacit'                       => 'Gerar ADS tácita',
            'ads-sync-tacit-costs'                     => 'Custo das ADS tácitas',
            'fix-operation-order'                      => 'Corrigir operação pedido',
            'sync-ads-requests'                        => 'Sincronizar ADS',
        ][$logName] ?? str($logName)->replace('-', ' ')->headline()->toString();
    }

    /**
     * Timezone usado pelo scheduler.
     */
    protected function scheduleTimezone(): ?string
    {
        return 'America/Sao_Paulo';
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
