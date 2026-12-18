<?php

namespace App\Http\Livewire\Services\Payment;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Jobs\Ads\ExportAdsComparisonJob;
use App\Models\{AdsComparison, AdsExtraction, File, Production, Service, WorkReport};
use App\Services\Ads\{AdsComparisonService, AdsComponentsException, AdsExtractionService};
use App\Services\Production\ActivityInternalReturns;
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * "Comparar ADS" da lista da Medição (docs/ads/COMPONENTES_ADS.md): modal aberto pela linha, parceira × fiscal do informe final.
 * Parceira: sempre a ADS anexada ao informe (a mais nova). Fiscal: a ADS entregue na Fiscalização (Entrega da ADS); sem entrega,
 * cai para as planilhas que a Fiscalização enviou na Nota (legado), à escolha. O que ainda não foi lido é lido ao processar
 * (sob demanda). Não faz parte do encerramento nem trava a Medição: é consulta e registro. "Conferido" fica no histórico;
 * "Pedir correção ao fiscal" fecha este modal e abre o pedido de RI já preenchido (gravado só quando o RI é aberto).
 */
class AdsCompare extends Component
{
    use ShowsErrorAlert;

    private const EXCEL = ['xlsx', 'xlsm', 'XLSX', 'XLSM'];

    protected $listeners = ['openAdsCompare' => 'open'];

    public ?int $productionId = null;

    public ?int $workReportId = null;

    /** A ADS do informe (fixa; só exibida). */
    public ?int $partnerFileId = null;

    /** Fallback do fiscal: a planilha da Fiscalização escolhida (sem Entrega da ADS). */
    public ?int $fiscalFileId = null;

    public ?int $partnerExtractionId = null;

    public ?int $fiscalExtractionId = null;

    public bool $showEqual = false;

    public function open(int $productionId, int $workReportId): void
    {
        $this->resetErrorBag();
        $this->reset(['partnerFileId', 'fiscalFileId', 'partnerExtractionId', 'fiscalExtractionId', 'showEqual']);

        // Qualquer informe final da Nota da linha (ativo, cancelado, D5, legado): a comparação é carregada sob demanda.
        $workReport = WorkReport::query()->find($workReportId);
        $production = Production::query()->whereKey($productionId)->where('note_id', $workReport?->note_id)->exists();

        if (!$workReport || !$production) {
            $this->errorAlert(AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'O informe não é desta Nota/OV. Atualize a lista.')->userMessage(), 'Não foi possível abrir a comparação');

            return;
        }

        $this->productionId = $productionId;
        $this->workReportId = $workReportId;

        $extractions = app(AdsExtractionService::class);
        $partner     = $extractions->currentFor($workReport, AdsExtraction::SOURCE_PARTNER);
        $fiscal      = $extractions->currentFor($workReport, AdsExtraction::SOURCE_FISCAL);

        $partnerFileId = $this->partnerFiles($workReport)->first()?->id;

