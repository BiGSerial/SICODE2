<?php

namespace App\Jobs\Reports;

use App\Exports\Admin\Company\CompanyListExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Admin\Company\CompanyListQuery;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};
use Maatwebsite\Excel\Facades\Excel;

class ExportCompanyListJob implements ShouldQueue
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
        // Mesmos parâmetros da tela (App\Services\Admin\Company\CompanyListQuery): search, tab, term, filters.
        $this->params = array_merge(['search' => '', 'tab' => 'active', 'term' => '', 'filters' => []], $params);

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
            $filePath = "exports/empresas_{$stamp}.xlsx";
            $disk->makeDirectory('exports');

            $companies = (new CompanyListQuery($this->params))->query()
                ->with('parent:id,name', 'Address', 'contracts.services')
                ->withCount('toUsers')
                ->get();

            Excel::store(new CompanyListExport($companies), $filePath, 'local');

            if (!$disk->exists($filePath)) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            $requestUser->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação de empresas',
                message: 'A lista de empresas e contratos foi gerada e está pronta para download.',
                link: Storage::url($filePath),
                status: 'download',
            )));
        } catch (\Throwable $exception) {
            Log::error('ExportCompanyListJob falhou', [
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
                title: 'Exportação de empresas falhou',
                message: 'A lista de empresas não pôde ser gerada após novas tentativas. Tente novamente mais tarde.',
                status: 'error',
            )));
        }
    }
}
