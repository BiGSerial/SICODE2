<?php

namespace App\Jobs\Services;

use App\Exports\Services\NoteAccompanyListExport;
use App\Http\Livewire\Services\Concerns\BuildsLegalNoteTags;
use App\Models\{Production, Service, User};
use App\Notifications\SystemNotification;
use App\Services\Accompany\{ActivityAccompanyProfile, NoteAccompanyQuery, NoteAccompanyRowPresenter};
use App\Services\Files\ExportStorage;
use App\Support\Notifications\UserNotificationData;
use App\Support\Ops\PrazoReal;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use Throwable;

/**
 * Excel do ACOMPANHAMENTO de Serviços "por nota" (Análises, Pré-análise, Cadastro, Incorporação, Reverso): todas as Notas/OVs da fila
 * na busca e nos filtros da tela (não só a página), com a mesma consulta (`NoteAccompanyQuery`) e os mesmos valores
 * (`NoteAccompanyRowPresenter`). Na tela algumas informações dividem a célula (nota e rubrica, pedido e material); no Excel cada uma
 * tem a sua coluna. A fila de outro usuário só sai para o superadm. O arquivo vai para quem pediu.
 *
 * Params: service_uuid, target_user_id, search, multi, rubrica, city, only_ri.
 */
class ExportNoteAccompanyListJob implements ShouldQueue
{
    use BuildsLegalNoteTags;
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

    public function handle(NoteAccompanyQuery $query, NoteAccompanyRowPresenter $presenter, ExportStorage $exports): void
    {
        $ownerId  = (string) $this->userId;
        $user     = User::find($ownerId);
        $service  = Service::where('uuid', $this->params['service_uuid'] ?? null)->first();
        $targetId = (string) ($this->params['target_user_id'] ?? $ownerId);
        $filePath = null;

        if (!$user || !$service) {
            return;
        }

        if ($targetId !== $ownerId && !$user->can('superadm')) {
            Log::warning('ExportNoteAccompanyListJob negado: fila de outro usuário sem superadm', ['user_id' => $ownerId, 'target' => $targetId]);

            return;
        }

        try {
            $profile  = ActivityAccompanyProfile::for($service->folder);
            $criteria = [
                'search'  => (string) ($this->params['search'] ?? ''),
                'multi'   => (array) ($this->params['multi'] ?? []),
                'rubrica' => (array) ($this->params['rubrica'] ?? []),
                'city'    => (array) ($this->params['city'] ?? []),
                'only_ri' => (bool) ($this->params['only_ri'] ?? false),
            ];
            $columns = $this->columns($profile);
            $now     = now();
            $rows    = [];

            $query->query($service->uuid, $targetId, $criteria, $profile)->chunk(500, function ($chunk) use (&$rows, $columns, $presenter, $profile, $now) {
                $legal = $this->buildLegalTagsByNoteIds($chunk->pluck('note_id')->all());

                foreach ($chunk as $production) {
                    /** @var Production $production */
                    $row    = $presenter->present($production, $profile, $legal[$production->note_id] ?? [], $now);
                    $rows[] = array_map(fn (array $column) => $column[1]($row, $production), $columns);
                }
            });

            $fileName = now()->format('YmdHis') . "_{$ownerId}_acompanhamento_{$service->folder}.xlsx";
            $filePath = 'exports/' . $fileName;
            $disk     = $exports->disk();
            $exports->ensureDirectory();

            $export = new NoteAccompanyListExport(
                (string) $service->service,
                array_column($columns, 0),
                $rows,
                $this->audit($user, $service, $targetId, $criteria, count($rows)),
            );

            if (!Excel::store($export, $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: "O acompanhamento de {$service->service} está pronto para download em Excel.",
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => $ownerId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportNoteAccompanyListJob falhou', ['user_id' => $this->userId, 'params' => $this->params, 'error' => $e->getMessage()]);

            if (isset($disk) && $filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('ExportNoteAccompanyListJob FAILED', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);

        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel do acompanhamento falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }

    /**
     * Colunas na ordem da tela, cada dado separado. [cabeçalho, valor]. Cabeçalho de data começa com "Data" (o estilo formata por ele).
     *
     * @param array<string, mixed> $profile
     *
     * @return array<int, array{0: string, 1: callable}>
     */
    private function columns(array $profile): array
    {
        $date  = fn ($value) => $value ? Date::dateTimeToExcel(Carbon::parse($value)) : null;
        $yesNo = fn (bool $value) => $value ? 'Sim' : 'Não';

        return array_values(array_filter([
            ['Nota/OV', fn (array $r) => $r['note']],
            ['Rubrica', fn (array $r) => $r['rubrica']],
            ['Prioridade', fn (array $r) => $yesNo($r['priority'])],
            ['Demandas jurídicas', fn (array $r) => collect($r['legal'])->map(fn (array $t) => "{$t['type_label']} ({$t['status']}, prazo {$t['due_at']})")->implode('; ') ?: null],
            ['Data de criação', fn (array $r) => $date($r['createdAt'])],
            ['Dias desde a criação', fn (array $r) => $r['createdDays']],
            ['Pedido', fn (array $r) => $r['order']],
            ['Material', fn (array $r) => $r['material']],
            ['Município', fn (array $r) => $r['city']],
            ['Zona', fn (array $r) => $r['zone']],
            $profile['group2'] ? ['Grupo 2', fn (array $r) => $r['group2']] : null,
            ['Data de atribuição', fn (array $r) => $date($r['attAt'])],
            ['Dias atribuído', fn (array $r) => $r['attDays']],
            ['Data de vencimento (prazo real)', fn (array $r) => $date(PrazoReal::dueDate($r['prazoLeft']))],
            ['Dias para vencer', fn (array $r) => $r['prazoLeft']],
            ['Situação do prazo', fn (array $r) => match (true) {
                $r['prazoLeft'] === null => 'Sem prazo',
                $r['prazoLeft'] < 0      => 'Vencido',
                default                  => 'No prazo',
            }],
            $profile['pauseColumn'] ? ['Em pausa há', fn (array $r) => $r['pausedFor']] : null,
            ['Status', fn (array $r) => $r['statusLabel']],
            ['Bloqueada', fn (array $r) => $yesNo($r['block'])],
        ]));
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function audit(User $user, Service $service, string $targetId, array $criteria, int $total): array
    {
        return [
            ['Usuário', (string) $user->name],
            ['E-mail', (string) $user->email],
            ['Gerado em', now()->format('d/m/Y H:i:s')],
            ['Tipo', 'Acompanhamento de ' . $service->service . ' (Serviços)'],
            ['Fila de', (string) (User::whereKey($targetId)->value('name') ?? $targetId)],
            ['Total de Notas/OVs', (string) $total],
            ['Busca', $criteria['search'] !== '' ? $criteria['search'] : ($criteria['multi'] ? count($criteria['multi']) . ' notas/pedidos' : '—')],
            ['Rubrica', $criteria['rubrica'] ? implode(', ', $criteria['rubrica']) : 'Todas'],
            ['Município', $criteria['city'] ? implode(', ', $criteria['city']) : 'Todos'],
        ];
    }
}
