<?php

namespace App\Jobs\Reports;

use App\Exports\Reports\UserListExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Users\UserListQuery;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};
use Maatwebsite\Excel\Facades\Excel;

class ExportUserListJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var array<string,mixed> */
    public array $params;

    public string $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    public function __construct(array $params, string $userId)
    {
        $this->onQueue('exports');
        // Mesmos parâmetros da tela (App\Services\Users\UserListQuery): search, tab, filters, bulk.
        $this->params = array_merge(['search' => '', 'tab' => 'active', 'filters' => [], 'bulk' => []], $params);

        $this->userId = $userId;
    }

    public function handle(): void
    {
        $requestUser = User::find($this->userId);
        $filePath    = null;
        $disk        = Storage::disk('local');

        if (!$requestUser) {
            return;
        }

        try {
            $stamp    = now()->format('YmdHis');
            $filePath = "exports/user_list_{$stamp}.xlsx";
            $disk->makeDirectory('exports');

            $users = (new UserListQuery($requestUser, $this->params))->query()
                ->with('Company', 'Watchdog', 'ToServices.Service')
                ->get();

            Excel::store(new UserListExport($users), $filePath, 'local');

            if (!$disk->exists($filePath)) {
                throw new \RuntimeException('Arquivo nao foi gerado.');
            }

            $requestUser->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação de usuários',
                message: 'A lista de usuários foi gerada e está pronta para download.',
                link: Storage::url($filePath),
                status: 'download',
            )));
        } catch (\Throwable $exception) {
            Log::error('ExportUserListJob falhou', [
                'error_message' => $exception->getMessage(),
                'trace'         => $exception->getTraceAsString(),
                'params'        => $this->params,
                'attempt'       => $this->attempts(),
            ]);

            if ($filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $exception;
        }
    }

    public function failed(\Throwable $exception): void
    {
        if ($user = User::find($this->userId)) {
            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação de usuários falhou',
                message: 'A lista de usuários não pôde ser gerada após novas tentativas. Tente novamente mais tarde.',
                status: 'error',
            )));
        }
    }

}
