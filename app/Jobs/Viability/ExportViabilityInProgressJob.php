<?php

namespace App\Jobs\Viability;

use App\Exports\Viability\ViabilitiesInProgressExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Viability\{ViabilityWorkProfile, ViabilityWorkQuery};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Gate, Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel de "Em viabilidade" (Responsável e Engenharia), na fila `exports`. Lê a MESMA consulta da tela
 * (`ViabilityWorkQuery::inProgress`) com o mesmo perfil, busca e filtros, no escopo do usuário que pediu.
 */
class ExportViabilityInProgressJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    /** @param array{profile?: string, search?: string, multi?: array, filters?: array} $params */
    public function __construct(public array $params, public string $userId)
    {
        $this->onQueue('exports');
    }

    public function handle(ExportStorage $exports, ViabilityWorkQuery $queries): void
    {
        $user = User::find($this->userId);

        if (!$user) {
            return;
        }

        $profile = ViabilityWorkProfile::normalize((string) ($this->params['profile'] ?? ''));

        // O pedido saiu de uma tela protegida por gate; se o usuário perdeu o perfil no meio do caminho, não exporta.
        if (Gate::forUser($user)->denies(ViabilityWorkProfile::gate($profile))) {
            return;
        }

        $disk     = $exports->disk();
        $fileName = now()->format('YmdHis') . "_{$this->userId}_em_viabilidade.xlsx";
        $filePath = 'exports/' . $fileName;

        try {
            $exports->ensureDirectory();

            $query = $queries->inProgress($user, $profile, $this->params);

            if (!Excel::store(new ViabilitiesInProgressExport($query, (string) $user->name), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A lista "Em viabilidade" está pronta para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => (string) $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportViabilityInProgressJob falhou', [
                'user_id' => $this->userId,
                'params'  => $this->params,
                'attempt' => $this->attempts(),
                'error'   => $e->getMessage(),
            ]);

            if ($disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        if ($user = User::find($this->userId)) {
            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Erro na exportação',
                message: 'Não foi possível gerar o Excel de "Em viabilidade". Tente novamente mais tarde.',
                status: 'error',
            )));
        }
    }
}
