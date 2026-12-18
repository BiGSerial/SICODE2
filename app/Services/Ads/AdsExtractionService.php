<?php

namespace App\Services\Ads;

use App\Models\{AdsComparison, AdsExtraction, AdsFiscalKeep, AdsItem, AdsMaterial, AdsOperation, File, Order, User, WorkReport};
use App\Services\Files\FileStorageService;
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Leitura versionada da aba "ADS" do informe final (docs/ads/COMPONENTES_ADS.md).
 *
 * - Confere: é ADS, tem material, e as ordens são do informe (sem ordem na aba, a Nota/OV do Check-list tem de ser a do informe).
 * - Arquivo novo da mesma origem vira a versão atual; a anterior fica como histórico (nada é apagado).
 * - O mesmo arquivo (sha256) de novo não cria versão: devolve a leitura que já existe.
 * - Catálogo de operações e materiais por upsert; itens em lote, tudo numa transação.
 */
class AdsExtractionService
{
    public const KEEP_REASON_MIN = 20;

    public function __construct(
        private readonly FileStorageService $storage,
        private readonly AdsWorkbookReader $reader,
    ) {
    }

    public function extract(WorkReport $workReport, File $file, string $source, ?User $user = null, string $channel = AdsExtraction::CHANNEL_MANUAL): AdsExtraction
    {
        $this->assertSource($source);
        $this->assertAvailable($workReport);

        $local = $this->storage->temporaryLocalCopy($file);

        if ($local === null) {
            throw AdsComponentsException::of(ErrorCode::AdsFileMissing, 'O arquivo da ADS não foi encontrado no armazenamento.');
        }

        try {
            return $this->extractFromPath($workReport, $local, $source, $user, $file, $channel);
        } finally {
            @unlink($local);
        }
    }

    /** Usado pelo extract() e pelos testes (arquivo local já disponível). */
    public function extractFromPath(WorkReport $workReport, string $path, string $source, ?User $user = null, ?File $file = null, string $channel = AdsExtraction::CHANNEL_MANUAL): AdsExtraction
    {
        $this->assertSource($source);

        $sha = hash_file('sha256', $path);

        $existing = AdsExtraction::query()
            ->where('work_report_id', $workReport->id)
            ->where('source', $source)
            ->where('sha256', $sha)
            ->orderByDesc('version')
            ->first();

        if ($existing) {
            // A mesma planilha que a Medição já tinha processado, agora entregue pelo fiscal: passa a contar como entrega.
            if ($channel === AdsExtraction::CHANNEL_DELIVERY && $existing->is_current && $existing->channel !== $channel) {
                $existing->update(['channel' => $channel]);
            }

            return $existing;
        }

        $data   = $this->reader->read($path);
        $rows   = $data['rows'];
        $orders = $this->validate($workReport, $rows, $data['checklist']);

        // Uma ordem no Check-list: todas as linhas são dela. Com mais de uma, a aba ADS não diz de qual é cada linha.
        if (count($orders) === 1) {
            foreach ($rows as &$row) {
                $row['order'] ??= $orders[0];
            }
            unset($row);
        }

        return DB::transaction(function () use ($workReport, $source, $sha, $rows, $orders, $user, $file, $channel) {
            $operations = $this->upsertCatalog(AdsOperation::class, $rows, 'operation', fn ($r) => ['description' => $r['operation_description']]);
            $materials  = $this->upsertCatalog(AdsMaterial::class, $rows, 'material', fn ($r) => ['description' => $r['material_description'], 'unit' => $r['unit']]);

            $previous = AdsExtraction::query()
                ->where('work_report_id', $workReport->id)
                ->where('source', $source)
                ->lockForUpdate()
                ->orderByDesc('version')
                ->first();

            $extraction = AdsExtraction::create([
                'work_report_id'                => $workReport->id,
                'note_id'                       => $workReport->note_id,
                'file_id'                       => $file?->id,
                'source'                        => $source,
                'channel'                       => $channel,
                'version'                       => ($previous?->version ?? 0) + 1,
                'is_current'                    => true,
                'sha256'                        => $sha,
                'orders'                        => $orders,
                'items_count'                   => count($rows),
                'total_material'                => round(array_sum(array_column($rows, 'total_material')), 2),
                'against_partner_extraction_id' => $source === AdsExtraction::SOURCE_FISCAL
                    ? $this->currentFor($workReport, AdsExtraction::SOURCE_PARTNER)?->id
                    : null,
                'processed_by' => $user?->id,
            ]);

            if ($source === AdsExtraction::SOURCE_FISCAL) {
                $this->resolveCorrections($workReport->id);
            }

            // A ADS da parceira já estava no informe antes da entrega do fiscal, mas só foi lida depois (fila atrasada, leitura
            // recusada e refeita): a entrega do fiscal vale contra ela. Arquivo que chegou depois da entrega continua "reenvio".
            if ($source === AdsExtraction::SOURCE_PARTNER && $file?->created_at) {
                AdsExtraction::query()
                    ->where('work_report_id', $workReport->id)
                    ->where('source', AdsExtraction::SOURCE_FISCAL)
                    ->where('is_current', true)
                    ->whereNull('against_partner_extraction_id')
                    ->where('created_at', '>=', $file->created_at)
                    ->update(['against_partner_extraction_id' => $extraction->id]);
            }

            AdsExtraction::query()
                ->where('work_report_id', $workReport->id)
                ->where('source', $source)
                ->where('id', '!=', $extraction->id)
                ->where('is_current', true)
                ->update(['is_current' => false, 'superseded_at' => now(), 'superseded_by' => $extraction->id]);

            foreach (array_chunk($rows, 500) as $chunk) {
                AdsItem::insert(array_map(fn ($r) => [
                    'ads_extraction_id' => $extraction->id,
                    'ads_operation_id'  => $operations[$r['operation']],
                    'ads_material_id'   => $materials[$r['material']],
                    'order_number'      => $r['order'],
                    'row_number'        => $r['row_number'],
                    'planned'           => $r['planned'],
                    'applied'           => $r['applied'],
                    'added'             => $r['added'],
                    'removed'           => $r['removed'],
                    'total_material'    => $r['total_material'],
                    'unit_cost'         => $r['unit_cost'],
                ], $chunk));
            }

            return $extraction;
        });
    }

