<?php

namespace App\Console\Commands\Tools;

use App\Models\{Production, Reclaim};
use App\Support\SicodeRules;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Storage};
use Throwable;

/**
 * Remove os Retornos Internos que a etapa de Validação de Projetos abriu sozinha (sicode:tacitToApproval / sicode:tacitInApproval:
 * categoria "ANEXAR PDF", ligados a uma aprovação da validação e com o comentário automático do System Admin) numa região onde a
 * etapa não existe (SicodeRules::projectValidationEnabled = false, hoje SP). Junto sai a production de Desenho que o RI criou, se
 * ainda não foi iniciada.
 *
 * Só toca o que ninguém trabalhou: RI em aberto, sem arquivo anexado, sem vínculo com viabilidade/espera/órgão externo e com a
 * production (se houver) criada junto com o RI (até 1 minuto, marcada d5), ainda atribuída e não iniciada (status 2). O resto é listado
 * para revisão manual. A aprovação tácita (viability_approvals) fica: com a etapa desligada ela é ignorada.
 *
 * Simula por padrão; --apply grava. Os dois casos geram um CSV em storage/app/retrofills.
 */
class RetrofillProjectValidationReclaims extends Command
{
    protected $signature = 'sicode:retrofill-project-validation-ri
        {--apply : Remove de fato (sem a opção, só simula)}
        {--force : Roda mesmo com a etapa de Validação de Projetos ligada na região}';

    protected $description = 'Remove os RIs "ANEXAR PDF" abertos automaticamente pela Validação de Projetos onde a etapa está desligada.';

    /** Situação da production (Notestatus): 2 = atribuída, ainda não iniciada. */
    private const PRODUCTION_ASSIGNED = 2;

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        if (SicodeRules::projectValidationEnabled() && !$this->option('force')) {
            $this->error('A etapa de Validação de Projetos está ligada nesta região (' . SicodeRules::ruleset() . '). Use --force para rodar mesmo assim.');

            return self::FAILURE;
        }

        $reclaims = Reclaim::query()
            ->where('category', 'ANEXAR PDF')
            ->where('completed', false)
            ->whereHas('Approvals')
            ->whereHas('Comments', fn ($q) => $q->where('message', 'like', '%System Admin%'))
            ->with(['Note:id,note', 'Production', 'Comments', 'Files:id', 'Viabilities:id', 'Waiting', 'Externals:id', 'Approvals:id'])
            ->orderBy('id')
            ->get();

        $removed = [];
        $skipped = [];

        foreach ($reclaims as $reclaim) {
            $reason = $this->skipReason($reclaim);
            $line   = [
                'ri'         => $reclaim->id,
                'nota'       => $reclaim->Note?->note,
                'aberto_em'  => (string) $reclaim->created_at,
                'production' => $reclaim->production_id,
            ];

            if ($reason !== null) {
                $skipped[] = $line + ['motivo' => $reason];

                continue;
            }

            if ($apply) {
                try {
                    DB::transaction(fn () => $this->remove($reclaim));
                } catch (Throwable $e) {
                    report($e);
                    $skipped[] = $line + ['motivo' => 'Erro ao remover: ' . $e->getMessage()];

                    continue;
                }
            }

            $removed[] = $line + ['motivo' => $apply ? 'Removido' : 'Seria removido'];
        }

        $this->line('Região: ' . SicodeRules::ruleset() . ' · modo: ' . ($apply ? 'GRAVAÇÃO' : 'SIMULAÇÃO (use --apply para remover)'));
        $this->line('RIs automáticos encontrados: ' . $reclaims->count());
        $this->info(($apply ? 'Removidos: ' : 'A remover: ') . count($removed) . ' (productions de Desenho junto: ' . collect($removed)->whereNotNull('production')->count() . ')');
        $this->warn('Mantidos para revisão manual: ' . count($skipped));

        if ($skipped) {
            $this->table(['RI', 'Nota', 'Aberto em', 'Production', 'Motivo'], array_map('array_values', $skipped));
        }

        $this->line('Relatório: ' . $this->report(array_merge($removed, $skipped), $apply));

        return self::SUCCESS;
    }

    /** Por que o RI não pode ser removido sem olhar (null = pode). */
    private function skipReason(Reclaim $reclaim): ?string
    {
        if ($reclaim->Files->isNotEmpty()) {
            return 'Tem arquivo anexado';
        }

        if ($reclaim->Viabilities->isNotEmpty() || $reclaim->Waiting || $reclaim->Externals->isNotEmpty()) {
            return 'Também ligado a viabilidade, espera ou órgão externo';
        }

        // Um comentário que não é do sistema = alguém interagiu com o RI.
        if ($reclaim->Comments->contains(fn ($c) => !str_contains((string) $c->message, 'System Admin'))) {
            return 'Tem comentário de usuário';
        }

        $production = $reclaim->Production;

        if ($reclaim->production_id && !$production) {
            return null;
        }

        if ($production && ((bool) $production->completed || (int) $production->status !== self::PRODUCTION_ASSIGNED)) {
            return 'Production de Desenho já iniciada ou concluída';
        }

        // A production do RI automático nasce no mesmo instante do RI, marcada d5; outra coisa é trabalho de alguém.
        if ($production && (!$production->d5 || !$production->created_at || abs((int) $production->created_at->diffInSeconds($reclaim->created_at, true)) > 60)) {
            return 'Production de Desenho não foi criada junto com o RI';
        }

        return null;
    }

    private function remove(Reclaim $reclaim): void
    {
        $commentIds = $reclaim->Comments->pluck('id')->all();

        $reclaim->Approvals()->detach();
        $reclaim->Comments()->detach();
        DB::table('comments')->whereIn('id', $commentIds)->delete();

        $productionId = $reclaim->production_id;
        $reclaim->delete();

        if ($productionId) {
            Production::whereKey($productionId)->where('completed', false)->where('status', self::PRODUCTION_ASSIGNED)->delete();
        }
    }

    /** CSV com o que foi (ou seria) removido e o que ficou para revisão. */
    private function report(array $lines, bool $apply): string
    {
        $path = 'retrofills/' . now()->format('YmdHis') . '_validacao_projetos_ri_' . ($apply ? 'aplicado' : 'simulado') . '.csv';
        $rows = [implode(';', ['RI', 'Nota', 'Aberto em', 'Production', 'Situação'])];

        foreach ($lines as $line) {
            $rows[] = implode(';', array_map(fn ($v) => str_replace(';', ',', (string) $v), array_values($line)));
        }

        Storage::disk('local')->put($path, implode("\n", $rows) . "\n");

        return storage_path('app/' . $path);
    }
}
