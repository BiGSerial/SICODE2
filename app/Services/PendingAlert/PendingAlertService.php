<?php

namespace App\Services\PendingAlert;

use App\Enum\InternalReturnStatus as Status;
use App\Models\{PendingAlertState, ProtestJob, User};
use App\Services\Home\MyPanel\MyPanelAnalytics;
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\{InternalReturnFilters, InternalReturnView};
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Aviso diário de pendências (docs/AVISO_DE_PENDENCIAS.md): o que está com a pessoa e venceu, vence hoje ou no próximo dia. Abre em
 * qualquer tela, uma vez por dia, e insiste até ela confirmar. Cada assunto usa o prazo que já tem; nenhum é calculado aqui:
 *
 *  - atividade: a idade e o prazo do Meu painel (`ProcessClock`), só nas etapas com prazo parametrizado;
 *  - RI: o prazo de resolver (quem executa) e o de validar (quem pediu), pelo módulo de RI;
 *  - reclamação: o SLA da tarefa.
 *
 * Não vale para a empreiteira (`onlyparner`) nem na visão de outro usuário.
 */
class PendingAlertService
{
    /** Quantos dias antes do vencimento a pendência já entra. */
    public const DAYS_BEFORE = 1;

    /** Depois de abrir uma pendência, o aviso espera este tempo antes de insistir. */
    public const SNOOZE_MINUTES = 30;

    /** Atividades em que a obra da pessoa fica na própria lista; nas demais, no Acompanhamento. */
    private const WORKED_IN_LIST = ['desenho', 'levantamento', 'comissionamento', 'fiscalizacao'];

    public function __construct(private readonly MyPanelAnalytics $panel, private readonly InternalReturnQuery $returns)
    {
    }

    /** O aviso ainda pode aparecer agora? Barato: roda em toda página. */
    public function shouldAsk(?User $user): bool
    {
        if (!$user || $user->onlyparner || session('impersonate')) {
            return false;
        }

        // Está em toda página: sem a tabela (código novo antes da migration) o aviso só não aparece.
        try {
            $state = PendingAlertState::where('user_id', $user->id)->first();
        } catch (QueryException $e) {
            report($e);

            return false;
        }

        return !$state?->confirmed_on?->isToday() && !$state?->snoozed_until?->isFuture();
    }

    /** @return Collection<int, PendingItem> vencidas primeiro, da mais atrasada para a mais folgada */
    public function itemsFor(User $user, ?CarbonInterface $now = null): Collection
    {
        $now ??= now();

        return collect([...$this->activities($user, $now), ...$this->returnsToDo($user, $now), ...$this->protests($user, $now)])
            ->filter(fn (PendingItem $item) => $item->daysLeft <= self::DAYS_BEFORE)
            ->sortBy([fn (PendingItem $a, PendingItem $b) => [$a->daysLeft, $a->subject, $a->note] <=> [$b->daysLeft, $b->subject, $b->note]])
            ->values();
    }

    /** "Estou ciente": volta só no dia seguinte, se ainda houver pendência. */
    public function confirm(User $user): void
    {
        $this->save($user, ['confirmed_on' => today(), 'snoozed_until' => null]);
    }

    /** A pessoa foi resolver uma pendência: o aviso dá um tempo. */
    public function snooze(User $user): void
    {
        $this->save($user, ['snoozed_until' => now()->addMinutes(self::SNOOZE_MINUTES)]);
    }

    private function save(User $user, array $data): void
    {
        if (!session('impersonate')) {
            PendingAlertState::updateOrCreate(['user_id' => $user->id], $data);
        }
    }

    /** @return Collection<int, PendingItem> */
    private function activities(User $user, CarbonInterface $now): Collection
    {
        return collect($this->panel->open((string) $user->id, $now))
            ->filter(fn (array $row) => $row['limit'] !== null && $row['age_days'] !== null)
            ->map(fn (array $row) => new PendingItem(
                'activity',
                (string) $row['service'],
                $row['note'],
                'Concluir a atividade',
                $row['limit'] - $row['age_days'],
                $row['unit'],
                route(in_array($row['folder'], self::WORKED_IN_LIST, true) ? 'services.main' : 'services.accompany', ['service' => $row['service_id'], 'buscar' => $row['note']]),
            ));
    }

    /** @return Collection<int, PendingItem> */
    private function returnsToDo(User $user, CarbonInterface $now): Collection
    {
        $id   = (string) $user->id;
        $item = fn (InternalReturnView $ri, string $kind, string $todo, CarbonInterface $due) => new PendingItem(
            $kind,
            'RI ' . $ri->destinationName,
            (string) $ri->noteNumber,
            $todo,
            self::daysUntil($due, $now),
            'dias',
            route('internal_returns.mine', ['ri' => $ri->ref->id]),
        );

        $mine = collect($this->returns->openFor($id, new InternalReturnFilters(perPage: 200))->items())
            ->filter(fn (InternalReturnView $ri) => $ri->dueAt !== null)
            ->map(fn (InternalReturnView $ri) => $item($ri, 'ri', 'Resolver o retorno interno', $ri->dueAt));

        $validate = collect($this->returns->requestedBy($id, new InternalReturnFilters(statuses: [Status::DELIVERED], perPage: 200))->items())
            ->filter(fn (InternalReturnView $ri) => $ri->validationDueAt !== null)
            ->map(fn (InternalReturnView $ri) => $item($ri, 'ri_validate', 'Validar a entrega', $ri->validationDueAt));

        return $mine->concat($validate);
    }

    /** @return Collection<int, PendingItem> */
    private function protests(User $user, CarbonInterface $now): Collection
    {
        return ProtestJob::query()->open()->where('owner_id', $user->id)
            ->whereNotNull('sla_due_at')->where('sla_due_at', '<=', $now->copy()->addDays(self::DAYS_BEFORE)->endOfDay())
            ->with('protest')->get()
            ->map(fn (ProtestJob $job) => new PendingItem(
                'protest',
                'Reclamação',
                (string) ($job->protest?->nota ?? $job->id),
                'Responder a reclamação',
                self::daysUntil($job->sla_due_at, $now),
                'dias',
                route('protests.services.view', ['jobId' => $job->id]),
            ));
    }

    /** Dias corridos até o prazo, pela data: o que vence hoje só conta como vencido amanhã, mesmo que a hora já tenha passado. */
    private static function daysUntil(CarbonInterface $due, CarbonInterface $now): int
    {
        return (int) $now->copy()->startOfDay()->diffInDays($due->copy()->startOfDay(), false);
    }
}
