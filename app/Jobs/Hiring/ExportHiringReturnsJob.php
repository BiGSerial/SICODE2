<?php

namespace App\Jobs\Hiring;

use App\Exports\Viability\ViabilityReviewListExport;
use App\Models\{Service, User};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Hiring\{HiringReturnQuery, HiringReturnRowPresenter};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnRef;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel de "Aguardando retorno interno" da Contratação, com a mesma consulta da tela (`HiringReturnQuery`) e a aba
 * "Controle Exportacao" (quem pediu, quando e com quais critérios).
 */
class ExportHiringReturnsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const TITLE = 'Contratação - retorno interno';

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    /** @param array<string, mixed> $criteria */
    public function __construct(public array $criteria, public string|int $userId)
    {
        $this->onConnection('database');
        $this->onQueue('exports');
    }

    public function handle(ExportStorage $exports): void
    {
        $user     = User::find((string) $this->userId);
        $filePath = null;

        if (!$user) {
            Log::warning('ExportHiringReturnsJob sem usuário', ['user_id' => $this->userId]);

            return;
        }

        try {
            $waitings = app(HiringReturnQuery::class)->query($this->criteria)->with(HiringReturnQuery::relations())->get();
            $rows     = HiringReturnRowPresenter::rows($waitings)->map(fn (array $row) => $this->line($row))->all();

            $fileName = now()->format('YmdHis') . '_' . $user->id . '_contratacao_retorno_interno.xlsx';
            $filePath = 'exports/' . $fileName;
            $disk     = $exports->disk();
            $exports->ensureDirectory();

            $export = new ViabilityReviewListExport(self::TITLE, $this->headings(), $rows, $this->audit($user, count($rows)), (string) $user->name);

            if (!Excel::store($export, $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A lista "Aguardando retorno interno" da Contratação está pronta para download em Excel.<br><br>Clique para baixar.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => (string) $user->id, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportHiringReturnsJob falhou', ['user_id' => $this->userId, 'error' => $e->getMessage()]);

            if (isset($disk) && $filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('ExportHiringReturnsJob FAILED', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);

        User::find((string) $this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro na exportação',
            message: 'Não foi possível gerar o Excel de "Aguardando retorno interno". Tente novamente ou fale com o suporte.',
            status: 'error',
        )));
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return ['Nota/OV', 'Ordens', 'Centro de trabalho', 'Enviado por', 'Serviço', 'Categoria', 'Rubrica', 'Município',
            'Enviado em', 'Em atividade', 'Situação', 'Responsável', 'Resolvido em', 'Última mensagem', 'Prazo do RI', 'RI'];
    }

    /** @param array<string, mixed> $row */
    public function line(array $row): array
    {
        return [
            (string) $row['note'],
            implode(', ', $row['orders']),
            implode(', ', $row['centers']),
            $row['requester'],
            $row['service'],
            $row['category'],
            $row['rubrica'],
            $row['city'],
            $row['sentAt']?->format('d/m/Y H:i'),
            $row['activeFor'],
            $row['status'],
            $row['responsible'],
            $row['resolvedAt']?->format('d/m/Y H:i'),
            app(InternalReturnQuery::class)->conversation(InternalReturnRef::of($row['ri']))->where('fromThisReturn', true)->last()?->message,
            $row['dueAt']?->format('d/m/Y H:i'),
            $row['ri'],
        ];
    }

    /** @return array<string, string> */
    private function audit(User $user, int $count): array
    {
        $c       = $this->criteria;
        $filters = (array) ($c['filters'] ?? []);
        $labels  = ['service' => 'Serviço', 'center' => 'Centro de trabalho', 'rubrica' => 'Rubrica', 'region' => 'Região', 'regional' => 'Regional', 'city' => 'Município'];
        $rows    = [
            'Usuário'   => (string) $user->name,
            'E-mail'    => (string) $user->email,
            'Data/hora' => now()->format('d/m/Y H:i:s'),
            'Tela'      => 'Contratação → Aguardando retorno interno',
            'Recorte'   => !empty($c['ids']) ? 'Linhas marcadas (' . count((array) $c['ids']) . ')' : 'Lista com os filtros abaixo',
            'Busca'     => trim((string) ($c['search'] ?? '')) ?: (!empty($c['multi']) ? implode(', ', (array) $c['multi']) : '—'),
            'Tipo'      => ['1' => 'Nota', '2' => 'OV'][(string) ($c['typeNote'] ?? '')] ?? 'Nota e OV',
            'Situação'  => HiringReturnQuery::STATES[(string) ($c['state'] ?? '')] ?? 'Todas',
        ];

        foreach ($labels as $key => $label) {
            $values = array_values(array_map('strval', (array) ($filters[$key] ?? [])));

            if ($key === 'service' && $values) {
                $values = Service::whereIn('uuid', $values)->orderBy('service')->pluck('service')->all();
            }

            $rows[$label] = $values ? implode(', ', $values) : 'Todos';
        }

        $rows['Registros'] = (string) $count;

        return $rows;
    }
}
