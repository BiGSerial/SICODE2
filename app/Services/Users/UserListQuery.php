<?php

namespace App\Services\Users;

use App\Models\User;
use App\Support\SicodeRules;
use App\Support\Users\PersonName;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta única da Gestão de Usuários (Administração → Cadastros → Usuários): a tela, os cartões e o Excel leem daqui
 * para nunca divergirem (docs/admin/USUARIOS.md).
 *
 * Parâmetros (array serializável, o mesmo que vai para o ExportUserListJob):
 *   search  texto livre: busca por contexto (UserIdentityMatcher), ordena pelo mais parecido
 *   tab     active | deleted | all
 *   filters ['company' => [...], 'role' => [...], 'activity' => [...], 'presence' => ['online'|'offline'|'never']]
 *   bulk    lista colada de e-mails, matrículas ou ids (busca em massa exata)
 */
final class UserListQuery
{
    public const ROLES = [
        'superadm'         => 'Super admin',
        'admin'            => 'Admin',
        'management'       => 'Gerente',
        'engineer'         => 'Engenheiro',
        'responsible'      => 'Responsável',
        'operator'         => 'Operador',
        'user'             => 'Usuário',
        'onlyparner'       => 'Empreiteira',
        'analyst'          => 'Analista',
        'contract'         => 'Contratado',
        'can_dispatch'     => 'Pode despachar',
        'btzero'           => 'BTZero',
        'legal_controller' => 'Jurídico — Controlador',
        'legal_field'      => 'Jurídico — Executante',
        'legal_manager'    => 'Jurídico — Gestor',
        'closure_operator' => 'Encerramento — Operador',
        'closure_manager'  => 'Encerramento — Gestor',
    ];

    /** Ids na ordem de relevância da busca por contexto (null = sem busca). */
    private ?array $rankedIds = null;

    public function __construct(
        private readonly User $viewer,
        private readonly array $params,
        private ?UserIdentityMatcher $matcher = null,
    ) {
    }

    /** O perfil contrato (que não é superadm) só enxerga as empresas visíveis dele. */
    public static function isScoped(?User $viewer): bool
    {
        return (bool) $viewer?->contract && !$viewer?->superadm;
    }

    /** Recorte que o usuário logado enxerga. */
    public static function scopeFor(User $viewer): Builder
    {
        return User::withTrashed()
            ->when(self::isScoped($viewer), fn (Builder $q) => $q->whereIn('users.company_id', SicodeRules::visibleCompanyIdsFor($viewer)));
    }

    /** Lista com busca, filtros e situação; ordenada por relevância quando há busca, senão por nome. */
    public function query(): Builder
    {
        $query = $this->filtered(self::scopeFor($this->viewer), withTab: true);

        $ranked = $this->rankedIds();

        if ($ranked !== null) {
            $ranked === []
                ? $query->whereRaw('1 = 0')
                : $query->orderByRaw('FIELD(users.id, ' . implode(',', array_fill(0, count($ranked), '?')) . ')', $ranked);
        }

        return $query->orderBy('users.name');
    }

    /**
     * Contagem dos cartões no mesmo recorte (busca e filtros, sem a situação e sem a conexão: os cartões são elas).
     *
     * @return array{active: int, deleted: int, online: int, never: int}
     */
    public function counts(): array
    {
        $base = $this->filtered(self::scopeFor($this->viewer), withTab: false, withPresence: false);

        $row = $base->toBase()
            ->leftJoin('activeusers as uw', 'uw.user_id', '=', 'users.id')
            ->selectRaw('SUM(users.deleted_at IS NULL) as active')
            ->selectRaw('SUM(users.deleted_at IS NOT NULL) as deleted')
            ->selectRaw('SUM(users.deleted_at IS NULL AND uw.watchdog = 1) as online')
            ->selectRaw('SUM(users.deleted_at IS NULL AND uw.id IS NULL) as never')
            ->first();

        return [
            'active'  => (int) ($row->active ?? 0),
            'deleted' => (int) ($row->deleted ?? 0),
            'online'  => (int) ($row->online ?? 0),
            'never'   => (int) ($row->never ?? 0),
        ];
    }

    /** Motivo de cada linha achada pela busca por contexto (id => UserMatch). */
    public function matches(): array
    {
        $this->rankedIds();

        return $this->matchMemo ?? [];
    }

    private ?array $matchMemo = null;

    private function rankedIds(): ?array
    {
        if ($this->rankedIds !== null) {
            return $this->rankedIds;
        }

        $search = trim((string) ($this->params['search'] ?? ''));

        if ($search === '') {
            return null;
        }

        $this->matcher ??= new UserIdentityMatcher();
        $this->matchMemo = $this->matcher->search($search);

        return $this->rankedIds = array_map('strval', array_keys($this->matchMemo));
    }

    private function filtered(Builder $query, bool $withTab, bool $withPresence = true): Builder
    {
        $filters  = (array) ($this->params['filters'] ?? []);
        $tab      = (string) ($this->params['tab'] ?? 'active');
        $bulk     = array_values(array_filter(array_map('trim', (array) ($this->params['bulk'] ?? []))));
        $roles    = array_values(array_intersect(array_keys(self::ROLES), (array) ($filters['role'] ?? [])));
        $presence = (array) ($filters['presence'] ?? []);

        $ranked = $this->rankedIds();

        return $query
            ->when($withTab && $tab === 'active', fn (Builder $q) => $q->whereNull('users.deleted_at'))
            ->when($withTab && $tab === 'deleted', fn (Builder $q) => $q->whereNotNull('users.deleted_at'))
            ->when($ranked !== null && $ranked !== [], fn (Builder $q) => $q->whereIn('users.id', $ranked))
            ->when($bulk, function (Builder $q) use ($bulk) {
                $registrations = array_values(array_filter(array_map(fn ($v) => PersonName::registration($v), $bulk)));

                $q->where(fn (Builder $w) => $w->whereIn('users.id', $bulk)
                    ->orWhereIn('users.email', array_map('mb_strtolower', $bulk))
                    ->orWhereIn('users.Registration', $bulk)
                    ->orWhereIn('users.Registration', $registrations));
            })
            ->when($filters['company'] ?? [], fn (Builder $q, $ids) => $q->whereIn('users.company_id', $ids))
            ->when($roles, fn (Builder $q) => $q->where(function (Builder $w) use ($roles) {
                foreach ($roles as $role) {
                    $w->orWhere('users.' . $role, true);
                }
            }))
            ->when($filters['activity'] ?? [], fn (Builder $q, $services) => $q->whereHas('ToServices', fn ($s) => $s->whereIn('service_id', $services)))
            ->when($withPresence && $presence, fn (Builder $q) => $q->where(function (Builder $w) use ($presence) {
                foreach ($presence as $p) {
                    match ($p) {
                        'online'  => $w->orWhereRelation('Watchdog', 'watchdog', true),
                        'offline' => $w->orWhereRelation('Watchdog', 'watchdog', false),
                        'never'   => $w->orWhereDoesntHave('Watchdog'),
                        default   => null,
                    };
                }
            }));
    }
}
