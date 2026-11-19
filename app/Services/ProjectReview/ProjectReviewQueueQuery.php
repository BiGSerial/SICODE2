<?php

namespace App\Services\ProjectReview;

use App\Models\Production;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Consulta única da Lista para Analisar (Análise de Projeto): a tela, a contagem e o Excel leem a mesma, para nunca divergirem.
 *
 * Filtros (`$f`, todos opcionais):
 *  - `tab`: pending (em análise) | history (já decididas);
 *  - `search`: nota, pedido ou material; `mass`: lista de notas/pedidos/ordens (busca em massa);
 *  - `type`: '1' Nota | '2' OV; `kind`: inicial | retorno (retorno = já teve rodada reprovada ou é a 2ª rodada em diante);
 *  - `companies`: ids de empresa; `drafters`: ids do desenhista; `noteStatus`: status atual da nota no SAP (`notes.nstats`);
 *  - `costShare`: client_51 | company_51 | both_51; `costMetric` + `costOperator` + `costValue`: valor de uma ordem da última rodada;
 *  - `sentFrom` / `sentTo`: data de envio da última rodada; `ids`: só estas produções (exportar selecionadas).
 *
 * Desempenho: a nota entra por JOIN (ordenação e filtros sem subconsulta por linha) e nada é contado no SELECT;
 * o que a linha mostra é carregado depois da paginação, só para a página (`ProjectReviewQueueRowPresenter`).
 */
class ProjectReviewQueueQuery
{
    public const COST_SHARES = ['client_51', 'company_51', 'both_51'];

    public const COST_METRICS = ['total_cost', 'company_cost', 'client_cost'];

