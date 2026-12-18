<?php

namespace App\Services\WorkSchedules;

use App\Enum\WorkScheduleRequestStatus;
use App\Models\{City, Company, Note, User, UserRegion, WorkScheduleRequest};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única da caixa "Sem programação": a lista, a contagem e o Excel leem daqui, então nunca divergem.
 * Visibilidade pelas bases e empresas de quem olha (WorkScheduleRoles).
 */
class PendingWorksQuery
{
    /** Filtros multi-seleção, na ordem da tela. */
    public const FILTERS = [
        'company'     => 'Empreiteira',
        'rubrica'     => 'Rubrica',
        'region'      => 'Região',
        'regional'    => 'Regional',
        'city'        => 'Município',
        'programmer'  => 'Programador',
        'responsible' => 'Responsável',
    ];

    /** Tipo da obra (`notes.type_note`). */
    public const TYPES = ['1' => 'Nota', '2' => 'OV', '' => 'Ambos'];

    /** Atalho pelo fim planejado da operação 20. */
    public const DEADLINES = ['' => 'Todos', 'no_prazo' => 'No prazo', 'vencendo' => 'Vencendo', 'vencido' => 'Vencidos'];

    /** Atalho pelo envio à parceira (pedido aberto em `work_schedule_requests`). */
    public const SENDINGS = ['' => 'Todas', 'nao_enviada' => 'Não enviadas', 'aguardando' => 'Aguardando a parceira', 'proposta' => 'Para aprovar'];

    /** Dias antes do fim planejado em que a obra passa a "vencendo" (a mesma faixa âmbar da tela). */
    public const WARN_DAYS = 15;

    public function __construct(
        private readonly EligibleWorksQuery $eligible,
        private readonly WorkScheduleRoles $roles,
    ) {
    }

    /**
     * Critérios conhecidos, já no formato que a consulta espera (a tela e o Job mandam o mesmo array).
     *
     * @param array<string, mixed> $params
     *
     * @return array{search: string, type: string, deadline: string, sending: string, filters: array<string, array<int, string>>}
     */
    public function normalize(array $params): array
    {
        $filters = [];

        foreach (array_keys(self::FILTERS) as $key) {
            $values = array_map('strval', array_filter((array) ($params['filters'][$key] ?? []), 'is_scalar'));
            $values = array_values(array_filter($values, fn (string $value) => $value !== ''));

            if ($values) {
                $filters[$key] = $values;
            }
        }

        $type     = (string) ($params['type'] ?? '');
        $deadline = (string) ($params['deadline'] ?? '');
        $sending  = (string) ($params['sending'] ?? '');

        return [
            'search'   => trim((string) ($params['search'] ?? '')),
            'type'     => array_key_exists($type, self::TYPES) ? $type : '',
            'deadline' => array_key_exists($deadline, self::DEADLINES) ? $deadline : '',
            'sending'  => array_key_exists($sending, self::SENDINGS) ? $sending : '',
            'filters'  => $filters,
        ];
    }

    /** @param array<string, mixed> $params */
    public function query(User $user, array $params): Builder
    {
        $criteria = $this->normalize($params);
        $query    = $this->roles->scopeVisible($this->eligible->withoutSchedule(), $user);

        $this->applySearch($query, $criteria['search']);
        $this->applyDeadline($query, $criteria['deadline']);
        $this->applySending($query, $criteria['sending']);
        $this->applyFilters($query, $criteria['filters']);

        return $query
            ->when($criteria['type'] !== '', fn (Builder $q) => $q->where('notes.type_note', (int) $criteria['type']))
            ->orderBy('eligible.planned_end')
            ->orderBy('notes.note');
    }

    /** Nota, Ordem ou PEP. */
    private function applySearch(Builder $query, string $term): void
    {
        if ($term === '') {
            return;
        }

        $like = '%' . $term . '%';

        $query->where(fn (Builder $q) => $q
            ->where('notes.note', 'like', $like)
            ->orWhereHas('Orders', fn (Builder $order) => $order->where(fn (Builder $o) => $o->where('ordem', 'like', $like)->orWhere('pep', 'like', $like))));
    }

    /** As mesmas faixas do selo da tela: vencido, até WARN_DAYS dias e acima disso. */
    private function applyDeadline(Builder $query, string $deadline): void
    {
        $today = now()->startOfDay();
        $limit = $today->copy()->addDays(self::WARN_DAYS + 1);

        match ($deadline) {
            'vencido'  => $query->where('eligible.planned_end', '<', $today),
            'vencendo' => $query->where('eligible.planned_end', '>=', $today)->where('eligible.planned_end', '<', $limit),
            'no_prazo' => $query->where('eligible.planned_end', '>=', $limit),
            default    => null,
        };
    }