    /**
     * "Vale a mesma": o fiscal declara que a ADS que ele já entregou continua valendo contra a versão atual da parceira
     * (reenvio da parceira ou RI de correção sem mudança). Cria o vínculo, com justificativa, sem nova leitura.
     */
    public function keepFiscal(WorkReport $workReport, string $reason, User $user): AdsFiscalKeep
    {
        $reason = trim($reason);

        if (mb_strlen($reason) < self::KEEP_REASON_MIN) {
            throw AdsComponentsException::of(ErrorCode::AdsKeepReasonTooShort, 'Descreva por que a ADS anterior continua valendo (mínimo ' . self::KEEP_REASON_MIN . ' caracteres).');
        }

        $this->assertAvailable($workReport);

        $fiscal  = $this->currentFor($workReport, AdsExtraction::SOURCE_FISCAL);
        $partner = $this->currentFor($workReport, AdsExtraction::SOURCE_PARTNER);

        if (!$fiscal || !$partner) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'Ainda não há ADS do fiscal e da parceira para manter.');
        }

        if (!in_array($this->fiscalStatus($workReport), ['outdated', 'correction'], true)) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'Não há reenvio da parceira nem pedido de correção esperando a sua decisão.');
        }

        return DB::transaction(function () use ($workReport, $fiscal, $partner, $reason, $user) {
            $fiscal->update(['against_partner_extraction_id' => $partner->id]);
            $this->resolveCorrections($workReport->id);

            return AdsFiscalKeep::create([
                'fiscal_extraction_id'  => $fiscal->id,
                'partner_extraction_id' => $partner->id,
                'reason'                => $reason,
                'user_id'               => $user->id,
            ]);
        });
    }

    public function currentFor(WorkReport $workReport, string $source): ?AdsExtraction
    {
        return AdsExtraction::query()
            ->where('work_report_id', $workReport->id)
            ->where('source', $source)
            ->current()
            ->first();
    }

    /**
     * Situação da ADS do fiscal no informe:
     * - 'missing': não entregou;
     * - 'correction': a Medição pediu correção (RI) depois da última decisão do fiscal: ADS nova ou "Vale a mesma";
     * - 'outdated': a parceira mandou versão nova depois da entrega do fiscal: ADS nova ou "Vale a mesma";
     * - 'ok'.
     */
    public function fiscalStatus(WorkReport $workReport): string
    {
        $fiscal = $this->currentFor($workReport, AdsExtraction::SOURCE_FISCAL);

        if (!$fiscal) {
            return 'missing';
        }

        if ($this->openCorrection($workReport)) {
            return 'correction';
        }

        $partner = $this->currentFor($workReport, AdsExtraction::SOURCE_PARTNER);

        if ($partner && $fiscal->against_partner_extraction_id !== $partner->id) {
            return 'outdated';
        }

        return 'ok';
    }

    /** Pedido de correção da Medição ainda sem decisão do fiscal. */
    public function openCorrection(WorkReport $workReport): ?AdsComparison
    {
        return AdsComparison::query()
            ->where('work_report_id', $workReport->id)
            ->where('decision', AdsComparison::CORRECTION)
            ->whereNull('resolved_at')
            ->latest('id')
            ->first();
    }

    private function resolveCorrections(int $workReportId): void
    {
        AdsComparison::query()
            ->where('work_report_id', $workReportId)
            ->where('decision', AdsComparison::CORRECTION)
            ->whereNull('resolved_at')
            ->update(['resolved_at' => now()]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $checklist
     * @return list<string> ordens da ADS
     */
    /**
     * A ordem da ADS é a "Ordem/Diagrama" do Check-list (G11); tem de ser do informe (ou da Nota, se o informe não tiver
     * ordem). Sem ordem no Check-list, a Nota/OV (G4) ou o Nº Projeto (G9) tem de trazer a Nota do informe.
     *
     * @return list<string> ordens da ADS
     */
    private function validate(WorkReport $workReport, array $rows, array $checklist): array
    {
        if ($rows === []) {
            throw AdsComponentsException::of(ErrorCode::AdsNoItems, 'A aba "ADS" não tem nenhuma linha de material preenchida.');
        }

        $note = (string) ($workReport->Note?->note ?? '');

        preg_match_all('/\d{9,}/', (string) ($checklist['G11'] ?? ''), $found);
        $orders = array_values(array_unique($found[0]));
        sort($orders);

        if ($orders === []) {
            $inChecklist = $note !== '' && collect([$checklist['G4'] ?? '', $checklist['G9'] ?? ''])->contains(fn ($v) => str_contains((string) $v, $note));

            if (!$inChecklist) {
                throw AdsComponentsException::of(ErrorCode::AdsNoteMismatch, 'O Check-list não traz a Ordem/Diagrama nem a Nota/OV ' . $note . '. Confira se é a ADS da obra certa.');
            }

            return [];
        }

        $allowed = $workReport->Orders()->pluck('ordem')->map(fn ($o) => (string) $o)->all();

        if ($allowed === []) {
            $allowed = Order::query()->where('note_id', $workReport->note_id)->pluck('ordem')->map(fn ($o) => (string) $o)->all();
        }

        $foreign = array_values(array_diff($orders, $allowed));

        if ($foreign !== []) {
            throw AdsComponentsException::of(
                ErrorCode::AdsOrderMismatch,
                'A Ordem/Diagrama do Check-list (' . implode(', ', array_slice($foreign, 0, 5)) . ') não é do informe da Nota/OV ' . $note . '.'
                . ($allowed !== [] ? ' Ordem do informe: ' . implode(', ', array_slice($allowed, 0, 5)) . '.' : ''),
            );
        }

        return $orders;
    }

    private function assertAvailable(WorkReport $workReport): void
    {
        if ($workReport->canceled) {
            throw AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'O informe está cancelado.');
        }
    }

    private function assertSource(string $source): void
    {
        if (!in_array($source, [AdsExtraction::SOURCE_PARTNER, AdsExtraction::SOURCE_FISCAL], true)) {
            throw AdsComponentsException::of(ErrorCode::AdsRule, 'Origem da ADS inválida.');
        }
    }

    /**
     * @param  class-string<AdsOperation|AdsMaterial>  $model
     * @return array<string, int> código => id
     */
    private function upsertCatalog(string $model, array $rows, string $key, callable $attributes): array
    {
        $values = [];

        foreach ($rows as $row) {
            $values[$row[$key]] = ['code' => $row[$key]] + $attributes($row);
        }

        $now = now();
        // Descrição/unidade vazias na planilha não apagam o que o catálogo já sabe.
        $update = ['updated_at' => DB::raw('VALUES(updated_at)')];

        foreach (array_keys($attributes(reset($rows))) as $column) {
            $update[$column] = DB::raw("COALESCE(VALUES({$column}), {$column})");
        }

        foreach (array_chunk(array_values($values), 500) as $chunk) {
            $model::query()->upsert(array_map(fn ($v) => $v + ['created_at' => $now, 'updated_at' => $now], $chunk), ['code'], $update);
        }

        return $model::query()->whereIn('code', array_keys($values))->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [(string) $code => $id])->all();
    }
}
