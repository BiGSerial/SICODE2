<?php

namespace App\Jobs\ProjectValidation;

use App\Exports\ProjectValidation\ProjectValidationExport;
use App\Models\User;
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\ProjectValidation\{ProjectValidationProfile, ProjectValidationQuery, ProjectValidationRowPresenter};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel das telas da Validação de projetos: todas as linhas dos filtros da tela (não só a página), pela mesma consulta
 * (`ProjectValidationQuery`) e com o escopo do perfil de quem pediu. O arquivo vai para o solicitante.
 *
 * `kind` = pending | control | history; `profile` = responsible | engineer; `criteria` = os critérios do componente.
 */
class ExportProjectValidationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const TITLES = [
        ProjectValidationQuery::PENDING => 'Obras a validar',
        ProjectValidationQuery::CONTROL => 'Em validacao',
        ProjectValidationQuery::HISTORY => 'Validados',
    ];

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    public function __construct(public string $kind, public string $profile, public array $criteria, public string $userId)
    {
        $this->onQueue('exports');
    }

    public function handle(ExportStorage $exports): void
    {
        $user    = User::find($this->userId);
        $profile = ProjectValidationProfile::make($this->profile);
        $kind    = isset(self::TITLES[$this->kind]) ? $this->kind : ProjectValidationQuery::PENDING;

        if (!$user || !$profile->allows($user)) {
            Log::warning('ExportProjectValidationJob negado: usuário sem o perfil da tela', ['user_id' => $this->userId, 'profile' => $this->profile]);

            return;
        }

        $filePath = null;

        try {
            $f    = ProjectValidationQuery::normalize($this->criteria, $profile);
            $rows = [];

            ProjectValidationQuery::build($kind, $profile, $user, $f)->chunk(500, function ($chunk) use (&$rows, $kind, $profile, $user) {
                foreach (ProjectValidationRowPresenter::present($chunk, $kind, false)['rows'] as $row) {
                    $rows[] = $this->line($kind, $row, $profile, $user);
                }
            });

            $fileName = now()->format('YmdHis') . "_{$this->userId}_validacao_projetos_{$kind}.xlsx";
            $filePath = 'exports/' . $fileName;
            $exports->ensureDirectory();

            $export = new ProjectValidationExport(self::TITLES[$kind], $this->headings($kind, $profile, $user), $rows, $this->audit($kind, $profile, $user, $f, count($rows)));

            if (!Excel::store($export, $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: 'A lista "' . self::TITLES[$kind] . '" da validação de projetos está pronta para download em Excel.',
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => (string) $this->userId, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportProjectValidationJob falhou', ['user_id' => $this->userId, 'kind' => $this->kind, 'error' => $e->getMessage()]);

            if ($filePath && $exports->exists($filePath)) {
                $exports->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        User::find($this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Exportação falhou',
            message: 'A geração do Excel da validação de projetos falhou após novas tentativas. Tente novamente mais tarde.',
            status: 'error',
        )));
    }

    /** @return array<int, string> */
    public function headings(string $kind, ProjectValidationProfile $profile, User $user): array
    {
        $base = ['Nota', 'Tipo', 'Ordens', 'Rubrica', 'Município', 'Empreiteira', 'Status da nota', 'Data do status'];

        return match ($kind) {
            ProjectValidationQuery::CONTROL => array_merge(
                $profile->showsValidatorColumn($user) ? ['Validador'] : [],
                $base,
                ['Dias no status', 'Assumida em', 'Dias em validação', 'Motivo do retorno', 'Retorno enviado em', 'Dias em retorno', 'Situação do retorno'],
            ),
            ProjectValidationQuery::HISTORY => array_merge($base, ['Forma', 'Validador', 'Validada em', 'Contratada em', 'Viabilizada em']),
            default                         => array_merge($base, ['Dias no status', 'Prioridade', 'Grupo', 'Nota expressa (45 dias)'], $profile->listShowsAssumed() ? ['Validador'] : []),
        };
    }

    /** @return array<int, mixed> */
    private function line(string $kind, array $row, ProjectValidationProfile $profile, User $user): array
    {
        $date = fn ($d) => $d ? $d->format('d/m/Y') : '';
        $days = fn ($d) => $d ? (int) $d->copy()->startOfDay()->diffInDays(now()->startOfDay(), true) : '';
        $base = [
            $row['note'], $row['isOv'] ? 'OV' : 'Nota', implode("\n", $row['orders']), $row['rubrica'], $row['city'],
            $row['contractor'], $row['status'], $date($row['statusAt']),
        ];

        return match ($kind) {
            ProjectValidationQuery::CONTROL => array_merge(
                $profile->showsValidatorColumn($user) ? [$row['validator']] : [],
                $base,
                [
                    $days($row['statusAt']), $date($row['assumedAt']), $days($row['assumedAt']),
                    $row['reclaim']['category'] ?? '', $date($row['reclaim']['at'] ?? null), $days($row['reclaim']['at'] ?? null),
                    $row['reclaim']['status']['label'] ?? '',
                ],
            ),
            ProjectValidationQuery::HISTORY => array_merge($base, [
                $row['tacit'] ? 'Tácita' : 'Pelo validador', $row['validator'], $date($row['approvedAt']), $date($row['hiredAt']), $date($row['returnedAt']),
            ]),
            default => array_merge($base, [
                $days($row['statusAt']), $row['priority'], $row['group'], $row['is45'] ? 'Sim' : 'Não',
            ], $profile->listShowsAssumed() ? [$row['validator'] ?? ''] : []),
        };
    }

    /** Aba "Controle Exportacao": quem pediu, quando e os critérios em texto. @return array<int, array{0: string, 1: string}> */
    private function audit(string $kind, ProjectValidationProfile $profile, User $user, array $f, int $total): array
    {
        $none   = 'Todos';
        $labels = [
            'operacao' => 'Empreiteira', 'rubrica' => 'Rubrica', 'region' => 'Região', 'regional' => 'Regional', 'city' => 'Município (código)', 'validator' => 'Validador (id)',
        ];
        $audit = [
            ['Usuário', (string) $user->name],
            ['E-mail', (string) $user->email],
            ['Gerado em', now()->format('d/m/Y H:i:s')],
            ['Tela', self::TITLES[$kind] . ' (' . $profile->label() . ')'],
            ['Total de obras', (string) $total],
            ['Tipo', ['1' => 'Nota', '2' => 'OV'][$f['type']] ?? 'Nota e OV'],
            ['Busca', $f['search'] !== '' ? $f['search'] : ($f['mass'] ? count($f['mass']) . ' notas/ordens' : '—')],
        ];

        foreach ($labels as $key => $label) {
            $audit[] = [$label, isset($f['filters'][$key]) ? implode(', ', $f['filters'][$key]) : $none];
        }

        if ($f['ids']) {
            $audit[] = ['Seleção', count($f['ids']) . ' obra(s) marcada(s) na tela'];
        }

        if ($kind === ProjectValidationQuery::PENDING && $profile->hasNoAttributionToggle()) {
            $audit[] = ['Sem atribuição', $f['noAttribution'] ? 'Sim' : 'Não'];
        }

        if ($kind === ProjectValidationQuery::CONTROL) {
            $audit[] = ['Situação do retorno', ProjectValidationQuery::SITUATIONS[$f['situation']]['label'] ?? $none];
        }

        if ($kind === ProjectValidationQuery::HISTORY) {
            $audit[] = ['Forma', ProjectValidationQuery::FORMS[$f['form']]['label'] ?? $none];
            $audit[] = ['Validada entre', ($f['from'] ? date('d/m/Y', strtotime($f['from'])) : 'início') . ' e ' . ($f['to'] ? date('d/m/Y', strtotime($f['to'])) : 'hoje')];
        }

        return $audit;
    }
}
