<?php

namespace App\Jobs\Ads;

use App\Models\{AdsExtraction, File, User, WorkReport};
use App\Notifications\SystemNotification;
use App\Services\Ads\{AdsComponentsException, AdsExtractionService};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Throwable;

/**
 * Extrai a aba "ADS" de um arquivo já guardado (envio do informe final pela parceira, entrega do fiscal ou processamento
 * manual na Medição). Recusa de regra (código D{UF}-600…) não é refeita: avisa quem enviou com o código e a mensagem.
 */
class ExtractAdsComponentsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 300;

    public function __construct(
        public readonly int $workReportId,
        public readonly int $fileId,
        public readonly string $source,
        public readonly ?string $userId = null,
    ) {
    }

    public function handle(AdsExtractionService $service): void
    {
        $workReport = WorkReport::find($this->workReportId);
        $file       = File::find($this->fileId);

        if (!$workReport || !$file) {
            return;
        }

        $user = $this->userId ? User::find($this->userId) : null;

        try {
            $service->extract($workReport, $file, $this->source, $user, AdsExtraction::CHANNEL_AUTO);
        } catch (AdsComponentsException $e) {
            $user?->notify(new SystemNotification(new UserNotificationData(
                title: 'ADS não processada',
                message: 'Arquivo ' . $file->file_name . ' (Nota/OV ' . ($workReport->Note?->note ?? '—') . '): ' . $e->userMessage(['work_report' => $workReport->id, 'file' => $file->id]),
                status: 'error',
            )));
        }
    }

    public function failed(Throwable $e): void
    {
        $message = UnexpectedError::suffix($e, ErrorCode::ServiceUnexpected, ['job' => static::class, 'work_report' => $this->workReportId, 'file' => $this->fileId]);

        if ($this->userId) {
            User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
                title: 'ADS não processada',
                message: 'A leitura dos componentes da ADS falhou' . $message,
                status: 'error',
            )));
        }
    }
}
