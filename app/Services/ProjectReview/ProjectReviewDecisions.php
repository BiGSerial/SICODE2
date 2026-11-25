<?php

namespace App\Services\ProjectReview;

use App\Models\{Notetimeline, Production, ProjectReviewCycle, ProjectReviewDraft, User};
use App\Notifications\SystemNotification;
use App\Support\Notifications\UserNotificationData;
use Illuminate\Support\Facades\DB;

/**
 * Decisões da Análise de Projeto que valem para a lista (ação em lote) e para o modal de análise (uma produção):
 * finalizar, aprovar em lote e o link que cada destinatário recebe na notificação.
 */
class ProjectReviewDecisions
{
    /**
     * Finaliza uma análise pendente: fecha o ciclo como FINALIZED e conclui a produção (status 5), sem liberação no SAP.
     * Sem $cycleId usa a rodada pendente mais recente. Retorna false se não estiver mais pendente.
     */
    public function finalize(int $productionId, ?int $cycleId, ?string $analystNote): bool
    {
        return DB::transaction(function () use ($productionId, $cycleId, $analystNote) {
            $production = Production::query()->with(['Note', 'User'])->lockForUpdate()->find($productionId);

            $cycleQuery = ProjectReviewCycle::query()->where('production_id', $productionId)->lockForUpdate();
            $cycle      = $cycleId
                ? $cycleQuery->whereKey($cycleId)->first()
                : $cycleQuery->where('decision', 'PENDING')->orderByDesc('round_number')->first();

            // Já decidida por outra sessão (ou fora da fila): não finaliza de novo.
            if (!$production || !$cycle
                || (int) $production->status !== Production::STATUS_IN_PROJECT_REVIEW
                || $cycle->decision !== 'PENDING') {
                return false;
            }

            $cycle->update([
                'decision'     => 'FINALIZED',
                'decided_by'   => auth()->id(),
                'decided_at'   => now(),
                'analyst_note' => $analystNote,
            ]);

            $production->update([
                'status'       => 5,
                'completed'    => true,
                'completed_at' => $production->completed_at ?? now(),
            ]);

            Notetimeline::create([
                'note_id'       => $production->note_id,
                'service_id'    => $production->service_id,
                'production_id' => $production->id,
                'user_id'       => auth()->id(),
                'info'          => 'Análise de Projeto finalizada pelo analista (sem aprovação ou reprovação).',
                'status'        => 5,
            ]);

            if ($production->User) {
                $production->User->notify(new SystemNotification(new UserNotificationData(
                    title: 'Análise de Projeto Finalizada',
                    message: 'A análise da nota <strong>' . ($production->Note->note ?? '-') . '</strong> foi finalizada pelo analista.',
                    link: $this->recipientLink($production->User, $production),
                    status: 1,
                )));
            }

            ProjectReviewDraft::query()
                ->where('production_id', $production->id)
                ->where('cycle_id', $cycle->id)
                ->where('user_id', auth()->id())
                ->delete();

            return true;
        });
    }

    /**
     * Aprova sem ressalvas a rodada pendente de cada produção ainda em análise. Retorna quantas foram aprovadas
     * (as que saíram da fila ou não têm rodada pendente são ignoradas).
     *
     * @param array<int, int> $productionIds
     */
    public function approveMany(array $productionIds): int
    {
        $productions = Production::query()
            ->with([
                'Note',
                'User',
                'ProjectReviewCycles' => fn ($q) => $q->where('decision', 'PENDING')->latest('round_number'),
            ])
            ->whereIn('id', $productionIds)
            ->where('status', Production::STATUS_IN_PROJECT_REVIEW)
            ->get();

        $approved = 0;

        DB::transaction(function () use ($productions, &$approved) {
            foreach ($productions as $production) {
                $cycle = $production->ProjectReviewCycles->first();

                if (!$cycle) {
                    continue;
                }

                $cycle->update([
                    'decision'     => 'APPROVED',
                    'decided_by'   => auth()->id(),
                    'decided_at'   => now(),
                    'analyst_note' => null,
                ]);

                $production->update([
                    'status'       => 5,
                    'completed'    => true,
                    'completed_at' => $production->completed_at ?? now(),
                ]);

                Notetimeline::create([
                    'note_id'       => $production->note_id,
                    'service_id'    => $production->service_id,
                    'production_id' => $production->id,
                    'user_id'       => auth()->id(),
                    'info'          => 'Projeto aprovado na Análise de Projeto.',
                    'status'        => 5,
                ]);

                if ($production->User) {
                    $production->User->notify(new SystemNotification(new UserNotificationData(
                        title: 'Projeto Aprovado na Análise',
                        message: 'A nota <strong>' . ($production->Note->note ?? '-') . '</strong> foi aprovada na análise de projeto.',
                        link: route('services.accompany', ['service' => $production->service_id]),
                        status: 1,
                    )));
                }

                $approved++;
            }
        });

        return $approved;
    }

