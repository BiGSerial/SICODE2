<?php

namespace App\Services\WorkReports;

use App\Models\WorkReport;
use App\Support\Ops\Tone;

/**
 * Linha pronta do Controle de dados → Informe de obra (`Admin\Control\WorkReportList`): a view só desenha.
 * Espera o informe com `Note`, `Company`, `User` e `Orders` carregados (a etiqueta de escopo lê as ordens).
 */
final class WorkReportControlRowPresenter
{
    /** @param array<int, string> $issues chaves de `WorkReportDataQuality::CHECKS` */
    public static function present(WorkReport $report, array $issues = []): array
    {
        return [
            'id'          => (int) $report->id,
            'note'        => $report->Note?->note,
            'scopes'      => $report->Note ? $report->finalScopeTags() : [],
            'canceled'    => (bool) $report->canceled,
            'company'     => $report->Company?->name,
            'user'        => $report->User?->name,
            'informer'    => $report->informer,
            'responsible' => $report->responsible,
            'dd'          => $report->dd,
            'team'        => $report->team,
            'date'        => $report->date,
            'informedAt'  => $report->informed_at,
            'approval'    => self::approval($report),
            'retry'       => (bool) $report->retry,
            'flow'        => self::flow($report),
            'issues'      => collect($issues)
                ->filter(fn (string $key) => WorkReportDataQuality::has($key))
                ->map(fn (string $key) => ['key' => $key] + WorkReportDataQuality::CHECKS[$key])
                ->values()
                ->all(),
        ];
    }

    /** Situação de aprovação do informe (a mesma regra do filtro `approval` da lista). */
    public static function approval(WorkReport $report): array
    {
        return match (true) {
            (bool) $report->canceled               => ['key' => 'canceled', 'label' => 'Cancelado', 'tone' => 'muted', 'hint' => 'Informe cancelado: fica fora da conferência e dos fluxos.'],
            $report->approved && $report->rejected => ['key' => 'conflict', 'label' => 'Conflito', 'tone' => 'red', 'hint' => WorkReportDataQuality::CHECKS['conflict']['hint']],
            (bool) $report->approved               => ['key' => 'approved', 'label' => 'Aprovado', 'tone' => 'green', 'hint' => 'Informe aprovado.'],
            (bool) $report->rejected               => ['key' => 'rejected', 'label' => 'Rejeitado', 'tone' => 'red', 'hint' => 'Informe rejeitado: volta para a parceira corrigir.'],
            default                                => ['key' => 'pending', 'label' => 'Pendente', 'tone' => 'amber', 'hint' => 'Ainda sem aprovação nem rejeição.'],
        };
    }

    /** Situação do informe no fluxo (gravada por `WorkReportCurrentStatusRefresher`). */
    public static function flow(WorkReport $report): ?array
    {
        if (!$report->current_status_label) {
            return null;
        }

        return [
            'label' => $report->current_status_label,
            'tone'  => Tone::fromBootstrap(str_replace('text-bg-', '', (string) $report->current_status_class)),
            'hint'  => 'Situação do informe no fluxo' . ($report->current_status_updated_at ? ', calculada em ' . $report->current_status_updated_at->format('d/m/Y H:i') : ''),
        ];
    }
}
