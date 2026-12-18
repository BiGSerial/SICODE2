<?php

namespace App\Services\Ads;

use App\Models\{AdsComparison, AdsExtraction, AdsItem, User, WorkReport};
use App\Support\Errors\ErrorCode;

/**
 * Compara duas leituras da aba "ADS" (parceira × fiscal) pela chave ordem + operação + material
 * (docs/ads/COMPONENTES_ADS.md). Linhas repetidas da mesma chave são somadas antes de comparar.
 */
class AdsComparisonService
{
    public function __construct(private readonly AdsExtractionService $extractions)
    {
    }

    /**
     * Situação da comparação para a Medição do informe final:
     * - 'none': sem ADS do fiscal (informe anterior à regra ou rejeição): não exige;
     * - 'partner_missing': falta ler a ADS da parceira (Comparar ADS → escolher o arquivo);
     * - 'fiscal_pending': o fiscal ainda decide (reenvio da parceira ou correção pedida por RI);
     * - 'pending': falta "Conferido" no par atual (há diferença);
     * - 'ok': conferido, ou sem diferença.
     */
    public function paymentStatus(WorkReport $workReport): string
    {
        $fiscal = $this->extractions->currentFor($workReport, AdsExtraction::SOURCE_FISCAL);

        if (!$fiscal) {
            return 'none';
        }

        $partner = $this->extractions->currentFor($workReport, AdsExtraction::SOURCE_PARTNER);

        // Tácita: não há ADS da parceira; a do fiscal é a que vale, sem comparação nem decisão.
        if (!$partner && $workReport->Adsform?->tacit) {
            return 'tacit';
        }

        if (!$partner) {
            return 'partner_missing';
        }

        if ($this->extractions->fiscalStatus($workReport) !== 'ok') {
            return 'fiscal_pending';
        }

        $checked = AdsComparison::query()
            ->where('work_report_id', $workReport->id)
            ->where('partner_extraction_id', $partner->id)
            ->where('fiscal_extraction_id', $fiscal->id)
            ->where('decision', AdsComparison::CHECKED)
            ->exists();

        return $checked || $this->diff($partner, $fiscal)['totals']['divergent'] === 0 ? 'ok' : 'pending';
    }

