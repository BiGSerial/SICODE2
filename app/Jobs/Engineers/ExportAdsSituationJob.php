<?php

namespace App\Jobs\Engineers;

use App\Exports\Engineers\AdsSituationExport;
use App\Models\{Company, User};
use App\Notifications\SystemNotification;
use App\Services\Ads\OrderServiceCostResolver;
use App\Services\Engineers\AdsSituationService;
use App\Services\Files\ExportStorage;
use App\Support\Notifications\UserNotificationData;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel da "Situação de ADS" (Engenharia → ADS → Situação): os mesmos filtros e números da tela, com a multa prevista por informe,
 * por empreiteira e as ordens que formam a base. Ordens ainda sem custo são buscadas na base de custos antes de montar o arquivo.
 */
class ExportAdsSituationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /** @var array<string, mixed> filtros de Engineers\Ads\Status::filters() */
    public array $filters;

    public string $userId;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    public function __construct(array $filters, string $userId)
    {
        $this->filters = $filters;
        $this->userId  = $userId;
        $this->onConnection('database');
        $this->onQueue('exports');
    }

    public function handle(AdsSituationService $service, OrderServiceCostResolver $costs, ExportStorage $exports): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        if (!$user) {
            Log::warning('ExportAdsSituationJob sem usuário', ['user_id' => $this->userId]);

            return;
        }

        try {
            $report   = $service->exportReport($this->filters, $costs);
            $fileName = now()->format('YmdHis') . "_{$this->userId}_situacao_ads.xlsx";
            $filePath = 'exports/' . $fileName;
            $exports->ensureDirectory();

            if (!Excel::store(new AdsSituationExport($report, (string) $user->name, $this->controlRows($user, $report)), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $warning = $report['costs_unavailable'] ? '<br><br>A base de custos estava indisponível: parte das multas pode estar menor que a real (veja a coluna Observação).' : '';

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A Situação de ADS está pronta para download em Excel.' . $warning . '<br><br>Clique para baixar.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportAdsSituationJob falhou', ['user_id' => $this->userId, 'filters' => $this->filters, 'error' => $e->getMessage()]);

            if ($filePath && $exports->exists($filePath)) {
                $exports->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('ExportAdsSituationJob FAILED', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);

        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro na exportação',
            message: 'Não foi possível gerar o Excel da Situação de ADS. Tente novamente com um período menor ou fale com o suporte.',
            status: 'error',
        )));
    }

    /** @return array<string, string> */
    private function controlRows(User $user, array $report): array
    {
        $f       = $this->filters;
        $details = [
            'a_informar'          => 'A informar', 'no_prazo' => 'No prazo', 'vencendo' => 'Vence hoje ou amanhã',
            'vencida_sem_entrega' => 'Em atraso', 'com_entrega' => 'Entregue no prazo', 'entregue_atraso' => 'Entregue em atraso',
        ];
        $companies = Company::withTrashed()->whereIn('id', $f['companyIds'] ?? [])->orderBy('name')->pluck('name')->implode(', ');
        $date      = fn (?string $d) => $d ? Carbon::parse($d)->format('d/m/Y') : '—';

        return [
            'Usuário'                     => (string) $user->name,
            'E-mail'                      => (string) $user->email,
            'Data/hora'                   => now()->format('d/m/Y H:i:s'),
            'Tipo'                        => 'Situação de ADS',
            'Escopo'                      => ($f['statusFilter'] ?? 'atual') === 'passivo' ? 'Passivo (informes antes de 01/02/2026 sem ADS)' : 'Atual',
            'Período (vencimento da ADS)' => $date($f['date_in'] ?? null) . ' a ' . $date($f['date_out'] ?? null),
            'Situação'                    => $details[$f['detailStatusFilter'] ?? 'all'] ?? 'Todas',
            'Empreiteira'                 => $companies !== '' ? $companies : 'Todas',
            'Busca'                       => filled($f['search'] ?? null) ? (string) $f['search'] : '—',
            'Base de custos'              => $report['costs_unavailable'] ? 'Indisponível na geração (há custo pendente)' : 'Consultada',
        ];
    }
}
