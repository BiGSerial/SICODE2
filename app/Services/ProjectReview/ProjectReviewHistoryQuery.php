<?php

namespace App\Services\ProjectReview;

use App\Models\Production;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única do Histórico das análises (tela, cartões de decisão e Excel).
 *
 * Entram as produções já decididas na Análise de Projeto (status 5, 31 ou 32, com alguma rodada decidida).
 * "Última decisão" = a rodada decidida mais recente (maior rodada que não está PENDING).
 *
 * Filtros (`$f`, todos opcionais): `search` (nota, pedido, material); `mass` (notas/pedidos/ordens, código inteiro);
 * `type` ('1' Nota | '2' OV); `decision` (última decisão); `companies`, `drafters`, `analysts` (quem decidiu a última rodada);
 * `sentFrom`/`sentTo` (envio da última rodada); `scope` (empresas do usuário de contrato, `ProjectReviewScope`; null = todas).
 */
class ProjectReviewHistoryQuery
{
    public const DECISIONS = [
        'APPROVED'              => ['label' => 'Aprovadas', 'one' => 'Aprovado', 'tone' => 'green', 'icon' => 'ri-checkbox-circle-line'],
        'APPROVED_WITH_REMARKS' => ['label' => 'Com ressalvas', 'one' => 'Aprovado com ressalvas', 'tone' => 'teal', 'icon' => 'ri-error-warning-line'],
        'REJECTED'              => ['label' => 'Reprovadas', 'one' => 'Reprovado', 'tone' => 'red', 'icon' => 'ri-close-circle-line'],
        'FINALIZED'             => ['label' => 'Finalizadas', 'one' => 'Finalizada', 'tone' => 'blue', 'icon' => 'ri-flag-line'],
    ];

    /** Rótulo e tom de qualquer decisão de rodada (inclui a rodada ainda em análise). */
    public static function decision(?string $decision): array
    {
        if ($decision === 'PENDING') {
            return ['label' => 'Em análise', 'tone' => 'amber', 'icon' => 'ri-time-line'];
        }

        $def = self::DECISIONS[$decision] ?? null;

        return $def ? ['label' => $def['one'], 'tone' => $def['tone'], 'icon' => $def['icon']] : ['label' => (string) ($decision ?: '—'), 'tone' => 'muted', 'icon' => null];
    }

    /** `alias.id` é a rodada decidida mais recente da produção. */
    private static function latestDecided(string $alias): string
    {
        return "{$alias}.id = (
            SELECT prd.id FROM project_review_cycles prd
            WHERE prd.production_id = {$alias}.production_id AND prd.decision <> 'PENDING'
            ORDER BY prd.round_number DESC, prd.id DESC
            LIMIT 1
        )";
    }

    public static function build(array $f): Builder
    {
        $query = Production::query()
            ->select('productions.*')
            ->leftJoin('notes', 'notes.id', '=', 'productions.note_id')
            ->whereIn('productions.status', [5, Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH])
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('project_review_cycles')
                ->whereColumn('project_review_cycles.production_id', 'productions.id')
                ->whereIn('project_review_cycles.decision', array_keys(self::DECISIONS)));

        if (array_key_exists('scope', $f) && $f['scope'] !== null) {
            $query->whereIn('productions.company_id', $f['scope'] ?: [0]);
        }

        $search = trim((string) ($f['search'] ?? ''));

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(fn ($q) => $q->where('notes.note', 'like', $term)
                ->orWhere('notes.numPedido', 'like', $term)
                ->orWhere('notes.material', 'like', $term));
        }

        $mass = ProjectReviewQueueQuery::tokens($f['mass'] ?? []);

        if ($mass) {
            $query->where(fn ($outer) => $outer->whereIn('notes.note', $mass)
                ->orWhereIn('notes.numPedido', $mass)
                ->orWhereExists(fn ($q) => $q->selectRaw('1')->from('project_review_orders')
                    ->join('project_review_cycles', 'project_review_cycles.id', '=', 'project_review_orders.cycle_id')
                    ->whereColumn('project_review_cycles.production_id', 'productions.id')
                    ->whereIn('project_review_orders.order_number', $mass)));
        }

        $type = (string) ($f['type'] ?? '');

        if ($type === '2') {
            $query->where('notes.type_note', 2);
        } elseif ($type === '1') {
            $query->where(fn ($q) => $q->where('notes.type_note', '!=', 2)->orWhereNull('notes.type_note'));
        }

        foreach (['companies' => 'productions.company_id', 'drafters' => 'productions.user_id'] as $key => $column) {
            if (!empty($f[$key])) {
                $query->whereIn($column, (array) $f[$key]);
            }
        }

        $decision = (string) ($f['decision'] ?? '');
        $analysts = (array) ($f['analysts'] ?? []);

        if (isset(self::DECISIONS[$decision]) || $analysts) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('project_review_cycles as lc')
                ->whereColumn('lc.production_id', 'productions.id')
                ->whereRaw(self::latestDecided('lc'))
                ->when(isset(self::DECISIONS[$decision]), fn ($w) => $w->where('lc.decision', $decision))
                ->when($analysts, fn ($w) => $w->whereIn('lc.decided_by', $analysts)));
        }

        $from = !empty($f['sentFrom']) ? Carbon::parse($f['sentFrom'])->startOfDay() : null;
        $to   = !empty($f['sentTo']) ? Carbon::parse($f['sentTo'])->endOfDay() : null;

        if ($from || $to) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('project_review_cycles as sc')
                ->whereColumn('sc.production_id', 'productions.id')
                ->whereRaw('sc.round_number = (SELECT MAX(prs.round_number) FROM project_review_cycles prs WHERE prs.production_id = sc.production_id)')
                ->when($from, fn ($w) => $w->where('sc.submitted_at', '>=', $from))
                ->when($to, fn ($w) => $w->where('sc.submitted_at', '<=', $to)));
        }

        return $query;
    }

    /** Ordem: decididas mais recentemente primeiro (id desempata). */
    public static function ordered(array $f): Builder
    {
        return self::build($f)
            ->orderByRaw("(SELECT MAX(pro.decided_at) FROM project_review_cycles pro WHERE pro.production_id = productions.id AND pro.decision <> 'PENDING') DESC")
            ->orderByDesc('productions.id');
    }

    /** Quantas há por última decisão no recorte atual, sem o filtro de decisão (os cartões da tela). Uma consulta. */
    public static function decisionCounts(array $f): array
    {
        unset($f['decision']);

        $counts = self::build($f)->toBase()
            ->reorder()
            ->join('project_review_cycles as dc', fn ($j) => $j->on('dc.production_id', '=', 'productions.id')->whereRaw(self::latestDecided('dc')))
            ->select('dc.decision', DB::raw('count(*) as total'))
            ->groupBy('dc.decision')
            ->pluck('total', 'decision');

        $out = ['total' => (int) $counts->sum()];

        foreach (array_keys(self::DECISIONS) as $key) {
            $out[$key] = (int) ($counts[$key] ?? 0);
        }

        return $out;
    }
}
