<?php

namespace App\Jobs\Hiring;

use App\Exports\Hiring\HiringListWorkbook;
use App\Models\{Order, User};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Hiring\HiringListQuery;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel da "Lista de Contratação" (`construction.main`), na fila `exports`. Lê a MESMA consulta da tela
 * (`HiringListQuery`) com a busca, o tipo e os filtros do momento; com obras marcadas, só elas (dentro do recorte).
 * Uma linha por ordem aberta (fora de ENTE/ENCE), como o download direto antigo.
 */
class ExportHiringListJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const TITLE = 'Lista de Contratação';

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 1200;

    /** @param array{search?: string, multi?: array, allCenters?: bool, filters?: array, typeNote?: string, ids?: array} $criteria */
    public function __construct(public array $criteria, public string|int $userId)
    {
        $this->onQueue('exports');
    }

    /** Ordens da exportação (também usado nos testes). */
    public static function ordersQuery(array $criteria): Builder
    {
        $notes = app(HiringListQuery::class)->base($criteria)->select('notes.id');
        $ids   = HiringListQuery::cleanIds((array) ($criteria['ids'] ?? []));

        if ($ids) {
            $notes->whereIn('notes.id', $ids);
        }

        return Order::query()
            ->where('statusSist', 'not like', 'ENTE%')
            ->where('statusSist', 'not like', 'ENCE%')
            ->whereIn('note_id', $notes)
            ->with(['note.Viabilities', 'note.Waitings', 'Operations']) // `note` minúsculo: é como o HiringListExport lê
            ->orderBy('note_id')
            ->orderBy('ordem');
    }

    public function handle(ExportStorage $exports): void
    {
        $user = User::find((string) $this->userId);

        if (!$user) {
            Log::warning('ExportHiringListJob sem usuário', ['user_id' => $this->userId]);

            return;
        }

        $fileName = now()->format('YmdHis') . '_' . $user->id . '_lista_contratacao.xlsx';
        $filePath = 'exports/' . $fileName;
        $disk     = $exports->disk();

        try {
            $exports->ensureDirectory();

            $orders = self::ordersQuery($this->criteria);
            $export = new HiringListWorkbook($orders, $this->audit($user, (clone $orders)->count()));

            if (!Excel::store($export, $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A "Lista de Contratação" está pronta para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => (string) $user->id, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportHiringListJob falhou', ['user_id' => $this->userId, 'criteria' => $this->criteria, 'error' => $e->getMessage()]);

            if ($disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find((string) $this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro na exportação',
            message: 'Não foi possível gerar o Excel da "Lista de Contratação". Tente novamente mais tarde.',
            status: 'error',
        )));
    }

    /** Aba "Controle Exportacao". @return array<int, array{0: string, 1: string}> */
    private function audit(User $user, int $orders): array
    {
        $c       = $this->criteria;
        $filters = (array) ($c['filters'] ?? []);
        $labels  = ['company' => 'Empreiteira (centro)', 'rubrica' => 'Rubrica', 'region' => 'Região', 'regional' => 'Regional', 'city' => 'Município (código)'];
        $multi   = (array) ($c['multi'] ?? []);
        $ids     = (array) ($c['ids'] ?? []);

        $audit = [
            ['Usuário', (string) $user->name],
            ['E-mail', (string) $user->email],
            ['Gerado em', now()->format('d/m/Y H:i:s')],
            ['Tela', self::TITLE],
            ['Total de ordens', (string) $orders],
            ['Tipo', ['1' => 'Nota', '2' => 'OV'][(string) ($c['typeNote'] ?? '')] ?? 'Nota e OV'],
            ['Busca', trim((string) ($c['search'] ?? '')) !== '' ? (string) $c['search'] : ($multi ? count($multi) . ' notas/ordens' : '—')],
            ['Todos os centros', !empty($c['allCenters']) ? 'Sim' : 'Não'],
        ];

        foreach ($labels as $key => $label) {
            $audit[] = [$label, !empty($filters[$key]) ? implode(', ', (array) $filters[$key]) : 'Todos'];
        }

        if ($ids) {
            $audit[] = ['Seleção', count($ids) . ' obra(s) marcada(s) na tela'];
        }

        return $audit;
    }
}
