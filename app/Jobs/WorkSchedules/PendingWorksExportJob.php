<?php

namespace App\Jobs\WorkSchedules;

use App\Exports\WorkSchedules\PendingWorksExport;
use App\Models\{City, Company, User};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\WorkSchedules\{PendingWorkRowPresenter, PendingWorksQuery};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Excel da caixa "Sem programação": todas as obras dos filtros da tela (não só a página), no recorte de quem pediu.
 * O arquivo vai para o solicitante.
 *
 * Params: os critérios do componente (search, type, deadline, filters).
 */
class PendingWorksExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public array $params;

    public string|int $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    public function __construct(array $params, string|int $userId)
    {
        $this->params = $params;
        $this->userId = $userId;
        $this->onConnection('database');
        $this->onQueue('exports');
    }

    public function handle(PendingWorksQuery $query, PendingWorkRowPresenter $presenter, ExportStorage $exports): void
    {
        $ownerId  = (string) $this->userId;
        $user     = User::find($ownerId);
        $filePath = null;

        if (!$user || !$user->can('work_schedule.view')) {
            Log::warning('PendingWorksExportJob negado: usuário sem acesso à Programação', ['user_id' => $ownerId]);

            return;
        }

        try {
            $criteria = $query->normalize($this->params);
            $rows     = [];

            $query->query($user, $criteria)->chunk(500, function ($works) use (&$rows, $presenter): void {
                foreach ($presenter->page($works) as $row) {
                    $rows[] = $this->row($row);
                }
            });

            $fileName = now()->format('YmdHis') . "_{$ownerId}_obras_sem_programacao.xlsx";
            $filePath = 'exports/' . $fileName;
            $disk     = $exports->disk();
            $exports->ensureDirectory();

            if (!Excel::store(new PendingWorksExport($rows, $this->audit($user, $criteria, count($rows))), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A lista de obras sem programação está pronta para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $ownerId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('PendingWorksExportJob falhou', ['user_id' => $this->userId, 'params' => $this->params, 'error' => $e->getMessage()]);

            if (isset($disk) && $filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('PendingWorksExportJob FAILED', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);

        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel de obras sem programação falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }

    /**
     * @param array<string, mixed> $row linha de PendingWorkRowPresenter
     *
     * @return array<int, mixed>
     */
    private function row(array $row): array
    {
        $excel = fn ($date) => $date ? Date::dateTimeToExcel($date) : null;

        return [
            $row['note'],
            $row['type'],
            implode(', ', $row['orders']),
            implode(', ', $row['peps']),
            $row['company'],
            $row['city'],
            $row['base'],
            $row['region'],
            $row['rubrica'],
            $excel($row['plannedFrom']?->copy()->startOfDay()),
            $excel($row['plannedTo']?->copy()->startOfDay()),
            $row['daysLeft'],
            $excel($row['dueAt']),
            implode(', ', $row['programmers']),
            implode(', ', $row['responsibles']),
            $row['sending']['label'],
            $excel($row['sentAt']?->copy()->startOfDay()),
            $excel($row['sending']['date']?->copy()->startOfDay()),
            $row['sending']['deadline']['label'] ?? null,
        ];
    }

    /**
     * @param array{search: string, type: string, deadline: string, sending: string, filters: array<string, array<int, string>>} $criteria
     *
     * @return array<int, array{0: string, 1: string}>
     */
    private function audit(User $user, array $criteria, int $total): array
    {
        $lines = [
            ['Usuário', (string) $user->name],
            ['E-mail', (string) $user->email],
            ['Gerado em', now()->format('d/m/Y H:i:s')],
            ['Tipo', 'Obras sem programação'],
            ['Total', $total . ($total === 1 ? ' obra' : ' obras')],
            ['Busca', $criteria['search'] !== '' ? '"' . $criteria['search'] . '"' : '—'],
            ['Tipo de obra', PendingWorksQuery::TYPES[$criteria['type']]],
            ['Fim da operação 20', PendingWorksQuery::DEADLINES[$criteria['deadline']]],
            ['Envio à parceira', PendingWorksQuery::SENDINGS[$criteria['sending']]],
        ];

        foreach (PendingWorksQuery::FILTERS as $key => $label) {
            $values  = $criteria['filters'][$key] ?? [];
            $lines[] = [$label, $values ? implode(', ', $this->filterLabels($key, $values)) : 'Todos'];
        }

        return $lines;
    }

    /**
     * Nomes do que foi filtrado, no lugar dos códigos.
     *
     * @param array<int, string> $values
     *
     * @return array<int, string>
     */
    private function filterLabels(string $key, array $values): array
    {
        $names = match ($key) {
            'company' => Company::withTrashed()->whereIn('id', $values)->pluck('name', 'id'),
            'city'    => City::query()->whereIn('rdMunicipio', $values)->pluck('municipio', 'rdMunicipio'),
            'programmer', 'responsible' => User::withTrashed()->whereIn('id', $values)->pluck('name', 'id'),
            default => collect(),
        };

        return array_map(fn (string $value) => (string) ($names[$value] ?? $value), $values);
    }
}
