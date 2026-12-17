<?php

namespace App\Jobs\Files;

use App\Models\{FileDownloadBatch, User};
use App\Models\Payment\PaymentLetter;
use App\Notifications\SystemNotification;
use App\Services\Payment\Letters\PaymentLetterService;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage, URL};
use Illuminate\Support\Str;
use ZipArchive;

/**
 * ZIP das cartas de pagamento assinadas (Engenharia → Cartas de pagamento; docs/pagamento/CARTA_DE_PAGAMENTO.md).
 * Usa o mesmo lote de download dos arquivos (`file_download_batches`, `file_ids` = ids das cartas) e a mesma rota assinada.
 * Cada carta é conferida pelo SHA-256 antes de entrar; carta alterada não entra e fica listada no aviso.
 */
class GeneratePaymentLetterZipJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $timeout = 3600;

    public int $tries = 2;

    public function __construct(public int $batchId)
    {
        $this->onQueue('exports');
    }

    public function handle(PaymentLetterService $letters): void
    {
        $batch   = FileDownloadBatch::findOrFail($this->batchId);
        $zipPath = null;
        $temps   = [];
        $zip     = null;

        try {
            $batch->update(['status' => 'processing']);

            $disk = Storage::disk('local');
            $disk->makeDirectory('downloads/batches');
            $zipPath = 'downloads/batches/' . Str::uuid() . '.zip';
            $zip     = new ZipArchive();

            if ($zip->open($disk->path($zipPath), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new \RuntimeException('Não foi possível criar o arquivo ZIP.');
            }

            $used    = [];
            $added   = 0;
            $skipped = [];

            $rows = PaymentLetter::query()->with('Note:id,note')->whereIn('id', $batch->file_ids ?? [])->orderBy('id')->get();

            foreach ($rows as $letter) {
                if (!$letters->engineerCanDownload($letter)) {
                    continue;
                }

                $local = $letters->temporaryLocalCopy($letter);

                if ($local) {
                    $temps[] = $local;
                }

                try {
                    $letters->assertIntegrity($letter, $local);
                } catch (\Throwable) {
                    $skipped[] = $letter->Note?->note ?? (string) $letter->id;

                    continue;
                }

                // Pasta por nota; o nome já é o original com a versão.
                $name = ($letter->Note?->note ?: 'sem-nota') . '/' . $letters->downloadName($letter);

                for ($i = 2; in_array($name, $used, true); $i++) {
                    $name = ($letter->Note?->note ?: 'sem-nota') . '/' . pathinfo($letters->downloadName($letter), PATHINFO_FILENAME) . "-{$i}." . ($letter->extension ?: 'pdf');
                }

                $used[] = $name;
                $zip->addFile($local, $name);
                $added++;
            }

            $zip->close();
            $zip = null;

            if ($added === 0) {
                throw new \RuntimeException('Nenhuma carta assinada disponível para compactar.');
            }

            $expiresAt = now()->addHours((int) config('filesystems.download_batch_ttl_hours', 24));

            $batch->update([
                'status'        => 'ready',
                'disk'          => 'local',
                'path'          => $zipPath,
                'download_name' => 'cartas-de-pagamento-' . now()->format('Ymd-His') . '.zip',
                'expires_at'    => $expiresAt,
                'completed_at'  => now(),
                'error_message' => $skipped ? 'Não conferem com a assinatura: ' . implode(', ', $skipped) : null,
            ]);

            User::find($batch->user_id)?->notify(new SystemNotification(new UserNotificationData(
                title: 'Cartas de pagamento prontas',
                message: "{$added} carta(s) compactada(s)." . ($skipped ? ' Ficaram de fora, por não conferirem com a assinatura: ' . implode(', ', $skipped) . '.' : '') . " O link expira em {$expiresAt->format('d/m/Y H:i')}.",
                link: URL::temporarySignedRoute('files.batch.download', $expiresAt, ['batch' => $batch->id]),
                status: 'download',
                actionLabel: 'Baixar ZIP',
            )));
        } catch (\Throwable $exception) {
            if ($zip instanceof ZipArchive) {
                @$zip->close();
            }

            if ($zipPath) {
                Storage::disk('local')->delete($zipPath);
            }

            $batch->update(['status' => 'failed', 'error_message' => Str::limit($exception->getMessage(), 1000)]);
            Log::error('GeneratePaymentLetterZipJob falhou', ['batch_id' => $this->batchId, 'error' => $exception->getMessage()]);

            User::find($batch->user_id)?->notify(new SystemNotification(new UserNotificationData(
                title: 'Cartas de pagamento não compactadas',
                message: 'Não foi possível montar o ZIP das cartas: ' . Str::limit($exception->getMessage(), 200),
                status: 'error',
            )));
        } finally {
            foreach ($temps as $temp) {
                if (is_file($temp)) {
                    @unlink($temp);
                }
            }
        }
    }
}