    /** Pelo pedido aberto à parceira: nenhum, esperando a data dela ou com proposta para aprovar. */
    private function applySending(Builder $query, string $sending): void
    {
        $open = fn (array $statuses) => fn (QueryBuilder $sub) => $sub->from('work_schedule_requests as r')
            ->whereColumn('r.note_id', 'notes.id')
            ->whereIn('r.status', $statuses);

        match ($sending) {
            'nao_enviada' => $query->whereNotExists($open(WorkScheduleRequestStatus::openValues())),
            'aguardando'  => $query->whereExists($open([WorkScheduleRequestStatus::WAITING->value])),
            'proposta'    => $query->whereExists($open([WorkScheduleRequestStatus::PROPOSED->value])),
            default       => null,
        };
    }

    /**
     * Quantas obras da caixa estão em cada situação do envio, com os mesmos critérios da tela (menos o próprio envio): os cartões
     * "Não enviadas", "Aguardando a parceira" e "Para aprovar". Uma consulta.
     *
     * @param array<string, mixed> $params
     *
     * @return array{total: int, nao_enviada: int, aguardando: int, proposta: int}
     */
    public function sendingCounts(User $user, array $params): array
    {
        $open = 'EXISTS (SELECT 1 FROM work_schedule_requests r WHERE r.note_id = notes.id AND r.status = ?)';

        $works = $this->query($user, ['sending' => ''] + $params)->reorder()
            ->select('notes.id')
            ->selectRaw($open . ' as waiting', [WorkScheduleRequestStatus::WAITING->value])
            ->selectRaw($open . ' as proposed', [WorkScheduleRequestStatus::PROPOSED->value]);

        $row = DB::query()->fromSub($works, 'w')
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(waiting), 0) as waiting, COALESCE(SUM(proposed), 0) as proposed')
            ->first();

