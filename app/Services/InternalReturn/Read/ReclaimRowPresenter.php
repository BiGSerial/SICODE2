<?php

namespace App\Services\InternalReturn\Read;

use App\Custom\Notestatus;
use App\Enum\InternalReturnStatus;
use App\Models\Reclaim;
use App\Services\InternalReturn\Support\InternalReturnOrigins;
use App\Support\Ops\{RowState, Tone};
use Carbon\CarbonInterface;

/**
 * Fonte única da leitura de um Reclaim para tela (Retorno Interno), export Excel
 * e log SQL Server. Qualquer regra de exibição deve ser alterada somente aqui.
 */
class ReclaimRowPresenter
{
    public const ORIGIN_CONTRACT  = 'Contratação';
    public const ORIGIN_PROJECT   = 'Análise de Projeto';
    public const ORIGIN_VIABILITY = 'Viabilidade';
    public const ORIGIN_EXTERNAL  = 'Órgão Externo';
    public const WAITING_ASSIGN   = 'Aguardando Atribuição';

    /** Tom semântico (lista operacional) de cada origem. */
    public const ORIGIN_TONES = [
        self::ORIGIN_CONTRACT  => 'muted',
        self::ORIGIN_PROJECT   => 'amber',
        self::ORIGIN_VIABILITY => 'teal',
        self::ORIGIN_EXTERNAL  => 'blue',
    ];

    /** Horas sem andamento a partir das quais o retorno aparece em vermelho na coluna "Em atividade". */
    public const STALE_AFTER_HOURS = 24;

    public const RELATIONS = [
        'Note',
        'Service',
        'Comments',
        'Production.User.Company',
        'Production.Company',
        'Approvals.User.Company',
        'Viabilities.Engineer.Company',
        'Waiting.User.Company',
        'Externals.User.Company',
        'Requester:id,name,company_id',
        'Requester.Company:id,name',
        'Subcategory:id,category_id,name',
        'Subcategory.Category:id,name',
    ];

    /** Marcas da fila do despachante (RI do módulo). */
    public const REQUEUE_LABELS = [
        'executor_deleted'   => 'Executor excluído da plataforma',
        'no_active_executor' => 'Sem executor ativo na atividade',
    ];

    /**
     * Mesma precedência da tela: Contratação (padrão) < Análise < Contratação (waiting)
     * < Viabilidade < Órgão Externo.
     *
     * @return array{origin:string,color:string,requester:?\App\Models\User}
     */
    public static function source(Reclaim $reclaim): array
    {
        // RI do módulo: a origem é a registrada no pedido (quem pediu e onde pediu).
        if ($reclaim->origin_key) {
            $origins = app(InternalReturnOrigins::class);

            return [
                'origin'    => $origins->has($reclaim->origin_key) ? $origins->get($reclaim->origin_key)->label() : $reclaim->origin_key,
                'color'     => 'text-bg-primary',
                'requester' => $reclaim->Requester,
            ];
        }

        $origin    = self::ORIGIN_CONTRACT;
        $color     = 'text-bg-secondary';
        $requester = null;

        if ($reclaim->Approvals->isNotEmpty()) {
            $origin    = self::ORIGIN_PROJECT;
            $color     = 'text-bg-warning';
            $requester = $reclaim->Approvals->last()->User;
        }

        if ($reclaim->Waiting) {
            $origin    = self::ORIGIN_CONTRACT;
            $color     = 'text-bg-secondary';
            $requester = $reclaim->Waiting->User;
        }

        if ($reclaim->Viabilities->isNotEmpty()) {
            $origin    = self::ORIGIN_VIABILITY;
            $color     = 'text-bg-info';
            $requester = $reclaim->Viabilities->last()->Engineer;
        }

        if ($reclaim->Externals->isNotEmpty()) {
            $origin    = self::ORIGIN_EXTERNAL;
            $color     = 'text-bg-primary';
            $requester = $reclaim->Externals->last()->User;
        }

        return compact('origin', 'color', 'requester');
    }

    public static function origin(Reclaim $reclaim): string
    {
        return self::source($reclaim)['origin'];
    }

    public static function status(Reclaim $reclaim): string
    {
        if ($reclaim->status instanceof InternalReturnStatus) {
            return $reclaim->status->label();
        }

        return $reclaim->Production
            ? Notestatus::status($reclaim->Production->status)->status
            : self::WAITING_ASSIGN;
    }

