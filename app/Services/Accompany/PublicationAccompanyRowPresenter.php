<?php

namespace App\Services\Accompany;

use App\Custom\Notestatus;
use App\Helpers\DaysLeft;
use App\Models\{Production, WorkReportFlowProduction};
use App\Services\WorkReports\WorkReportFinalScopeResolver;
use App\Support\Ops\{ControlAge, Deadline, ReportSapPending, RowState, Tone};

/**
 * Linha do ACOMPANHAMENTO de Publicação (Serviços): a Produção do usuário já com situação, tons, selos e ações decididas, para a view só
 * desenhar (padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md). A Publicação trabalha sobre o informe da obra (`WorkForm`) e, nas ligações, sobre o
 * formulário do BT Zero (`RamalForm`); o que cada um libera de ação está aqui, não na view.
 *
 * Situação da linha (`RowState`): produção bloqueada = azul; informe em revisão (rejeitado) = vermelho; as demais, brancas. Prioridade tem
 * a marca própria `ops-row-priority`.
 */
class PublicationAccompanyRowPresenter
{
    /** Status da produção (Notestatus): 3 em atividade, 4 pausada, 28 publicado em espera. */
    public const STATUS_IN_PROGRESS = 3;

    public const STATUS_PAUSED = 4;

    public const STATUS_WAITING = 28;

    /** Dias que faltam para vencer sem pintar de verde: até aqui é âmbar (mesmo limite da Lista de Pagamento). */
    public const DEADLINE_WARN_DAYS = 15;

    /**
     * @param array<int, array<string, mixed>> $legalTags       demandas jurídicas da nota (BuildsLegalNoteTags)
     * @param bool                             $waitingBlocked  há formulário de espera aberto na sessão (bloqueia iniciar outras)
     *
     * @return array<string, mixed>
     */
    public function present(Production $production, array $legalTags = [], bool $waitingBlocked = false): array
    {
        $note   = $production->Note;
        $work   = self::workReport($production);
        $ramal  = $note?->RamalForm;
        $status = (int) $production->status;
        $days   = $note ? new DaysLeft($note) : null;
        $left   = $days?->getDaysLeft();
        $due    = $days?->getLastDate();

        $reviewing = (bool) ($work && $work->rejected);
        $ramalOnly = !$work && $ramal;
        $form      = $work ?? $ramal;
        $started   = !$production->completed && !$production->block && !$waitingBlocked && !$reviewing && !($status === self::STATUS_WAITING && !$work);
        $sap       = ReportSapPending::badge($production, WorkReportFlowProduction::STAGE_PUBLICATION);

        return [
            'id'           => (int) $production->id,
            'noteId'       => (int) $production->note_id,
            'note'         => (string) $note?->note,
            'express'      => (bool) $note?->is45,
            'priority'     => (bool) $production->priority,
            'block'        => (bool) $production->block,
            'legal'        => $legalTags,
            'files'        => $note?->Files,
            'orders'       => $form ? $form->Orders->pluck('ordem')->all() : [],
            'informeId'    => $work?->id,
            'scopes'       => $this->scopes($work, $ramal),
            'equipment'    => $work ? $work->Equipment->count() : ($ramal && $ramal->BtzeroEquipment->isNotEmpty() ? $ramal->BtzeroEquipment->count() : null),
            'company'      => $form?->Company?->name,
            'city'         => $note?->lexp,
            'material'     => $note?->material,
            'attAt'        => $production->att_at,
            'attDays'      => ControlAge::days($production->att_at),
            'informedAt'   => $work?->informed_at ? \Carbon\Carbon::parse($work->informed_at) : null,
            'dueAt'        => $due && $due !== '---' ? \Carbon\Carbon::createFromFormat('d/m/Y', $due)->startOfDay() : null,
            'dueLeft'      => $left,
            'dueTone'      => Deadline::remaining($left, self::DEADLINE_WARN_DAYS),
            'dueHint'      => 'Vencimento da Nota/OV (Nota: mensalização; OV: data da origem). Vermelho vencido, âmbar até ' . self::DEADLINE_WARN_DAYS . ' dias, verde acima.',
            'status'       => $status,
            'statusLabel'  => $reviewing ? 'Informe em revisão' : Notestatus::status($status)->status,
            'statusTone'   => $reviewing ? 'amber' : Tone::forProductionStatus($status),
            'reviewing'    => $reviewing,
            'awaitingWork' => $ramalOnly,
            'canAct'       => $started,
            'actionLabel'  => match ($status) {
                self::STATUS_IN_PROGRESS => 'Continuar',
                self::STATUS_PAUSED      => 'Retomar',
                default                  => 'Iniciar',
            },
            'returnKind' => $production->completed ? null : ($ramalOnly ? 'ramal' : (!$reviewing && $work ? 'work' : null)),
            'sap'        => $sap,
            'state'      => match (true) {
                $sap !== null      => $sap['state'],
                $production->block => RowState::ASSIGNED,
                $reviewing         => RowState::LATE,
                default            => RowState::FREE,
            },
        ];
    }

    /**
     * Informe desta produção: o do vínculo do despacho de Publicação (a linha mostra as ordens e abre só ele); sem vínculo, o informe
     * atual da nota (produções antigas).
     */
    public static function workReport(Production $production): ?\App\Models\WorkReport
    {
        $flows = $production->relationLoaded('WorkReportFlowProductions')
            ? $production->WorkReportFlowProductions
            : $production->WorkReportFlowProductions()->where('is_current', true)->with('WorkReport')->get();

        return $flows->where('stage', WorkReportFlowProduction::STAGE_PUBLICATION)->sortByDesc('id')->first()?->WorkReport
            ?? $production->Note?->WorkForm;
    }

    /**
     * Escopo do informe (Rede, Ligação ou Geral) como selos prontos.
     *
     * @return array<int, array{label: string, tone: string, hint: ?string}>
     */
    private function scopes($work, $ramal): array
    {
        if ($work) {
            return collect($work->finalScopeBadges())->map(fn (array $badge) => match ($badge['scope']) {
                WorkReportFinalScopeResolver::SCOPE_NETWORK    => ['label' => 'Rede', 'tone' => 'blue', 'hint' => 'Escopo de rede: publicável'],
                WorkReportFinalScopeResolver::SCOPE_CONNECTION => ['label' => 'Ligação', 'tone' => 'amber', 'hint' => 'Escopo de ligação'],
                default                                        => ['label' => 'Geral', 'tone' => 'muted', 'hint' => 'Escopo geral'],
            })->all();
        }

        return [$ramal
            ? ['label' => 'Ligação', 'tone' => 'muted', 'hint' => 'Só o formulário do BT Zero; ainda sem informe da obra']
            : ['label' => 'Geral', 'tone' => 'muted', 'hint' => 'Escopo geral']];
    }
}