    /**
     * Devolve uma análise decidida para a fila: a última rodada decidida volta a PENDING e a produção a "Em análise de projeto".
     * `$companyIds` = escopo de contrato (`ProjectReviewScope`); fora dele, ou sem rodada decidida, lança exceção com a mensagem para a tela.
     */
    public function reopen(int $productionId, ?array $companyIds): void
    {
        DB::transaction(function () use ($productionId, $companyIds) {
            $production = Production::query()
                ->with(['Note', 'User'])
                ->whereIn('status', [5, Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH])
                ->when($companyIds !== null, fn ($q) => $q->whereIn('company_id', $companyIds ?: [0]))
                ->lockForUpdate()
                ->find($productionId);

            if (!$production) {
                throw new \RuntimeException('Esta análise não está mais no histórico. Atualize a lista.');
            }

            $cycle = ProjectReviewCycle::query()
                ->where('production_id', $production->id)
                ->where('decision', '!=', 'PENDING')
                ->orderByDesc('round_number')
                ->lockForUpdate()
                ->first();

            if (!$cycle) {
                throw new \RuntimeException('Nenhuma rodada decidida foi encontrada para retornar à análise.');
            }

            $cycle->update(['decision' => 'PENDING', 'decided_by' => null, 'decided_at' => null]);

            $production->update([
                'status'       => Production::STATUS_IN_PROJECT_REVIEW,
                'completed'    => false,
                'completed_at' => null,
            ]);

            Notetimeline::create([
                'note_id'       => $production->note_id,
                'service_id'    => $production->service_id,
                'production_id' => $production->id,
                'user_id'       => auth()->id(),
                'info'          => 'Análise de Projeto retornada para a fila de análise pelo analista ' . (auth()->user()->name ?? '---') . '.',
                'status'        => Production::STATUS_IN_PROJECT_REVIEW,
            ]);

            if ($production->User) {
                $production->User->notify(new SystemNotification(new UserNotificationData(
                    title: 'Projeto Retornado para Análise',
                    message: 'A nota <strong>' . ($production->Note->note ?? '-') . '</strong> foi retornada para a fila de Análise de Projeto pelo analista.',
                    link: route('services.production', [
                        'service'             => $production->service_id,
                        'prod'                => $production->id,
                        'open_project_review' => 1,
                        'production'          => $production->id,
                        'note'                => $production->note_id,
                        'focus'               => 'chat',
                    ]),
                    status: 'warning',
                )));
            }
        });
    }

    /** Link da notificação: o desenhista abre a conversa na própria produção; o analista, a lista; os demais, a lista do serviço. */
    public function recipientLink(User $recipient, Production $production): string
    {
        $targetProduction = $this->recipientProduction($recipient, $production);

        if ((string) $targetProduction->user_id === (string) $recipient->id) {
            return route('services.production', [
                'service'             => $targetProduction->service_id,
                'prod'                => $targetProduction->id,
                'open_project_review' => 1,
                'production'          => $targetProduction->id,
                'note'                => $targetProduction->note_id,
                'focus'               => 'chat',
            ]);
        }

        if ($recipient->can('analyst')) {
            return route('project_review.list', [
                'production' => $production->id,
                'focus'      => 'chat',
            ]);
        }

        return route('services.main', [
            'service' => $production->service_id,
        ]);
    }

    private function recipientProduction(User $recipient, Production $production): Production
    {
        if ((string) $production->user_id === (string) $recipient->id) {
            return $production;
        }

        $recipientProduction = Production::query()
            ->where('note_id', $production->note_id)
            ->where('user_id', $recipient->id)
            ->whereHas('Service', function ($q) {
                $q->where(function ($serviceQuery) {
                    $serviceQuery->where('folder', 'desenho')
                        ->orWhereRaw('LOWER(service) like ?', ['%desenho%']);
                });
            })
            ->latest('id')
            ->first();

        return $recipientProduction ?: $production;
    }
}