    /** Rodada mais recente da produção (a que a lista mostra em Ordens e Enviado em). */
    private const LATEST_CYCLE = 'project_review_cycles.id = (
        SELECT prc2.id FROM project_review_cycles prc2
        WHERE prc2.production_id = project_review_cycles.production_id
        ORDER BY prc2.round_number DESC, prc2.id DESC
        LIMIT 1
    )';

    public static function build(array $f): Builder
    {
        $query = Production::query()
            ->select('productions.*')
            ->leftJoin('notes', 'notes.id', '=', 'productions.note_id');

        if (($f['tab'] ?? 'pending') === 'history') {
            $query->whereIn('productions.status', [5, Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH])
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('project_review_cycles')
                    ->whereColumn('project_review_cycles.production_id', 'productions.id')
                    ->whereIn('decision', ['APPROVED', 'APPROVED_WITH_REMARKS', 'REJECTED', 'FINALIZED']));
        } else {
            $query->where('productions.status', Production::STATUS_IN_PROJECT_REVIEW);
        }

        if (!empty($f['ids'])) {
            $query->whereIn('productions.id', array_map('intval', (array) $f['ids']));
        }

        $search = trim((string) ($f['search'] ?? ''));

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(fn ($q) => $q->where('notes.note', 'like', $term)
                ->orWhere('notes.numPedido', 'like', $term)
                ->orWhere('notes.material', 'like', $term));
        }

        $mass = self::tokens($f['mass'] ?? []);

        if ($mass) {
            $query->where(function ($outer) use ($mass) {
                $outer->whereIn('notes.note', $mass)
                    ->orWhereIn('notes.numPedido', $mass)
                    ->orWhereExists(fn ($q) => $q->selectRaw('1')
                        ->from('project_review_orders')
                        ->join('project_review_cycles', 'project_review_cycles.id', '=', 'project_review_orders.cycle_id')
                        ->whereColumn('project_review_cycles.production_id', 'productions.id')
                        ->whereIn('project_review_orders.order_number', $mass));
            });
        }

        $type = (string) ($f['type'] ?? '');

        if ($type === '2') {
            $query->where('notes.type_note', 2);
        } elseif ($type === '1') {
            $query->where(fn ($q) => $q->where('notes.type_note', '!=', 2)->orWhereNull('notes.type_note'));
        }

        $kind = (string) ($f['kind'] ?? '');

        if ($kind === 'retorno') {
            $query->where(fn ($q) => self::whereReturn($q));
        } elseif ($kind === 'inicial') {
            $query->whereNot(fn ($q) => self::whereReturn($q));
        }

        if (!empty($f['companies'])) {
            $query->whereIn('productions.company_id', (array) $f['companies']);
        }

        if (!empty($f['drafters'])) {
            $query->whereIn('productions.user_id', (array) $f['drafters']);
        }

        if (!empty($f['noteStatus'])) {
            $query->whereIn('notes.nstats', (array) $f['noteStatus']);
        }

        self::applySentDate($query, $f['sentFrom'] ?? null, $f['sentTo'] ?? null);
        self::applyCost($query, $f);

        return $query;
    }

    /** Ordem da fila: OVs primeiro, depois quem tem menos prazo, depois a mais antiga (id desempata). */
    public static function ordered(array $f): Builder
    {
        return self::build($f)
            ->orderByRaw('CASE WHEN notes.type_note = 2 THEN 0 ELSE 1 END')
            ->orderByRaw('COALESCE(notes.days_left, 2147483647)')
            ->orderBy('productions.created_at')
            ->orderBy('productions.id');
    }

    /** Retorno: a produção já teve rodada reprovada (no ciclo ou no histórico de status) ou está da 2ª rodada em diante. */
    private static function whereReturn($q): void
    {
        $q->whereExists(fn ($s) => $s->selectRaw('1')->from('project_review_cycles')
            ->whereColumn('project_review_cycles.production_id', 'productions.id')
            ->where(fn ($w) => $w->where('round_number', '>', 1)->orWhere('decision', 'REJECTED')))
            ->orWhereExists(fn ($s) => $s->selectRaw('1')->from('notetimelines')
                ->whereColumn('notetimelines.production_id', 'productions.id')
                ->where('notetimelines.status', Production::STATUS_REJECTED_PROJECT_REVIEW));
    }

    private static function applySentDate(Builder $query, ?string $from, ?string $to): void
    {
        $from = $from ? Carbon::parse($from)->startOfDay() : null;
        $to   = $to ? Carbon::parse($to)->endOfDay() : null;

        if (!$from && !$to) {
            return;
        }

        $query->whereExists(fn ($q) => $q->selectRaw('1')->from('project_review_cycles')
            ->whereColumn('project_review_cycles.production_id', 'productions.id')
            ->whereRaw(self::LATEST_CYCLE)
            ->when($from, fn ($w) => $w->where('project_review_cycles.submitted_at', '>=', $from))
            ->when($to, fn ($w) => $w->where('project_review_cycles.submitted_at', '<=', $to)));
    }

    private static function applyCost(Builder $query, array $f): void
    {
        $share = (string) ($f['costShare'] ?? '');

        if (in_array($share, self::COST_SHARES, true)) {
            $client  = '(project_review_orders.client_cost / NULLIF(project_review_orders.total_cost, 0)) >= 0.51';
            $company = '(project_review_orders.company_cost / NULLIF(project_review_orders.total_cost, 0)) >= 0.51';

            self::whereLatestOrders($query, function ($orders) use ($share, $client, $company) {
                $orders->where('project_review_orders.total_cost', '>', 0);

                match ($share) {
                    'client_51'  => $orders->whereRaw($client),
                    'company_51' => $orders->whereRaw($company),
                    default      => $orders->where(fn ($w) => $w->whereRaw($client)->orWhereRaw($company)),
                };
            });
        }

        $metric   = (string) ($f['costMetric'] ?? '');
        $operator = (string) ($f['costOperator'] ?? '>');
        $value    = $f['costValue'] ?? null;

        if (in_array($metric, self::COST_METRICS, true) && in_array($operator, ['>', '<'], true) && is_numeric($value)) {
            self::whereLatestOrders($query, fn ($orders) => $orders->where('project_review_orders.' . $metric, $operator, (float) $value));
        }
    }

    private static function whereLatestOrders(Builder $query, \Closure $orderFilter): void
    {
        $query->whereExists(function ($q) use ($orderFilter) {
            $q->selectRaw('1')->from('project_review_orders')
                ->join('project_review_cycles', 'project_review_cycles.id', '=', 'project_review_orders.cycle_id')
                ->whereColumn('project_review_cycles.production_id', 'productions.id')
                ->whereRaw(self::LATEST_CYCLE);
            $orderFilter($q);
        });
    }

    /** Busca em massa: texto colado (ou lista) → códigos únicos, sem vazios. */
    public static function tokens(array|string|null $value): array
    {
        $parts = is_array($value) ? $value : (preg_split('/[\s,;]+/', trim((string) $value)) ?: []);

        return array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), $parts), fn ($t) => $t !== '')));
    }
}
