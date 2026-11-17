<?php

namespace App\Console\Commands\Tools;

use App\Models\WorkReportFlowProduction;
use App\Services\WorkReports\WorkReportCurrentStatusRefresher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Storage};
use Throwable;

/**
 * Devolve ao informe do despacho as atividades (Medição, Fiscalização) que a atribuição/reatribuição moveu para o informe mais
 * recente da nota. Caso real (Nota 17341023): Medição despachada em 04/11 para o informe de Rede (#956) foi vinculada ao de
 * Ligação (#1119), feito em 06/11, quando a atribuíram em 07/11.
 *
 * Alvo: vínculo atual para um informe feito DEPOIS do despacho da production, e um vínculo anterior da mesma production e etapa,
 * desativado por `production_reassigned_to_another_work_report`, para um informe feito ATÉ o despacho. Se outra production já é
 * a atual daquele informe/etapa/escopo, fica para revisão manual.
 *
 * Simula por padrão; --apply grava. CSV em storage/app/retrofills.
 */
class RetrofillProductionInformeLinks extends Command
{
    protected $signature = 'sicode:retrofill-production-informe-links
        {--apply : Grava a correção (sem a opção, só simula)}
        {--note_id= : Só uma nota}';

    protected $description = 'Devolve ao informe do despacho as atividades movidas para o informe mais recente da nota na atribuição.';

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');

        $rows = DB::table('work_report_flow_productions as cur')
            ->join('productions as p', 'p.id', '=', 'cur.production_id')
            ->join('work_reports as wr_cur', 'wr_cur.id', '=', 'cur.work_report_id')
            ->join('notes as n', 'n.id', '=', 'p.note_id')
            ->where('cur.is_current', true)
            ->whereIn('cur.stage', [WorkReportFlowProduction::STAGE_PAYMENT, WorkReportFlowProduction::STAGE_FISCALIZATION])
            ->whereNotNull('p.dispatch_at')
            ->whereRaw('COALESCE(wr_cur.informed_at, wr_cur.created_at) > p.dispatch_at')
            ->when($this->option('note_id'), fn ($q, $noteId) => $q->where('p.note_id', (int) $noteId))
            ->select([
                'cur.id as current_id', 'cur.production_id', 'cur.stage', 'cur.final_scope', 'cur.work_report_id as current_wr',
                'p.dispatch_at', 'n.note',
            ])
            ->orderBy('cur.id')
            ->get();

        $fixed          = [];
        $skipped        = [];
        $touchedReports = [];

        foreach ($rows as $row) {
            $previous = DB::table('work_report_flow_productions as prev')
                ->join('work_reports as wr', 'wr.id', '=', 'prev.work_report_id')
                ->where('prev.production_id', $row->production_id)
                ->where('prev.stage', $row->stage)
                ->where('prev.is_current', false)
                ->where('prev.reverse_reason', 'production_reassigned_to_another_work_report')
                ->where('wr.canceled', false)
                ->whereRaw('COALESCE(wr.informed_at, wr.created_at) <= ?', [$row->dispatch_at])
                ->orderByRaw('COALESCE(wr.informed_at, wr.created_at) DESC')
                ->select(['prev.id', 'prev.work_report_id', 'prev.final_scope'])
                ->first();

            $line = ['nota' => $row->note, 'production' => $row->production_id, 'etapa' => $row->stage, 'despacho' => (string) $row->dispatch_at, 'de' => '#' . $row->current_wr];

            if (!$previous) {
                $skipped[] = $line + ['para' => '—', 'situacao' => 'Sem vínculo anterior do despacho'];

                continue;
            }

            $line['para'] = '#' . $previous->work_report_id;

            $occupied = DB::table('work_report_flow_productions')
                ->where('work_report_id', $previous->work_report_id)
                ->where('stage', $row->stage)
                ->where('final_scope', $previous->final_scope)
                ->where('is_current', true)
                ->where('production_id', '!=', $row->production_id)
                ->exists();

            if ($occupied) {
                $skipped[] = $line + ['situacao' => 'Outra atividade já é a atual do informe do despacho'];

                continue;
            }

            if ($apply) {
                try {
                    DB::transaction(function () use ($row, $previous) {
                        DB::table('work_report_flow_productions')->where('id', $row->current_id)->update([
                            'is_current' => false, 'reversed_at' => now(), 'reverse_reason' => 'retrofill_restored_dispatch_informe', 'updated_at' => now(),
                        ]);
                        DB::table('work_report_flow_productions')->where('id', $previous->id)->update([
                            'is_current' => true, 'reversed_at' => null, 'reverse_reason' => null, 'updated_at' => now(),
                        ]);
                    });
                } catch (Throwable $e) {
                    report($e);
                    $skipped[] = $line + ['situacao' => 'Erro: ' . $e->getMessage()];

                    continue;
                }

                $touchedReports[$row->current_wr]          = true;
                $touchedReports[$previous->work_report_id] = true;
            }

            $fixed[] = $line + ['situacao' => $apply ? 'Corrigido' : 'Seria corrigido'];
        }

        foreach (array_keys($touchedReports) as $workReportId) {
            app(WorkReportCurrentStatusRefresher::class)->refresh((int) $workReportId);
        }

        $this->line('Modo: ' . ($apply ? 'GRAVAÇÃO' : 'SIMULAÇÃO (use --apply para gravar)'));
        $this->line('Vínculos para informe feito depois do despacho: ' . $rows->count());
        $this->info(($apply ? 'Corrigidos: ' : 'A corrigir: ') . count($fixed));
        $this->warn('Para revisão manual: ' . count($skipped));

        if ($fixed) {
            $this->table(['Nota', 'Production', 'Etapa', 'Despacho', 'De', 'Para', 'Situação'], array_map(fn ($l) => [$l['nota'], $l['production'], $l['etapa'], $l['despacho'], $l['de'], $l['para'], $l['situacao']], array_slice($fixed, 0, 50)));
        }

        $this->line('Relatório: ' . $this->report(array_merge($fixed, $skipped), $apply));

        return self::SUCCESS;
    }

    private function report(array $lines, bool $apply): string
    {
        $path = 'retrofills/' . now()->format('YmdHis') . '_vinculo_informe_' . ($apply ? 'aplicado' : 'simulado') . '.csv';
        $rows = [implode(';', ['Nota', 'Production', 'Etapa', 'Despacho', 'De', 'Para', 'Situação'])];

        foreach ($lines as $l) {
            $rows[] = implode(';', array_map(fn ($v) => str_replace(';', ',', (string) $v), [$l['nota'], $l['production'], $l['etapa'], $l['despacho'], $l['de'], $l['para'] ?? '—', $l['situacao']]));
        }

        Storage::disk('local')->put($path, implode("\n", $rows) . "\n");

        return storage_path('app/' . $path);
    }
}
