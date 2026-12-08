<?php

namespace App\Jobs\Reports;

use App\Exports\Reports\OvStatus\OvStatusAgingExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Reports\OvStatus\OvStatusAgingAnalytics as Data;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel do "Status das OVs" (gerência): mapa, faixas e a lista da seleção da tela (sem seleção, todo o panorama, até o limite).
 * Só gera para quem tem a permissão `management`; o arquivo vai para o solicitante.
 */
class OvStatusAgingExportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    /**
     * @param  array<string,mixed>  $filters    OvStatusAgingAnalytics::normalize()
     * @param  array<string,mixed>  $selection  status, bucket, zone, search
     */
    public function __construct(public array $filters, public array $selection, public string $userId)
    {
        $this->onConnection('database');
        $this->onQueue('exports');
    }

    public function handle(Data $analytics, ExportStorage $exports): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        if (!$user || !$user->can('management')) {
            Log::warning('OvStatusAgingExportJob negado: usuário sem permissão de gerência', ['user_id' => $this->userId]);

            return;
        }

        try {
            $report = $analytics->report($this->filters);
            $label  = $analytics->selectionLabel($this->selection);
            $detail = $analytics->detailAll($this->filters, $this->selection);

            $fileName = now()->format('YmdHis') . "_{$this->userId}_status_ovs.xlsx";
            $filePath = 'exports/' . $fileName;
            $disk     = $exports->disk();
            $exports->ensureDirectory();

            if (!Excel::store(new OvStatusAgingExport($report, $detail, $label, (string) $user->name, $this->controlRows($user, $report, $label)), $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'O Excel do Status das OVs está pronto para download.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('OvStatusAgingExportJob falhou', ['user_id' => $this->userId, 'filters' => $this->filters, 'selection' => $this->selection, 'error' => $e->getMessage()]);

            if (isset($disk) && $filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('OvStatusAgingExportJob FAILED', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);

        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel do Status das OVs falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }

    /** @return array<string,string> aba "Controle Exportacao": quem pediu, quando e os filtros em texto */
    private function controlRows(User $user, array $report, string $label): array
    {
        $f = $report['filters'];
        $r = $report['rules'];

        return [
            'Usuário'         => (string) $user->name,
            'E-mail'          => (string) $user->email,
            'Data/hora'       => now()->format('d/m/Y H:i:s'),
            'Tipo'            => 'Status das OVs',
            'Universo'        => 'OVs (tipo 2) fora dos status ' . implode(' e ', $r['excluded_statuses']) . ', situação de agora',
            'Rubricas'        => $f['regulated'] ? 'Só prazo regulatório (sem ' . implode(', ', $r['unregulated_rubrics']) . ')' : 'Todas',
            'Status'          => $f['statuses'] ? implode(', ', $f['statuses']) : 'Todos',
            'Rubrica'         => $f['rubrics'] ? implode(', ', $f['rubrics']) : 'Todas',
            'Lista (aba OVs)' => $label,
            'Cálculo'         => 'Dias corridos desde notes.dt_status. Status ' . implode(' e ', $r['fast_statuses']) . ': atenção ≥ ' . $r['fast']['warn'] . ', agarrada ≥ ' . $r['fast']['danger'] . '; demais: atenção ≥ ' . $r['default']['warn'] . ', agarrada ≥ ' . $r['default']['danger'],
        ];
    }
}
