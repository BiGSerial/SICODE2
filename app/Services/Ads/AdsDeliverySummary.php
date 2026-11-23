<?php

namespace App\Services\Ads;

use App\Models\{Adsform, WorkReport};
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Situação da ADS de um informe final, para a visualização do informe (Partner\Show\ShowWorkForm):
 *  - Limite: o vencimento oficial (`adsforms.tacit_due_at` na tácita; senão `work_reports.ads_due_at`);
 *  - Venceu tacitamente: a ADS virou tácita e quando venceu;
 *  - Entregue pela parceira: na normal, o envio da ADS (criação do registro); na tácita, a entrega posterior (`tacit_delivered_at`);
 *  - Arquivos da ADS: na tácita o download é bloqueado (só SUPERADM), a mesma regra de FilesController.
 */
class AdsDeliverySummary
{
    /**
     * @return array{exists: bool, tacit: bool, dueAt: ?Carbon, tacitAt: ?Carbon, deliveredAt: ?Carbon, delivery: ?string, deliveryTone: string, files: Collection, filesBlocked: bool}
     */
    public static function for(WorkReport $report, bool $canDownloadTacit = false): array
    {
        /** @var Adsform|null $ads */
        $ads   = $report->relationLoaded('Adsform') ? $report->Adsform : $report->Adsform()->with('Files')->first();
        $tacit = (bool) ($ads?->tacit ?? false);
        $due   = $tacit ? ($ads->tacit_due_at ?? $report->ads_due_at) : $report->ads_due_at;
        $due   = $due ? Carbon::parse($due) : null;

        $delivered = $ads ? ($tacit ? $ads->tacit_delivered_at : $ads->created_at) : null;
        $delivered = $delivered ? Carbon::parse($delivered) : null;

        [$delivery, $tone] = match (true) {
            !$ads                                                             => ['Sem ADS registrada', 'muted'],
            $tacit && !$delivered                                             => ['Venceu sem entrega', 'red'],
            $tacit                                                            => ['Entregue em atraso (após virar tácita)', 'red'],
            !$due                                                             => ['Entregue', 'green'],
            $delivered->copy()->startOfDay()->lte($due->copy()->startOfDay()) => ['Entregue no prazo', 'green'],
            default                                                           => ['Entregue em atraso', 'red'],
        };

        return [
            'exists'       => $ads !== null,
            'tacit'        => $tacit,
            'dueAt'        => $due,
            'tacitAt'      => $tacit ? $due : null,
            'deliveredAt'  => $delivered,
            'delivery'     => $delivery,
            'deliveryTone' => $tone,
            'files'        => $ads?->Files ?? collect(),
            'filesBlocked' => $tacit && !$canDownloadTacit,
        ];
    }
}
