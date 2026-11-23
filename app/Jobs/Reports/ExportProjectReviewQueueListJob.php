<?php

namespace App\Jobs\Reports;

use App\Custom\Notestatus;
use App\Exports\ProjectReview\QueueListExport;
use App\Models\{Notetimeline, Production, User};
use App\Notifications\SystemNotification;
use App\Services\ProjectReview\ProjectReviewQueueQuery;
use App\Support\Notifications\UserNotificationData;
use App\Support\Ops\PrazoReal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};
use Illuminate\Support\Facades\{Log, Storage};
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

class ExportProjectReviewQueueListJob implements ShouldQueue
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
        $this->onQueue('exports');
        $this->filters = $filters;
        $this->userId  = $userId;
    }

    public function handle(): void
    {
        $user     = User::find($this->userId);
        $filePath = null;

        try {
            $rows     = $this->buildRows();
            $stamp    = now()->format('YmdHis');
            $filePath = "exports/project_review_queue_list_{$stamp}.xlsx";

            Storage::disk('local')->makeDirectory('exports');
            Excel::store(new QueueListExport($rows), $filePath, 'local');

            if (!$filePath || !Storage::disk('local')->exists($filePath)) {
                throw new \RuntimeException('Arquivo não foi gerado.');
            }

            if ($user) {
                $user->notify(new SystemNotification(new UserNotificationData(
                    title: 'Exportação Lista Análise de Projeto',
                    message: 'Seu arquivo da lista para analisar está pronto para download.',
                    link: Storage::url($filePath),
                    status: 4,
                )));
            }
        } catch (Throwable $exception) {
            Log::error('ExportProjectReviewQueueListJob falhou', [
                'error_message' => $exception->getMessage(),
                'trace'         => $exception->getTraceAsString(),
                'filters'       => $this->filters,
                'attempt'       => $this->attempts(),
            ]);

            if ($filePath && Storage::disk('local')->exists($filePath)) {
                Storage::disk('local')->delete($filePath);
            }

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        if ($user = User::find($this->userId)) {
            $user->notify(new SystemNotification(new UserNotificationData(
                title: 'Erro ao gerar exportação da lista',
                message: "Ocorreu um erro ao gerar o arquivo.\n" . $exception->getMessage(),
                status: 5,
            )));
        }
    }

    /**
     * Linhas do Excel: mesma consulta e mesma ordem da tela (`ProjectReviewQueueQuery`), lida em blocos.
     *
     * @return array<int, array<int, mixed>>
     */
    private function buildRows(): array
    {
        $ids  = ProjectReviewQueueQuery::ordered($this->filters)->pluck('productions.id')->all();
        $rows = [];

        foreach (array_chunk($ids, 500) as $chunk) {
            $productions = Production::query()
                ->with([
                    'Note:id,note,type_note,nstats,days_left',
                    'User:id,name',
                    'Company:id,name',
                    'ProjectReviewCycles' => fn ($q) => $q->with(['Orders', 'DecidedBy:id,name']),
                ])
                ->whereIn('id', $chunk)
                ->get()
                ->keyBy('id');

            $rejectedInTimeline = Notetimeline::query()
                ->whereIn('production_id', $chunk)
                ->where('status', Production::STATUS_REJECTED_PROJECT_REVIEW)
                ->distinct()
                ->pluck('production_id')
                ->map(fn ($id) => (int) $id)
                ->flip();

            foreach ($chunk as $id) {
                if ($production = $productions->get($id)) {
                    $rows[] = $this->row($production, $rejectedInTimeline->has((int) $id));
                }
            }
        }

        return $rows;
    }

    private function row(Production $production, bool $rejectedInTimeline): array
    {
        $cycles = collect($production->ProjectReviewCycles)->sortByDesc(fn ($c) => [(int) $c->round_number, (int) $c->id])->values();
        $cycle  = $cycles->first();
        $orders = collect($cycle?->Orders ?? [])
            ->sortBy(fn ($o) => [(string) ($o->order_number ?? ''), (int) ($o->id ?? 0)])
            ->values();

        $money   = fn ($key) => $orders->map(fn ($o) => number_format((float) $o->{$key}, 2, ',', '.'))->implode(' | ');
        $decided = $cycles->first(fn ($c) => !is_null($c->decided_at));

        $isReturn = (int) ($cycle->round_number ?? 1) > 1
            || $cycles->contains(fn ($c) => $c->decision === 'REJECTED')
            || $rejectedInTimeline;

        $daysLeft = is_numeric($production->Note->days_left ?? null) ? (int) $production->Note->days_left : null;
        $orNone   = fn ($value) => ($value === null || $value === '') ? '—' : $value;

        return [
            $production->Note->note ?? '—',
            ((int) ($production->Note->type_note ?? 0)) === 2 ? 'OV' : 'Nota',
            $production->User->name ?? '—',
            $production->Company->name ?? '—',
            $orNone($orders->pluck('order_number')->filter()->implode(' | ')),
            $orNone($money('total_cost')),
            $orNone($money('company_cost')),
            $orNone($money('client_cost')),
            Notestatus::status((int) $production->status)->status,
            $isReturn ? 'Retorno' : 'Inicial',
            $orNone(trim((string) ($production->Note->nstats ?? ''))),
            $orNone(trim((string) ($production->status_note ?? ''))),
            $daysLeft === null ? '—' : PrazoReal::dueDate($daysLeft)->format('d/m/Y'),
            $cycle?->submitted_at ? date('d/m/Y H:i', strtotime($cycle->submitted_at)) : '—',
            $decided?->DecidedBy?->name ?? '—',
            $decided?->analyst_note ?? '—',
        ];
    }
}