        // Parceira: a leitura atual só vale se for da ADS anexada ao informe hoje; senão, processar lê a mais nova.
        $this->partnerFileId       = $partnerFileId;
        $this->partnerExtractionId = $partner && $partner->file_id === $partnerFileId ? $partner->id : null;
        $this->fiscalExtractionId  = $fiscal?->id;
        $this->fiscalFileId        = $fiscal?->file_id ?? $this->fiscalFiles($workReport)->first()?->id;
    }

    public function close(): void
    {
        $this->productionId = null;
        $this->workReportId = null;
    }

    /** Lê a ADS do informe e a do fiscal (entregue, ou a planilha da Fiscalização escolhida); o que já foi lido volta na hora (sha256). */
    public function process(AdsExtractionService $extractions): void
    {
        $this->resetErrorBag();

        $workReport = $this->workReport();
        $partner    = $this->partnerFiles($workReport)->first();
        $delivered  = $this->deliveredFiscal($workReport);
        $fiscal     = $delivered ? null : $this->fiscalFiles($workReport)->firstWhere('id', $this->fiscalFileId);

        $tacit = !$partner && $this->isTacit($workReport);

        if (!$partner && !$tacit) {
            $this->addError('files', 'O informe não tem a planilha da ADS da parceira anexada.');

            return;
        }

        if (!$delivered && !$fiscal) {
            $this->addError('files', 'Escolha a planilha do fiscal.');

            return;
        }

        try {
            // Tácita: só a do fiscal.
            $this->partnerExtractionId = $tacit ? null : $extractions->extract($workReport, $partner, AdsExtraction::SOURCE_PARTNER, auth()->user())->id;
            $this->fiscalExtractionId  = $delivered
                ? $delivered->id
                : $extractions->extract($workReport, $fiscal, AdsExtraction::SOURCE_FISCAL, auth()->user())->id;
        } catch (AdsComponentsException $e) {
            $this->errorAlert($e->userMessage(['work_report' => $workReport->id]), 'ADS não processada');
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível processar a ADS', ErrorCode::PaymentUnexpected, ['work_report' => $workReport->id]);
        }
    }

    /** Excel da comparação na fila (Controle Exportacao); o link chega pela notificação. */
    public function export(): void
    {
        if (!$this->fiscalExtractionId || (!$this->partnerExtractionId && !$this->isTacit($this->workReport()))) {
            $this->addError('files', 'Processe a ADS da parceira e a do fiscal antes.');

            return;
        }

        ExportAdsComparisonJob::dispatch($this->partnerExtractionId, $this->fiscalExtractionId, (string) auth()->id());
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'info', 'title' => 'Exportação na fila', 'html' => 'Você recebe o link do Excel nas notificações.', 'timer' => 3000]);
    }

    public function checked(AdsComparisonService $comparisons): void
    {
        $this->decide($comparisons, AdsComparison::CHECKED);
    }

    /**
     * "Pedir correção ao fiscal": confere o par e se dá para abrir o RI para a Fiscalização; o formulário fecha e o pedido de RI abre
     * já preenchido. A decisão só é gravada quando o RI é aberto (InternalReturns\Request), com o id do RI.
     */
    public function requestCorrection(AdsComparisonService $comparisons, ActivityInternalReturns $activity): void
    {
        $workReport = $this->workReport();
        $partner    = AdsExtraction::find($this->partnerExtractionId);
        $fiscal     = AdsExtraction::find($this->fiscalExtractionId);

        if (!$partner || !$fiscal) {
            $this->addError('files', 'Processe a ADS da parceira e a do fiscal antes.');

            return;
        }

        try {
            $comparisons->assertCanRequestCorrection($workReport, $partner, $fiscal);
        } catch (AdsComponentsException $e) {
            $this->errorAlert($e->userMessage(['work_report' => $workReport->id]), 'Não foi possível pedir a correção');

            return;
        }

        $production = $activity->requestable($this->productionId, (string) auth()->id());

        if (!$production || !$activity->targets($production->Service?->folder)->firstWhere('folder', 'fiscalizacao')) {
            $this->errorAlert(AdsComponentsException::of(ErrorCode::AdsNotAvailable, 'Para pedir correção, a Medição precisa estar com você, sem pausa, e o RI para a Fiscalização precisa estar ligado (Administração → Configurações → Retorno interno).')->userMessage(['work_report' => $workReport->id]), 'Não foi possível pedir a correção');

            return;
        }

        $diff  = $comparisons->diff($partner, $fiscal);
        $lines = collect($diff['rows'])->where('status', '!=', 'equal')->take(30)->map(fn ($r) => sprintf(
            '- Op. %s · %s %s: parceira %s / fiscal %s (R$ %s)',
            $r['operation'],
            $r['material'],
            mb_substr((string) $r['material_description'], 0, 40),
            $r['partner_applied'] === null ? '—' : $this->qty($r['partner_applied']),
            $r['fiscal_applied'] === null ? '—' : $this->qty($r['fiscal_applied']),
            number_format($r['total_diff'], 2, ',', '.'),
        ));
        $message = "Correção da ADS (comparação parceira × fiscal na Medição).\n"
            . 'Diferença total: R$ ' . number_format($diff['totals']['diff'], 2, ',', '.') . ' em ' . $diff['totals']['divergent'] . " linha(s).\n"
            . $lines->implode("\n")
            . ($diff['totals']['divergent'] > 30 ? "\n…" : '')
            . "\n\nEnvie a ADS corrigida na Entrega da ADS da Fiscalização, ou marque \"Vale a mesma\" se a anterior estiver certa.";

        $productionId = $this->productionId;
        $this->close();
        $this->emitTo('internal-returns.request', 'openRequestRi', $productionId, $message, 'fiscalizacao', ['partner' => $partner->id, 'fiscal' => $fiscal->id]);
    }

    private function decide(AdsComparisonService $comparisons, string $decision): ?AdsComparison
    {
        $workReport = $this->workReport();
        $partner    = AdsExtraction::find($this->partnerExtractionId);
        $fiscal     = AdsExtraction::find($this->fiscalExtractionId);

        if (!$partner || !$fiscal) {
            $this->addError('files', 'Processe a ADS da parceira e a do fiscal antes.');

            return null;
        }

        try {
            $comparison = $comparisons->decide($workReport, $partner, $fiscal, $decision, auth()->user(), $this->productionId);
        } catch (AdsComponentsException $e) {
            $this->errorAlert($e->userMessage(['work_report' => $workReport->id]), 'Não foi possível registrar');

            return null;
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível registrar', ErrorCode::PaymentUnexpected, ['work_report' => $workReport->id]);

            return null;
        }

        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Comparação conferida', 'timer' => 1500]);

        return $comparison;
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, ',', '.'), '0'), ',');
    }

    private function workReport(): WorkReport
    {
        return WorkReport::with('Note')->findOrFail($this->workReportId);
    }

    /** ADS da parceira: as planilhas anexadas ao informe (envio da ADS), mais novas primeiro. */
    private function partnerFiles(WorkReport $workReport): Collection
    {
        return $workReport->Adsform?->Files()
            ->whereIn('files.ext', self::EXCEL)
            ->where(fn ($q) => $q->whereNull('files.noexists')->orWhere('files.noexists', false))
            ->latest('files.id')
            ->get(['files.id', 'files.note_id', 'files.file_name', 'files.path', 'files.disk', 'files.ext', 'files.created_at']) ?? collect();
    }

    /** Fallback do fiscal (sem Entrega da ADS): planilhas da Nota enviadas pela Fiscalização, mais novas primeiro. */
    private function fiscalFiles(WorkReport $workReport): Collection
    {
        $fiscalService = Service::query()->where('folder', 'fiscalizacao')->value('uuid');

        return File::query()
            ->where('note_id', $workReport->note_id)
            ->whereIn('ext', self::EXCEL)
            ->where(fn ($q) => $q->whereNull('noexists')->orWhere('noexists', false))
            ->where(fn ($q) => $q->where('service_id', $fiscalService)->orWhereIn('id', fn ($sub) => $sub->select('fileables.file_id')
                ->from('fileables')
                ->join('productions', 'productions.id', '=', 'fileables.fileable_id')
                ->where('fileables.fileable_type', Production::class)
                ->where('productions.note_id', $workReport->note_id)
                ->where('productions.service_id', $fiscalService)))
            ->whereNotIn('id', $this->partnerFiles($workReport)->pluck('id'))
            ->latest('id')
            ->limit(50)
            ->get(['id', 'note_id', 'file_name', 'path', 'disk', 'ext', 'created_at']);
    }

    /** Tácita: a parceira não entregou ADS; vale só a do fiscal. */
    private function isTacit(WorkReport $workReport): bool
    {
        return (bool) $workReport->Adsform?->tacit;
    }

    /** A leitura do fiscal que veio da Entrega da ADS (vale sozinha; não se troca pela Medição). */
    private function deliveredFiscal(WorkReport $workReport): ?AdsExtraction
    {
        $current = app(AdsExtractionService::class)->currentFor($workReport, AdsExtraction::SOURCE_FISCAL);

        return $current?->channel === AdsExtraction::CHANNEL_DELIVERY ? $current : null;
    }

    public function render(AdsComparisonService $comparisons, AdsExtractionService $extractions)
    {
        if (!$this->workReportId) {
            return view('livewire.services.payment.ads-compare', ['open' => false]);
        }

        $workReport  = $this->workReport();
        $partner     = $this->partnerExtractionId ? AdsExtraction::with('File')->find($this->partnerExtractionId) : null;
        $fiscal      = $this->fiscalExtractionId ? AdsExtraction::with('File')->find($this->fiscalExtractionId) : null;
        $diff        = $partner && $fiscal ? $comparisons->diff($partner, $fiscal) : null;
        $isCurrent   = $partner?->is_current && $fiscal?->is_current;
        $last        = AdsComparison::with('User:id,name')->where('work_report_id', $workReport->id)->latest('id')->first();
        $partnerFile = $this->partnerFiles($workReport)->first();
        $tacit       = !$partnerFile && !$partner && $this->isTacit($workReport);

        return view('livewire.services.payment.ads-compare', [
            'open'        => true,
            'note'        => $workReport->Note?->note,
            'partnerFile' => $partnerFile,
            'tacit'       => $tacit,
            // Tácita: a lista da ADS do fiscal (sem comparação).
            'fiscalOnly'  => $tacit && $fiscal ? collect($comparisons->diff(null, $fiscal)['rows']) : null,
            'fiscalFiles' => $this->fiscalFiles($workReport),
            'delivered'   => $this->deliveredFiscal($workReport),
            'partner'     => $partner,
            'fiscal'      => $fiscal,
            'diff'        => $diff,
            'rows'        => $diff ? collect($diff['rows'])->when(!$this->showEqual, fn ($c) => $c->where('status', '!=', 'equal'))->values() : collect(),
            'isCurrent'   => (bool) $isCurrent,
            'status'      => $comparisons->paymentStatus($workReport),
            'fiscalState' => $extractions->fiscalStatus($workReport),
            'last'        => $last,
        ]);
    }
}
