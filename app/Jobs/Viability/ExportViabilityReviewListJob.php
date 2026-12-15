<?php

namespace App\Jobs\Viability;

use App\Exports\Viability\ViabilityReviewListExport;
use App\Models\{Company, User, Viability};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Partner\ViabilityListRowPresenter as Row;
use App\Services\Viability\{ViabilityReviewProfile, ViabilityReviewQuery};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, URL};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/**
 * Excel das telas "Avaliação de justificativas" e "Retorno interno" da viabilidade (Responsável e Engenharia), com a
 * mesma consulta da tela (`ViabilityReviewQuery`): busca e filtros vêm dos parâmetros; o escopo de visibilidade é
 * reaplicado a partir do usuário que pediu, nunca vem dos parâmetros.
 */
class ExportViabilityReviewListJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public const JUSTIFICATIONS = 'justifications';

    public const INTERN_RETURNS = 'intern_returns';

    public $tries = 2;

    public $backoff = [30, 120];

    public int $timeout = 900;

    /**
     * @param array<string, array<int, string>> $filters
     */
    public function __construct(
        public string $list,
        public string $profile,
        public string $search,
        public array $filters,
        public string|int $userId,
    ) {
        $this->onConnection('database');
        $this->onQueue('exports');
    }

    public function handle(ExportStorage $exports): void
    {
        $user     = User::find((string) $this->userId);
        $filePath = null;

        if (!$user) {
            Log::warning('ExportViabilityReviewListJob sem usuário', ['user_id' => $this->userId]);

            return;
        }

        try {
            $profile = ViabilityReviewProfile::for($this->profile);
            $query   = new ViabilityReviewQuery($user, $profile, ViabilityReviewQuery::parseTerms($this->search), $this->filters);
            $title   = $this->title();

            [$headings, $rows] = $this->list === self::JUSTIFICATIONS
                ? $this->justificationRows($query, $profile)
                : $this->internReturnRows($query);

            $fileName = now()->format('YmdHis') . '_' . $user->id . '_' . $this->list . '.xlsx';
            $filePath = 'exports/' . $fileName;
            $disk     = $exports->disk();
            $exports->ensureDirectory();

            $export = new ViabilityReviewListExport($title, $headings, $rows, $this->audit($user, $profile, count($rows)), (string) $user->name);

            if (!Excel::store($export, $filePath, $exports->diskName())) {
                throw new \RuntimeException('Arquivo não foi gerado no disco esperado.');
            }

            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Exportação concluída!',
                message: "A lista \"{$title}\" está pronta para download em Excel.<br><br>Clique para baixar.",
                link: URL::temporarySignedRoute('exports.download', now()->addDays(7), ['user' => (string) $user->id, 'file' => $fileName]),
                status: 'download',
            )));
        } catch (Throwable $e) {
            Log::error('ExportViabilityReviewListJob falhou', ['user_id' => $this->userId, 'list' => $this->list, 'error' => $e->getMessage()]);

            if (isset($disk) && $filePath && $disk->exists($filePath)) {
                $disk->delete($filePath);
            }

            throw $e;
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::critical('ExportViabilityReviewListJob FAILED', ['user_id' => $this->userId, 'error' => $exception->getMessage()]);

        User::find((string) $this->userId)?->notify(new SystemNotification(new UserNotificationData(
            title: 'Erro na exportação',
            message: 'Não foi possível gerar o Excel da lista "' . $this->title() . '". Tente novamente ou fale com o suporte.',
            status: 'error',
        )));
    }

    private function title(): string
    {
        return $this->list === self::JUSTIFICATIONS ? 'Avaliação de justificativas' : 'Retorno interno da viabilidade';
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function justificationRows(ViabilityReviewQuery $query, ViabilityReviewProfile $profile): array
    {
        $headings = ['Nota/OV', 'Ordens', 'Contratado', 'Recebido em', 'Prazo da viabilidade', 'Vencimento tácito', 'Justificado em',
            'Justificado por', 'Justificativa', 'Rubrica', 'Município', 'Status', 'Empreiteira'];

        $rows = $query->justifications()
            ->with(ViabilityReviewQuery::justificationRelations($profile))
            ->withSum('Days as days_sum', 'days')
            ->get()
            ->map(fn (Viability $v) => [
                (string) $v->Note?->note,
                Row::orders($v, false)->implode(', '),
                $v->hired ? 'Sim' : 'Não',
                $v->sended_at?->format('d/m/Y H:i'),
                Row::due($v)['date']?->format('d/m/Y'),
                $v->tacit_at?->format('d/m/Y H:i'),
                $this->date($v->Justification?->justified_at),
                $v->Justification?->User?->name,
                $v->Justification?->justification,
                $v->Note?->rubrica,
                $v->Note?->lexp,
                Row::status($v)['label'],
                $v->Company?->name,
            ])->all();

        return [$headings, $rows];
    }

    /** @return array{0: array<int, string>, 1: array<int, array<int, mixed>>} */
    private function internReturnRows(ViabilityReviewQuery $query): array
    {
        $headings = ['Nota/OV', 'Ordens', 'Contratado', 'Viabilizado em', 'Motivo', 'Responsável', 'E-mail do responsável', 'Rubrica',
            'Município', 'Status', 'Tréplica', 'Empreiteira', 'Última atualização'];

        $rows = $query->internReturns()
            ->with(ViabilityReviewQuery::internReturnRelations())
            ->get()
            ->map(fn (Viability $v) => [
                (string) $v->Note?->note,
                Row::orders($v)->implode(', '),
                $v->hired ? 'Sim' : 'Não',
                $v->returned_at?->format('d/m/Y'),
                $v->Form?->reason,
                $v->Engineer?->name,
                $v->Engineer?->email,
                $v->Note?->rubrica,
                $v->Note?->lexp,
                Row::status($v)['label'],
                $v->treplica ? 'Sim' : 'Não',
                $v->Company?->name,
                $v->updated_at?->format('d/m/Y H:i'),
            ])->all();

        return [$headings, $rows];
    }

    private function date($value): ?string
    {
        return $value ? \Carbon\Carbon::parse($value)->format('d/m/Y H:i') : null;
    }

    /** Aba "Controle Exportacao": quem pediu, quando e com quais critérios. */
    private function audit(User $user, ViabilityReviewProfile $profile, int $count): array
    {
        $names = [
            'company'     => fn (array $ids) => Company::withTrashed()->whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', '),
            'responsible' => fn (array $ids) => User::withTrashed()->whereIn('id', $ids)->orderBy('name')->pluck('name')->implode(', '),
        ];
        $labels = ['company' => 'Empreiteira', 'responsible' => 'Responsável', 'rubrica' => 'Rubrica', 'region' => 'Região', 'city' => 'Município'];

        $rows = [
            'Usuário'   => (string) $user->name,
            'E-mail'    => (string) $user->email,
            'Data/hora' => now()->format('d/m/Y H:i:s'),
            'Tela'      => $this->title() . ' (' . $profile->label() . ')',
            'Escopo'    => $user->superadm ? 'Todas as viabilidades (superadm)' : 'Viabilidades dos responsáveis visíveis para o usuário',
            'Busca'     => trim($this->search) !== '' ? trim($this->search) : '—',
        ];

        foreach ($labels as $key => $label) {
            if (in_array($key, ['company', 'responsible'], true) && !$profile->allows('filter_' . $key)) {
                continue;
            }

            $values       = array_values(array_map('strval', (array) ($this->filters[$key] ?? [])));
            $rows[$label] = $values ? (isset($names[$key]) ? $names[$key]($values) : implode(', ', $values)) : 'Todos';
        }

        $rows['Registros'] = (string) $count;

        return $rows;
    }
}
