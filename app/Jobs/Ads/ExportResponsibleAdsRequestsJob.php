<?php

namespace App\Jobs\Ads;

use App\Exports\Ads\AdsRequestsHistoryExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Ads\ResponsibleAdsRequestsQuery;
use App\Services\Files\ExportStorage;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Gate, Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel do histórico de "Solicitações de ADS" interno (Responsável e Engenharia): a MESMA consulta da tela
 * (ResponsibleAdsRequestsQuery::history), com busca, período e empresas da tela. O arquivo vai para o solicitante (exports.download).
 *
 * Params: search, start, end, companies[].
 */
class ExportResponsibleAdsRequestsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public array $filters;

    public string $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    public function __construct(array $filters, string $userId)
    {
        $this->filters = $filters;
        $this->userId  = $userId;
        $this->onQueue('exports');
    }

    public function handle(ResponsibleAdsRequestsQuery $query, ExportStorage $exports): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        if (!$user || !(Gate::forUser($user)->allows('responsible') || Gate::forUser($user)->allows('engineer'))) {
            Log::warning('ExportResponsibleAdsRequestsJob negado: usuário sem perfil de Responsável ou Engenharia', ['user_id' => $this->userId]);

            return;
        }

        try {
            $fileName = now()->format('YmdHis') . "_{$this->userId}_historico_solicitacoes_ads.xlsx";
            $filePath = 'exports/' . $fileName;
            $exports->ensureDirectory();

            Excel::store(new AdsRequestsHistoryExport($query->history($this->filters)), $filePath, $exports->diskName());

            if (!$exports->exists($filePath)) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'O histórico de solicitações de ADS está pronto para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportResponsibleAdsRequestsJob falhou', ['user_id' => $this->userId, 'filters' => $this->filters, 'error' => $e->getMessage()]);

            if ($filePath && $exports->exists($filePath)) {
                $exports->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel do histórico de solicitações de ADS falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }
}
