<?php

namespace App\Jobs\Reports;

use App\Exports\Reports\GeneralSicodeReportExport;
use App\Models\{Company, User};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Reports\GeneralSicodeReportService;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel do Relatório geral SICODE: os mesmos números da tela (GeneralSicodeReportService), com a aba "Controle Exportacao".
 * Só gera para quem tem a permissão `management`; o arquivo vai para o solicitante.
 */
class ExportGeneralSicodeReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var array<string,mixed> */
    public array $filters;

    public string $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    public function __construct(array $filters, string $userId)
    {
        $this->onConnection('database');
        $this->onQueue('exports');
        $this->filters = $filters;
        $this->userId  = $userId;
    }

    public function handle(GeneralSicodeReportService $service, ExportStorage $exports): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        if (!$user || !$user->can('management')) {
            Log::warning('ExportGeneralSicodeReportJob negado: usuário sem permissão de gerência', ['user_id' => $this->userId]);

            return;
        }

        try {
            $report   = $service->report($this->filters);
            $fileName = now()->format('YmdHis') . "_{$this->userId}_relatorio_geral_sicode.xlsx";
            $filePath = 'exports/' . $fileName;
            $disk     = $exports->disk();
            $company  = !empty($this->filters['company_id']) ? Company::withTrashed()->whereKey($this->filters['company_id'])->value('name') : null;

            $auditRows = [
                ['Usuário solicitante', $user->name],
                ['Email', $user->email],
                ['Data/Hora da solicitação', now()->format('d/m/Y H:i:s')],
                ['Tipo de exportação', 'Relatório geral SICODE'],
                ['Aplicação origem', $report['application'] ?? config('app.name', 'SICODE')],
                ['Período', ($this->filters['date_from'] ?? '—') . ' a ' . ($this->filters['date_to'] ?? '—')],
                ['Empresa parceira', $company ?? 'Todas as empresas'],
            ];

            $exports->ensureDirectory();

            if (!Excel::store(new GeneralSicodeReportExport($report, $this->filters, $auditRows), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'O Relatório geral SICODE está pronto para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $exception) {
            Log::error('ExportGeneralSicodeReportJob falhou', [
                'error_message' => $exception->getMessage(),
                'filters'       => $this->filters,
                'attempt'       => $this->attempts(),
            ]);

            if (isset($disk) && $filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Relatório geral SICODE falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }
}
