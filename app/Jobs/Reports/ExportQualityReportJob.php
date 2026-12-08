<?php

namespace App\Jobs\Reports;

use App\Exports\Quality\QualityReportWorkbookExport;
use App\Models\{Company, User};
use App\Notifications\SystemNotification;
use App\Services\Quality\Report\QualityReportAnalytics;
use App\Services\Reports\QualityReportExportService;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Excel do Relatório gerencial da Qualidade (docs/quality/relatorio-gerencial.md). */
class ExportQualityReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    /** @param array<string, mixed> $filters filtros do `QualityReportAnalytics` (os mesmos da tela) */
    public function __construct(public array $filters, public string $userId)
    {
        $this->onQueue('exports');
    }

    public function handle(QualityReportExportService $service, QualityReportAnalytics $analytics): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        try {
            $sheets   = $service->buildSheets($this->filters);
            $filePath = 'exports/qualidade_relatorio_' . now()->format('YmdHis') . '_' . substr(md5($this->userId), 0, 6) . '.xlsx';

            Storage::disk('local')->makeDirectory('exports');
            Excel::store(new QualityReportWorkbookExport($sheets, $this->auditRows($user, $analytics->normalize($this->filters))), $filePath, 'local');

            if (!Storage::disk('local')->exists($filePath)) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            $user?->notify(new SystemNotification(new UserNotificationData(
                title: 'Relatório da Qualidade',
                message: 'Seu Excel do relatório gerencial da Qualidade está pronto para download.',
                link: Storage::url($filePath),
                status: 'download',
            )));
        } catch (Throwable $exception) {
            Log::error('ExportQualityReportJob falhou', ['error_message' => $exception->getMessage(), 'filters' => $this->filters, 'attempt' => $this->attempts()]);

            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro ao gerar exportação',
            message: "Não foi possível gerar o Excel do relatório da Qualidade.\n" . $exception->getMessage(),
            status: 'error',
        )));
    }

    /** Aba `Controle Exportacao`: quem pediu, quando e com quais filtros. */
    private function auditRows(?User $user, array $f): array
    {
        $names = fn (array $ids, string $model) => $ids ? $model::query()->whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', ') : 'Todos';

        return [
            ['Usuário solicitante', $user?->name ?? '—'],
            ['Email', $user?->email ?? '—'],
            ['Data/Hora da solicitação', now()->format('d/m/Y H:i:s')],
            ['Tipo de exportação', 'Qualidade - Relatório gerencial'],
            ['Período', $f['from']->format('d/m/Y') . ' a ' . $f['to']->format('d/m/Y')],
            ['Ciclo', QualityReportAnalytics::CYCLE_FILTERS[$f['cycle']]],
            ['Empresas', $names($f['companies'], Company::class)],
            ['N1', $names($f['n1'], User::class)],
            ['Usuários', $names($f['users'], User::class)],
            ['Escopo', $f['scope'] === null ? 'Todas as empresas (Gestão)' : 'Empresas em que o solicitante é N1/N2'],
        ];
    }
}