    public static function row(Reclaim $reclaim): array
    {
        $source     = self::source($reclaim);
        $production = $reclaim->Production;

        return [
            'origin'              => $source['origin'],
            'situation'           => $reclaim->status?->label(),
            'cycle'               => (int) ($reclaim->cycle ?: 1),
            'due_at'              => $reclaim->due_at,
            'note'                => $reclaim->Note?->note,
            'rubrica'             => $reclaim->Note?->rubrica,
            'municipality'        => $reclaim->Note?->lexp,
            'group5'              => $reclaim->Note?->group5,
            'material'            => $reclaim->Note?->material,
            'requester'           => $source['requester']?->name ?? '',
            'requester_company'   => $source['requester']?->Company?->name ?? '',
            'category'            => $reclaim->Subcategory?->Category?->name ?? $reclaim->category,
            'subcategory'         => $reclaim->Subcategory?->name,
            'text'                => $reclaim->request_message ?? $reclaim->Comments->last()?->message ?? '',
            'received_at'         => $reclaim->created_at,
            'status'              => self::status($reclaim),
            'responsible'         => $production ? ($production->User?->name ?? 'Desconhecido') : '',
            'responsible_company' => $production ? ($production->Company?->name ?? 'Desconhecido') : '',
            'att_at'              => $production?->att_at,
            'completed_at'        => $reclaim->completed_at,
        ];
    }

    /**
     * Linha da lista de Retorno Interno (Despacho) já pronta para desenhar: só dados e tons semânticos (`green|blue|amber|red|teal|muted`),
     * nunca classe Bootstrap. A situação da linha usa as cinco de `RowState`: sem atividade = livre; com usuário = azul; com atividade
     * mas sem usuário (pilha da empresa) = âmbar. Retorno aberto nunca está concluído, então não há verde nem vermelho de linha.
     *
     * @return array<string, mixed>
     */
    public static function listRow(Reclaim $reclaim, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $source     = self::source($reclaim);
        $production = $reclaim->Production;
        $note       = $reclaim->Note;
        $stale      = $reclaim->updated_at && $reclaim->updated_at->lt($now->copy()->subHours(self::STALE_AFTER_HOURS));

        return [
            'id'           => $reclaim->id,
            'note'         => $note?->note,
            'express'      => $note?->pze == '25',
            'expressDays'  => $note?->pze,
            'files'        => $note?->Files ?? collect(),
            'origin'       => $source['origin'],
            'originTone'   => self::ORIGIN_TONES[$source['origin']] ?? 'muted',
            'requester'    => $source['requester']?->name,
            'destination'  => $reclaim->Service?->service,
            'rubrica'      => $note?->rubrica,
            'city'         => $note?->lexp,
            'group5'       => $note?->group5,
            'material'     => $note?->material,
            'category'     => $reclaim->Subcategory?->Category?->name ?? $reclaim->category,
            'subcategory'  => $reclaim->Subcategory?->name,
            'sentAt'       => $reclaim->created_at,
            'activeFor'    => $reclaim->created_at?->diffForHumans($now, ['locale' => 'pt_BR', 'syntax' => CarbonInterface::DIFF_ABSOLUTE]),
            'staleTone'    => $stale ? 'red' : 'muted',
            'hasActivity'  => $production !== null,
            'status'       => self::status($reclaim),
            'statusTone'   => $production ? Tone::forProductionStatus($production->status) : 'muted',
            'responsible'  => $production ? ($production->User?->name ?? 'Desconhecido') : null,
            'company'      => $production ? ($production->Company?->name ?? 'Desconhecido') : null,
            'module'       => $reclaim->status instanceof InternalReturnStatus,
            'cycle'        => (int) ($reclaim->cycle ?: 1),
            'dueAt'        => $reclaim->due_at,
            'breached'     => $reclaim->breached_at !== null || ($reclaim->due_at && $reclaim->due_at->lt($now) && in_array($reclaim->status, [InternalReturnStatus::ASSIGNED, InternalReturnStatus::IN_PROGRESS], true)),
            'conflictWith' => $reclaim->conflict_with_id,
            'requeue'      => $reclaim->requeue_reason ? (self::REQUEUE_LABELS[$reclaim->requeue_reason] ?? $reclaim->requeue_reason) : null,
            'request'      => $reclaim->request_message,
            'state'        => match (true) {
                $production === null        => RowState::FREE,
                (bool) $production->user_id => RowState::ASSIGNED,
                default                     => RowState::STACK,
            },
        ];
    }
}
