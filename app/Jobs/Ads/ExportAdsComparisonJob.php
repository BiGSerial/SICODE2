<?php

namespace App\Jobs\Ads;

use App\Exports\Ads\AdsComparisonExport;
use App\Models\{AdsExtraction, User};
use App\Notifications\SystemNotification;
use App\Services\Ads\AdsComparisonService;
use App\Services\Files\ExportStorage;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Excel da comparação da ADS (parceira × fiscal) pedido na Medição; avisa quem pediu com o link (docs/ads/COMPONENTES_ADS.md). */
class ExportAdsComparisonJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 600;

    public function __construct(public readonly ?int $partnerExtractionId, public readonly int $fiscalExtractionId, public readonly string $userId)
    {
        $this->onConnection('database');
        $this->onQueue('exports');
    }

    public function handle(AdsComparisonService $comparisons, ExportStorage $exports): void
    {
        $user    = User::find($this->userId);
        $partner = $this->partnerExtractionId ? AdsExtraction::with(['File', 'WorkReport.Note'])->find($this->partnerExtractionId) : null;
        $fiscal  = AdsExtraction::with(['File', 'WorkReport.Note'])->find($this->fiscalExtractionId);

        // Sem a da parceira = tácita: o Excel traz só a ADS do fiscal.
        if (!$user || !$fiscal || ($this->partnerExtractionId && (!$partner || $partner->work_report_id !== $fiscal->work_report_id))) {
            return;
        }

        $note     = (string) ($fiscal->WorkReport?->Note?->note ?? $fiscal->note_id);
        $fileName = now()->format('YmdHis') . '_' . $user->id . '_comparacao_ads_' . preg_replace('/\W+/', '', $note) . '.xlsx';
        $filePath = 'exports/' . $fileName;
        $disk     = $exports->disk();

        try {
            $exports->ensureDirectory();

            $diff    = $comparisons->diff($partner, $fiscal);
            $control = [
                'Solicitado por'     => (string) $user->name,
                'Gerado em'          => now()->format('d/m/Y H:i'),
                'Nota/OV'            => $note,
                'Informe'            => '#' . $fiscal->work_report_id,
                'ADS da parceira'    => $partner ? ($partner->File?->file_name ?? '—') . ' (versão ' . $partner->version . ($partner->is_current ? ', atual' : ', anterior') . ')' : 'Tácita: sem ADS da parceira',
                'ADS do fiscal'      => ($fiscal->File?->file_name ?? '—') . ' (versão ' . $fiscal->version . ($fiscal->is_current ? ', atual' : ', anterior') . ')',
                'Total parceira'     => 'R$ ' . number_format($diff['totals']['partner_total'], 2, ',', '.'),
                'Total fiscal'       => 'R$ ' . number_format($diff['totals']['fiscal_total'], 2, ',', '.'),
                'Linhas divergentes' => (string) $diff['totals']['divergent'],
            ];

            if (!Excel::store(new AdsComparisonExport($diff, $control, (string) $user->name), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A comparação da ADS da Nota/OV ' . $note . ' está pronta para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => (string) $user->id, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportAdsComparisonJob falhou', ['user_id' => $this->userId, 'partner' => $this->partnerExtractionId, 'fiscal' => $this->fiscalExtractionId, 'error' => $e->getMessage()]);

            if ($disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro na exportação',
            message: 'Não foi possível gerar o Excel da comparação da ADS. Tente novamente mais tarde.',
            status: 'error',
        )));
    }
}