    /**
     * Decisão da Medição sobre o par atual: "Conferido" ou pedido de correção ao fiscal (gravado só com o RI aberto).
     * Só vale para as versões atuais: comparação com versão antiga é consulta.
     */
    /** Confere, sem gravar, se dá para pedir correção sobre o par (versões atuais, fiscal sem decisão pendente, com diferença). */
    public function assertCanRequestCorrection(WorkReport $workReport, AdsExtraction $partner, AdsExtraction $fiscal): void
    {
        $current = fn (string $source) => $this->extractions->currentFor($workReport, $source)?->id;

        if ($partner->id !== $current(AdsExtraction::SOURCE_PARTNER) || $fiscal->id !== $current(AdsExtraction::SOURCE_FISCAL)) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'Só dá para pedir correção sobre as versões atuais da parceira e do fiscal.');
        }

        if ($this->extractions->fiscalStatus($workReport) !== 'ok') {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'O fiscal ainda precisa decidir sobre a ADS (reenvio da parceira ou correção já pedida).');
        }

        if ($this->diff($partner, $fiscal)['totals']['divergent'] === 0) {
            throw AdsComponentsException::of(ErrorCode::AdsRule, 'Sem diferença entre as duas ADS: não há o que corrigir.');
        }
    }

    /** Pedido de correção gravado junto com o RI aberto (InternalReturns\Request), com o id do RI. */
    public function requestCorrection(int $partnerId, int $fiscalId, User $user, int $productionId, int $internalReturnId): AdsComparison
    {
        $partner = AdsExtraction::findOrFail($partnerId);
        $fiscal  = AdsExtraction::findOrFail($fiscalId);

        return $this->decide($partner->WorkReport, $partner, $fiscal, AdsComparison::CORRECTION, $user, $productionId, null, $internalReturnId);
    }

    public function decide(WorkReport $workReport, AdsExtraction $partner, AdsExtraction $fiscal, string $decision, User $user, ?int $productionId = null, ?string $note = null, ?int $internalReturnId = null): AdsComparison
    {
        if (!in_array($decision, [AdsComparison::CHECKED, AdsComparison::CORRECTION], true)) {
            throw AdsComponentsException::of(ErrorCode::AdsRule, 'Decisão inválida.');
        }

        $current = fn (string $source) => $this->extractions->currentFor($workReport, $source)?->id;

        if ($partner->work_report_id !== $workReport->id || $fiscal->work_report_id !== $workReport->id
            || $partner->id !== $current(AdsExtraction::SOURCE_PARTNER) || $fiscal->id !== $current(AdsExtraction::SOURCE_FISCAL)) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'Só dá para decidir sobre as versões atuais da parceira e do fiscal. Processe os arquivos atuais.');
        }

        if ($this->extractions->fiscalStatus($workReport) !== 'ok') {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'O fiscal ainda precisa decidir sobre a ADS (reenvio da parceira ou correção já pedida).');
        }

        $totals = $this->diff($partner, $fiscal)['totals'];

        if ($decision === AdsComparison::CORRECTION && $totals['divergent'] === 0) {
            throw AdsComponentsException::of(ErrorCode::AdsRule, 'Sem diferença entre as duas ADS: não há o que corrigir.');
        }

        return AdsComparison::create([
            'work_report_id'        => $workReport->id,
            'partner_extraction_id' => $partner->id,
            'fiscal_extraction_id'  => $fiscal->id,
            'decision'              => $decision,
            'partner_total'         => $totals['partner_total'],
            'fiscal_total'          => $totals['fiscal_total'],
            'divergent_items'       => $totals['divergent'],
            'production_id'         => $productionId,
            'internal_return_id'    => $internalReturnId,
            'note'                  => $note,
            'user_id'               => $user->id,
        ]);
    }

    /** Tolerância de arredondamento (quantidade e R$). */
    private const EPSILON = 0.005;

    /**
     * @return array{rows: list<array<string, mixed>>, totals: array<string, float|int>, operations: list<array<string, mixed>>}
     */
    /** Sem a da parceira (tácita), todas as linhas são "só no fiscal": vira a lista da ADS do fiscal. */
    public function diff(?AdsExtraction $partner, AdsExtraction $fiscal): array
    {
        $a = $partner ? $this->grouped($partner) : [];
        $b = $this->grouped($fiscal);

        $rows = [];

        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $key) {
            $p    = $a[$key] ?? null;
            $f    = $b[$key] ?? null;
            $base = $p ?? $f;

            $status = match (true) {
                $p === null => 'only_fiscal',
                $f === null => 'only_partner',
                // Sem valor (erro na planilha) num dos lados: compara só a quantidade.
                abs($p['applied'] - $f['applied']) > self::EPSILON
                    || ($p['total'] !== null && $f['total'] !== null && abs($p['total'] - $f['total']) > self::EPSILON) => 'changed',
                default                                                                                                 => 'equal',
            };

            $rows[] = [
                'key'                   => $key,
                'order'                 => $base['order'],
                'operation'             => $base['operation'],
                'operation_description' => $base['operation_description'],
                'material'              => $base['material'],
                'material_description'  => $base['material_description'],
                'unit'                  => $base['unit'],
                'partner_applied'       => $p['applied'] ?? null,
                'fiscal_applied'        => $f['applied'] ?? null,
                'partner_total'         => $p['total'] ?? null,
                'fiscal_total'          => $f['total'] ?? null,
                'partner_unit_cost'     => $p['unit_cost'] ?? null,
                'fiscal_unit_cost'      => $f['unit_cost'] ?? null,
                'applied_diff'          => round(($f['applied'] ?? 0) - ($p['applied'] ?? 0), 3),
                'total_diff'            => ($p !== null && $p['total'] === null) || ($f !== null && $f['total'] === null)
                    ? null
                    : round(($f['total'] ?? 0) - ($p['total'] ?? 0), 2),
                'missing_value' => ($p !== null && $p['total'] === null) || ($f !== null && $f['total'] === null),
                'status'        => $status,
            ];
        }

        usort($rows, fn ($x, $y) => [$x['status'] === 'equal', $x['order'] ?? '', $x['operation'], $x['material']]
            <=> [$y['status'] === 'equal', $y['order'] ?? '', $y['operation'], $y['material']]);

        $operations = [];

        foreach ($rows as $row) {
            $op = &$operations[$row['operation']];
            $op ??= ['operation' => $row['operation'], 'description' => $row['operation_description'], 'partner_total' => 0.0, 'fiscal_total' => 0.0, 'divergent' => 0];
            $op['partner_total'] += $row['partner_total'] ?? 0;
            $op['fiscal_total'] += $row['fiscal_total'] ?? 0;
            $op['divergent'] += $row['status'] === 'equal' ? 0 : 1;
            unset($op);
        }
        ksort($operations);

        $partnerTotal = round(array_sum(array_column($rows, 'partner_total')), 2);
        $fiscalTotal  = round(array_sum(array_column($rows, 'fiscal_total')), 2);

        return [
            'rows'       => $rows,
            'operations' => array_values(array_map(fn ($o) => ['partner_total' => round($o['partner_total'], 2), 'fiscal_total' => round($o['fiscal_total'], 2)] + $o, $operations)),
            'totals'     => [
                'partner_total' => $partnerTotal,
                'fiscal_total'  => $fiscalTotal,
                'diff'          => round($fiscalTotal - $partnerTotal, 2),
                'divergent'     => count(array_filter($rows, fn ($r) => $r['status'] !== 'equal')),
                'changed'       => count(array_filter($rows, fn ($r) => $r['status'] === 'changed')),
                'only_partner'  => count(array_filter($rows, fn ($r) => $r['status'] === 'only_partner')),
                'only_fiscal'   => count(array_filter($rows, fn ($r) => $r['status'] === 'only_fiscal')),
                // Linhas cuja "Valor" veio com erro na planilha e não deu para calcular: ficam fora dos totais.
                'missing_value' => count(array_filter($rows, fn ($r) => $r['missing_value'])),
            ],
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private function grouped(AdsExtraction $extraction): array
    {
        $out = [];

        AdsItem::query()
            ->where('ads_extraction_id', $extraction->id)
            ->with(['Operation:id,code,description', 'Material:id,code,description,unit'])
            ->orderBy('row_number')
            ->get()
            ->each(function (AdsItem $item) use (&$out) {
                $key = ($item->order_number ?? '') . '|' . $item->Operation->code . '|' . $item->Material->code;
                $row = &$out[$key];
                $row ??= [
                    'order'                 => $item->order_number,
                    'operation'             => $item->Operation->code,
                    'operation_description' => $item->Operation->description,
                    'material'              => $item->Material->code,
                    'material_description'  => $item->Material->description,
                    'unit'                  => $item->Material->unit,
                    'applied'               => 0.0,
                    'divisor'               => 0.0,
                    'total'                 => 0.0,
                    'missing'               => 0,
                ];
                $row['applied'] += $item->applied;
                $row['divisor'] += $item->planned + $item->added - $item->removed;
                $item->total_material === null ? $row['missing']++ : $row['total'] += $item->total_material;
                unset($row);
            });

        foreach ($out as &$row) {
            $row['applied'] = round($row['applied'], 3);
            // Alguma linha sem valor (erro na planilha): o total do material é desconhecido.
            $row['total']     = $row['missing'] > 0 ? null : round($row['total'], 2);
            $row['unit_cost'] = $row['total'] !== null && abs($row['divisor']) > 0.0000001 ? round($row['total'] / $row['divisor'], 6) : null;
        }

        return $out;
    }
}
