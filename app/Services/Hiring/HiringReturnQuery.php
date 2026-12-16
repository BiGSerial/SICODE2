<?php

namespace App\Services\Hiring;

use App\Models\Reclaim;
use App\Services\Reclaims\ReturnD5Query;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Consulta única de "Aguardando retorno interno" da Contratação: a tela, o contador do menu e o Excel leem daqui.
 *
 * A Contratação só vê os retornos internos (RI) que ELA enviou: os que têm espera (`HiringWaiting`) aberta, gravada pelo "Retorno
 * interno" da Lista de Contratação. A linha fica até a Contratação decidir (enviar para viabilidade ou cancelar), mesmo depois de o
 * RI ser resolvido. RI aberto por outra área (viabilidade, análise de projeto, órgão externo) não aparece aqui.
 */
class HiringReturnQuery
{
    public const STATE_OPEN     = 'em_resolucao';
    public const STATE_RESOLVED = 'resolvidos';

    public const STATES = [
        self::STATE_OPEN     => 'Em resolução',
        self::STATE_RESOLVED => 'Resolvidos',
    ];

    public const SORTABLE = ['note', 'rubrica', 'lexp', 'category', 'created_at'];

    /**
     * @param array{search?: ?string, multi?: array<int, string>, typeNote?: ?string, state?: ?string,
     *     filters?: array<string, array<int, string>>, ids?: array<int, int|string>, sort?: ?string, direction?: ?string} $criteria
     */
    public function query(array $criteria = []): Builder
    {
        $sort = in_array($criteria['sort'] ?? null, self::SORTABLE, true) ? $criteria['sort'] : 'created_at';
        $sort = $sort === 'created_at' ? 'reclaims.created_at' : 'n.' . $sort;
        $dir  = ($criteria['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        $query = Reclaim::query()
            ->join('notes as n', 'reclaims.note_id', '=', 'n.id')
            ->select('reclaims.*')
            ->whereExists(fn (QueryBuilder $w) => $this->openWaiting($w))
            ->orderBy($sort, $dir)
            ->orderBy('reclaims.id');

        $this->applyCriteria($query, $criteria);

        return $query;
    }

    /** Relações que a linha (tela e Excel) usa; carregar só para a página. */
    public static function relations(): array
    {
        return [
            'Note:id,note,rubrica,lexp,nexp,type_note,pze,group5,material',
            'Note.Orders' => fn ($q) => $q->select('id', 'note_id', 'ordem', 'statusSist')
                ->where('statusSist', 'not like', 'ENT%')->where('statusSist', 'not like', 'ENC%'),
            'Note.Orders.Operations' => fn ($q) => $q->select('id', 'order_id', 'operacao', 'cenTrab')->where('operacao', '0010'),
            'Note.Files',
            'Note.Files.service',
            'Note.Files.note',
            'Service:uuid,service',
            'Production:id,user_id,status,att_at,completed,completed_at',
            'Production.User:id,name',
            'Waiting.User:id,name',
            'Comments.User:id,name',
        ];
    }

    private function openWaiting(QueryBuilder $w): void
    {
        $w->selectRaw('1')->from('hiring_waitings as hw')
            ->whereColumn('hw.reclaim_id', 'reclaims.id')
            ->where('hw.complete', false);
    }

    private function applyCriteria(Builder $query, array $criteria): void
    {
        $search = trim((string) ($criteria['search'] ?? ''));
        $multi  = collect((array) ($criteria['multi'] ?? []))->map(fn ($v) => trim((string) $v))->filter()->unique()->values()->all();

        if (!empty($criteria['ids'])) {
            $query->whereIn('reclaims.id', (array) $criteria['ids']);
        }

        if ($search !== '') {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $search) . '%';

            $query->where(fn (Builder $q) => $q->where('n.note', 'like', $like)
                ->orWhereExists(fn (QueryBuilder $o) => $o->selectRaw('1')->from('orders as o')->whereColumn('o.note_id', 'n.id')->where('o.ordem', 'like', $like)));
        }

        if ($multi) {
            $query->where(fn (Builder $q) => $q->whereIn('n.note', $multi)
                ->orWhereExists(fn (QueryBuilder $o) => $o->selectRaw('1')->from('orders as o')->whereColumn('o.note_id', 'n.id')->whereIn('o.ordem', $multi)));
        }

        if (in_array((string) ($criteria['typeNote'] ?? ''), ['1', '2'], true)) {
            $query->where('n.type_note', (int) $criteria['typeNote']);
        }

        match ((string) ($criteria['state'] ?? '')) {
            self::STATE_OPEN     => $query->where('reclaims.completed', false),
            self::STATE_RESOLVED => $query->where('reclaims.completed', true),
            default              => null,
        };

        $filters = (array) ($criteria['filters'] ?? []);

        if ($services = $this->values($filters, 'service')) {
            $query->whereIn('reclaims.service_id', $services);
        }

        if ($rubricas = $this->values($filters, 'rubrica')) {
            $query->whereIn('n.rubrica', $rubricas);
        }

        if ($centers = $this->values($filters, 'center')) {
            $query->whereExists(fn (QueryBuilder $o) => $o->selectRaw('1')->from('orders as o')
                ->join('operations as op', 'op.order_id', '=', 'o.id')
                ->whereColumn('o.note_id', 'n.id')
                ->where('op.operacao', '0010')
                ->whereIn('op.cenTrab', $centers));
        }

        if (($codes = app(ReturnD5Query::class)->cityCodes($filters)) !== null) {
            $query->whereIn('n.nexp', $codes);
        }
    }

    /** @param array<string, mixed> $filters */
    private function values(array $filters, string $key): array
    {
        return collect((array) ($filters[$key] ?? []))->filter(fn ($v) => filled($v))->map(fn ($v) => (string) $v)->values()->all();
    }
}