        return [
            'total'       => (int) $row->total,
            'nao_enviada' => (int) $row->total - (int) $row->waiting - (int) $row->proposed,
            'aguardando'  => (int) $row->waiting,
            'proposta'    => (int) $row->proposed,
        ];
    }

    /**
     * Pedido aberto à parceira das obras de uma página (uma consulta).
     *
     * @param array<int, int> $noteIds
     *
     * @return array<int, WorkScheduleRequest> por note_id
     */
    public function openRequests(array $noteIds): array
    {
        if (!$noteIds) {
            return [];
        }

        return WorkScheduleRequest::query()->open()->whereIn('note_id', $noteIds)
            ->with(['Company:id,name', 'Proposals:id,work_schedule_request_id,planned_date'])
            ->orderBy('id')
            ->get()
            ->keyBy('note_id')
            ->all();
    }

    /** @param array<string, array<int, string>> $filters */
    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['rubrica'] ?? null, fn (Builder $q, array $values) => $q->whereIn('notes.rubrica', $values))
            ->when($filters['company'] ?? null, fn (Builder $q, array $values) => $q->where(function (Builder $any) use ($values): void {
                foreach ($values as $company) {
                    $any->orWhere(fn (QueryBuilder $sub) => $this->currentCompany($sub), '=', $company);
                }
            }));

        foreach (['region' => 'regiao', 'regional' => 'baseConstrucao', 'city' => 'rdMunicipio'] as $key => $column) {
            if (!empty($filters[$key])) {
                $this->whereCity($query, $column, $filters[$key]);
            }
        }

        // Programador e responsável: as bases associadas e as obras contratadas pelas empresas sob a responsabilidade da pessoa (a mesma
        // regra da visibilidade, WorkScheduleRoles).
        foreach (['programmer', 'responsible'] as $key) {
            if (!empty($filters[$key])) {
                $people = $filters[$key];
                $query->where(fn (Builder $any) => $any
                    ->whereIn('notes.nexp', City::query()->whereIn('baseConstrucao', UserRegion::query()->whereIn('user_id', $people)->select('region'))->select('rdMunicipio'))
                    ->orWhereIn('notes.id', self::notesHiredBy(DB::table('company_user')->whereIn('user_id', $people)->select('company_id'))));
            }
        }
    }

    /** @param array<int, string>|Builder $values */
    private function whereCity(Builder $query, string $column, array|Builder $values): void
    {
        $query->whereIn('notes.nexp', City::query()->whereIn($column, $values)->select('rdMunicipio'));
    }

    /** Empreiteira atual da obra (subconsulta de uma linha): a da contratação mais recente. */
    private function currentCompany(QueryBuilder $sub): void
    {
        $this->hirings($sub)
            ->whereColumn('o.note_id', 'notes.id')
            ->orderByDesc('v.hired_at')
            ->orderByDesc('v.id')
            ->limit(1)
            ->select('v.company_id');
    }

    /** Empreiteira atual da obra (a mesma regra da coluna e do filtro). */
    public function currentCompanyId(int $noteId): ?string
    {
        $company = $this->hirings(DB::query())
            ->where('o.note_id', $noteId)
            ->orderByDesc('v.hired_at')
            ->orderByDesc('v.id')
            ->value('v.company_id');

        return $company === null ? null : (string) $company;
    }

    /**
     * Obras (ids de `notes`) com contratação em vigor de uma das empresas. Semijunção sem correlação: serve à visibilidade do responsável
     * pelas empresas sob a responsabilidade dele, que olha todas as contratações da obra e não só a mais recente.
     *
     * @param array<int, string>|QueryBuilder $companies
     */
    public static function notesHiredBy(array|QueryBuilder $companies): QueryBuilder
    {
        return self::hiringsFrom(DB::query())->whereIn('v.company_id', $companies)->select('o.note_id');
    }

    /** Contratações em vigor das Ordens: viabilidade contratada e não cancelada. */
    private function hirings(QueryBuilder $query): QueryBuilder
    {
        return self::hiringsFrom($query);
    }

    private static function hiringsFrom(QueryBuilder $query): QueryBuilder
    {
        return $query->from('orders as o')
            ->join('order_viability as ov', 'ov.order_id', '=', 'o.id')
            ->join('viabilities as v', 'v.id', '=', 'ov.viability_id')
            ->where('v.hired', true)
            ->where('v.canceled', false);
    }

    /**
     * Ordens sem programação e empreiteira atual das obras de uma página (duas consultas no total, em vez de uma por linha).
     *
     * @param array<int, int> $noteIds
     *
     * @return array{orders: array<int, array<int, object>>, companies: array<int, string>, companyIds: array<int, string>}
     */
    public function details(array $noteIds): array
    {
        if (!$noteIds) {
            return ['orders' => [], 'companies' => [], 'companyIds' => []];
        }

        $orders = $this->eligible->ordersWithoutSchedule()
            ->whereIn('o.note_id', $noteIds)
            ->orderBy('o.ordem')
            ->get(['o.id', 'o.note_id', 'o.ordem', 'o.pep']);

        // Em ordem crescente, a contratação mais recente sobrescreve as anteriores (o mesmo critério de `currentCompany`).
        $hirings = $this->hirings(DB::query())
            ->join('companies as c', 'c.id', '=', 'v.company_id')
            ->whereIn('o.note_id', $noteIds)
            ->orderBy('v.hired_at')
            ->orderBy('v.id')
            ->get(['o.note_id', 'c.id', 'c.name'])
            ->keyBy('note_id');

        return [
            'orders'     => $orders->groupBy('note_id')->map->all()->all(),
            'companies'  => $hirings->map(fn (object $hiring) => (string) $hiring->name)->all(),
            'companyIds' => $hirings->map(fn (object $hiring) => (string) $hiring->id)->all(),
        ];
    }

    /**
     * Quantidade de obras sem programação por regional (todas, sem o recorte de quem olha). A chave vazia reúne as obras cujo município
     * não tem regional cadastrada.
     *
     * @return array<string, int>
     */
    public function pendingByBase(): array
    {
        $bases = City::query()->orderBy('id')->pluck('baseConstrucao', 'rdMunicipio');

        return $this->eligible->withoutSchedule()->toBase()
            ->groupBy('notes.nexp')
            ->select('notes.nexp')
            ->selectRaw('COUNT(*) as total')
            ->get()
            ->groupBy(fn (object $row) => (string) ($bases[$row->nexp] ?? ''))
            ->map(fn ($rows) => (int) $rows->sum('total'))
            ->all();
    }

    /**
     * Opções dos filtros que dependem do universo da caixa (Rubrica e Empreiteira).
     *
     * @return array<string, array<int, array{v: string, l: string}>>
     */
    public function options(): array
    {
        $rubricas = Note::query()
            ->whereIn('id', $this->eligible->orders()->select('o.note_id'))
            ->whereNotNull('rubrica')->where('rubrica', '!=', '')
            ->distinct()->orderBy('rubrica')->pluck('rubrica');

        return [
            'company' => Company::query()->orderBy('name')->get(['id', 'name'])->map(fn (Company $c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all(),
            'rubrica' => $rubricas->map(fn ($rubrica) => ['v' => (string) $rubrica, 'l' => (string) $rubrica])->all(),
        ];
    }
}
