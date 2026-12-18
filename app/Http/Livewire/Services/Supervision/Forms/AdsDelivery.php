<?php

namespace App\Http\Livewire\Services\Supervision\Forms;

use App\Http\Livewire\Concerns\ShowsErrorAlert;
use App\Models\{AdsExtraction, Production, WorkReport};
use App\Services\Ads\{AdsComponentsException, AdsExtractionService};
use App\Services\Files\FileUploadService;
use App\Support\Errors\ErrorCode;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithFileUploads};

/**
 * Entrega da ADS do fiscal no encerramento da Fiscalização (docs/ads/COMPONENTES_ADS.md): a planilha é lida na hora (só a
 * aba "ADS", ~0,1 s), conferida contra o informe e só então guardada; recusa mostra o código D{UF}-600…. Quando a parceira
 * reenvia a ADS depois da entrega, o fiscal decide: ADS nova ou "Vale a mesma" (com justificativa).
 */
class AdsDelivery extends Component
{
    use ShowsErrorAlert;
    use WithFileUploads;

    public int $productionId;

    public int $workReportId;

    public $file = null;

    public string $keepReason = '';

    public bool $showKeep = false;

    protected function rules(): array
    {
        return [
            'file' => 'required|file|mimes:xlsx,xlsm|max:30720',
        ];
    }

    protected $messages = [
        'file.required' => 'Escolha a planilha da ADS.',
        'file.mimes'    => 'A ADS tem de ser a planilha do Excel (.xlsx ou .xlsm).',
        'file.max'      => 'A planilha passa de 30 MB.',
    ];

    public function mount(int $productionId, int $workReportId): void
    {
        $this->productionId = $productionId;
        $this->workReportId = $workReportId;
    }

    public function updatedFile(): void
    {
        $this->validateOnly('file');
    }

    public function deliver(AdsExtractionService $service, FileUploadService $uploads): void
    {
        $this->validate();

        $workReport = $this->workReport();
        $production = Production::with('Note')->findOrFail($this->productionId);

        try {
            DB::transaction(function () use ($service, $uploads, $workReport, $production) {
                // Lê e confere a partir do arquivo enviado; só guarda o arquivo se a ADS for aceita.
                $extraction = $service->extractFromPath($workReport, $this->file->getRealPath(), AdsExtraction::SOURCE_FISCAL, auth()->user(), null, AdsExtraction::CHANNEL_DELIVERY);

                if (!$extraction->wasRecentlyCreated) {
                    return;
                }

                $note  = $production->Note;
                $base  = 'ADS_FISCAL_' . $note->note;
                $count = AdsExtraction::query()->where('note_id', $note->id)->where('source', AdsExtraction::SOURCE_FISCAL)->count();
                $file  = $uploads->create(
                    $this->file,
                    $note,
                    '/arquivos/ADS_FISCAL/',
                    $base . '_N' . str_pad((string) $count, 3, '0', STR_PAD_LEFT),
                    strtolower($this->file->getClientOriginalExtension()),
                    ['service_id' => $production->service_id]
                );

                $production->morphFiles()->syncWithoutDetaching([$file->id]);
                $extraction->update(['file_id' => $file->id]);
            });
        } catch (AdsComponentsException $e) {
            $this->errorAlert($e->userMessage(['work_report' => $workReport->id]), 'ADS recusada');

            return;
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível entregar a ADS', ErrorCode::ServiceUnexpected, ['work_report' => $workReport->id]);

            return;
        }

        $this->reset('file', 'showKeep', 'keepReason');
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'ADS entregue e lida', 'timer' => 1500]);
        $this->emitUp('adsDeliveryChanged');
    }

    public function keep(AdsExtractionService $service): void
    {
        $this->resetErrorBag('keepReason');

        try {
            $service->keepFiscal($this->workReport(), $this->keepReason, auth()->user());
        } catch (AdsComponentsException $e) {
            $this->addError('keepReason', $e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível registrar', ErrorCode::ServiceUnexpected, ['work_report' => $this->workReportId]);

            return;
        }

        $this->reset('showKeep', 'keepReason');
        $this->emitUp('adsDeliveryChanged');
    }

    private function workReport(): WorkReport
    {
        return WorkReport::with('Note')->findOrFail($this->workReportId);
    }

    public function render(AdsExtractionService $service)
    {
        $workReport = $this->workReport();
        $partner    = $service->currentFor($workReport, AdsExtraction::SOURCE_PARTNER)?->load('File');
        $fiscal     = $service->currentFor($workReport, AdsExtraction::SOURCE_FISCAL)?->load(['File', 'ProcessedBy']);

        return view('livewire.services.supervision.forms.ads-delivery', [
            'partner' => $partner,
            'fiscal'  => $fiscal,
            'status'  => $service->fiscalStatus($workReport),
            'minKeep' => AdsExtractionService::KEEP_REASON_MIN,
        ]);
    }
}
