<?php

namespace App\Services\ProjectValidation;

use App\Models\{City, ExternalOrganRelease, Note, User, ViabilityApproval};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única das três telas da Validação de projetos (tela, cartões e Excel leem a mesma), para o Responsável e para a Engenharia.
 * A diferença entre os perfis vem de `ProjectValidationProfile`; os critérios (`$f`) passam sempre por `normalize()`, que descarta
 * o que o perfil não tem (ex.: filtro por validador fora da Engenharia).
 *
 * - `pending` (Obras à validar): OV em 46–50 (sem Incorporação) ou Nota em centro VIAB/sem centro, com ordem aberta (fora ENTE/ENCE)
 *   e operação 0010 aberta, sem viabilidade, sem espera de contratação, não emergente e sem liberação de órgão externo pendente.
 * - `control` (Em validação): obra assumida (`viability_approvals`) e ainda não aprovada.
 * - `history` (Validados): obra com validação aprovada (pelo validador ou tácita).
 */
final class ProjectValidationQuery
{
    public const PENDING = 'pending';

    public const CONTROL = 'control';

    public const HISTORY = 'history';

    /** Situação do retorno no "Em validação" (cartões): último retorno aberto, último concluído, sem retorno. */
    public const SITUATIONS = [
        'aberto'    => ['label' => 'Em retorno', 'tone' => 'amber', 'icon' => 'ri-arrow-go-back-line', 'hint' => 'O último retorno enviado ainda não foi resolvido'],
        'concluido' => ['label' => 'Retorno concluído', 'tone' => 'green', 'icon' => 'ri-checkbox-circle-line', 'hint' => 'O último retorno foi resolvido: a obra voltou para a validação'],
        'sem'       => ['label' => 'Sem retorno', 'tone' => 'blue', 'icon' => 'ri-time-line', 'hint' => 'Assumida e ainda sem retorno enviado'],
    ];

    /** Forma da validação no "Validados" (cartões). */
    public const FORMS = [
        'manual' => ['label' => 'Pelo validador', 'tone' => 'green', 'icon' => 'ri-user-follow-line', 'hint' => 'Aprovada pelo validador'],
        'tacita' => ['label' => 'Tácitas', 'tone' => 'amber', 'icon' => 'ri-timer-flash-line', 'hint' => 'Prazo de validação vencido: o sistema aprovou'],
    ];

    /** Filtros da tela (`WithListFilters`) que a consulta entende. */
    public const LIST_FILTERS = ['operacao', 'rubrica', 'region', 'regional', 'city', 'validator'];

    /**
     * Critérios limpos: só chaves conhecidas, listas de strings e o que o perfil permite.
     *
     * @return array{search: string, mass: array<int, string>, type: string, filters: array<string, array<int, string>>, noAttribution: bool, situation: string, form: string, from: ?string, to: ?string, ids: array<int, int>}
     */
    public static function normalize(array $f, ProjectValidationProfile $profile): array
    {
        $filters = [];

        foreach (self::LIST_FILTERS as $key) {
            $values = array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($f['filters'][$key] ?? [])), fn ($v) => $v !== ''));

            if ($values) {
                $filters[$key] = $values;
            }
        }

        if (!$profile->hasValidatorFilter()) {
            unset($filters['validator']);
        }

        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        return [
            'search'        => trim((string) ($f['search'] ?? '')),
            'mass'          => self::tokens($f['mass'] ?? []),
            'type'          => in_array((string) ($f['type'] ?? ''), ['1', '2'], true) ? (string) $f['type'] : '',
            'filters'       => $filters,
            'noAttribution' => $profile->hasNoAttributionToggle() && !empty($f['noAttribution']),
            'situation'     => isset(self::SITUATIONS[$f['situation'] ?? '']) ? (string) $f['situation'] : '',
            'form'          => isset(self::FORMS[$f['form'] ?? '']) ? (string) $f['form'] : '',
            'from'          => $date($f['from'] ?? null),
            'to'            => $date($f['to'] ?? null),
            'ids'           => array_values(array_filter(array_map('intval', (array) ($f['ids'] ?? [])), fn ($id) => $id > 0)),
        ];
    }

    /** Códigos da busca em massa: um por linha ou separados por espaço, vírgula ou ponto e vírgula. */
    public static function tokens(array|string|null $value): array
    {
        $parts = is_array($value) ? $value : (preg_split('/[\s,;]+/', trim((string) $value)) ?: []);

        return array_values(array_unique(array_filter(array_map(fn ($t) => trim((string) $t), $parts), fn ($t) => $t !== '')));
    }

    /** Consulta da tela, já ordenada. `$f` precisa vir de `normalize()`. */
    public static function build(string $kind, ProjectValidationProfile $profile, User $user, array $f): Builder
    {
        $query = match ($kind) {
            self::CONTROL => self::control($profile, $user, $f),
            self::HISTORY => self::history($profile, $user, $f),
            default       => self::pending($profile, $f),
        };

        self::applyCommon($query, $f);

        return match ($kind) {
            self::CONTROL => $query->orderBy('notes.is45', 'DESC')->orderBy('notes.type_note', 'DESC')->orderBy('notes.dt_status')->orderBy('notes.id'),
            self::HISTORY => $query->orderBy('notes.type_note', 'DESC')->orderBy('notes.dt_status')->orderBy('notes.id'),
            default       => $query->orderBy('notes.is45', 'DESC')->orderBy('notes.dt_status')->orderBy('notes.id'),
        };
    }

    /** Cartões do "Em validação": total e por situação do retorno, no recorte atual sem a situação. */
    public static function controlCounts(ProjectValidationProfile $profile, User $user, array $f): array
    {
        $f['situation'] = '';
        $counts         = ['total' => self::build(self::CONTROL, $profile, $user, $f)->reorder()->count()];

        foreach (array_keys(self::SITUATIONS) as $situation) {
            $counts[$situation] = self::build(self::CONTROL, $profile, $user, ['situation' => $situation] + $f)->reorder()->count();
        }

        return $counts;
    }

    /** Cartões do "Validados": total e por forma (validador × tácita), no recorte atual sem a forma. */
    public static function historyCounts(ProjectValidationProfile $profile, User $user, array $f): array
    {
        $f['form'] = '';
        $counts    = ['total' => self::build(self::HISTORY, $profile, $user, $f)->reorder()->count()];

        foreach (array_keys(self::FORMS) as $form) {
            $counts[$form] = self::build(self::HISTORY, $profile, $user, ['form' => $form] + $f)->reorder()->count();
        }

        return $counts;
    }

    /** Relações da linha (carregadas só para a página ou o lote do Excel). */
    public static function relations(string $kind): array
    {
        $relations = [
            'Orders'            => fn ($q) => $q->where('statusSist', 'not like', 'ENT%')->where('statusSist', 'not like', 'ENC%')->orderBy('ordem'),
            'Orders.Operations' => fn ($q) => $q->where('operacao', '0010'),
            'Approval.User:id,name',
        ];

        if ($kind === self::CONTROL) {
            $relations['Approval.Reclaims'] = fn ($q) => $q->orderBy('reclaims.id');
            $relations[]                    = 'Approval.Reclaims.Production:id,status';
        }

        if ($kind === self::HISTORY) {
            $relations['Viabilities'] = fn ($q) => $q->orderBy('id');
        }

        return $relations;
    }

    // ── Bases ───────────────────────────────────────────────────────────────

    private static function pending(ProjectValidationProfile $profile, array $f): Builder
    {
        $query = Note::query()->select('notes.*')
            ->whereIn('notes.id', self::pendingCandidateIds($profile))
            ->withoutPendingExternalOrganReleaseInStatuses(ExternalOrganRelease::TRACKED_STATUSES)
            ->whereHas('Orders', function (Builder $q) {
                $q->where('statusSist', 'not like', 'ENTE%')
                    ->where('statusSist', 'not like', 'ENCE%')
                    ->whereHas('Operations', fn ($op) => $op->where('operacao', '0010')->where('status', 'like', 'ABER%'));
            })
            ->whereDoesntHave('Viabilities')
            ->whereDoesntHave('Waitings')
            ->where(fn (Builder $q) => $q->where('txpriority', '!=', 'Emergente')->orWhereNull('txpriority'));

        if ($profile->listShowsAssumed() && !$f['noAttribution']) {
            $query->whereDoesntHave('Approval', fn ($q) => $q->where('approved', true));
        } else {
            $query->whereDoesntHave('Approval');
        }

        return $query;
    }

    /**
     * Notas que podem entrar na fila (OV nos status 46-50 fora da Incorporação; nota no centro VIAB ou sem centro), resolvidas antes pelo
     * índice de `notes` (type_note, nstats): com o `OR` dentro da consulta principal o MariaDB varria `orders` inteira e cruzava com
     * `notes` (~4 s por tela; assim, ~0,3 s). Uma consulta por ramo do `OR`, para cada uma usar o índice.
     *
     * @return array<int, int>
     */
    private static function pendingCandidateIds(ProjectValidationProfile $profile): array
    {
        // Só o id sai do índice (type_note, nstats, rubrica…); pedir outra coluna (ou filtrar `pze` no SQL) fazia varrer as ~700 mil notas
        // (~2 s). O PZE das poucas OVs é lido depois pela chave primária.
        $ovs = DB::table('notes')
            ->where('type_note', 2)
            ->whereIn('nstats', [46, 47, 48, 49, 50])
            ->whereNotIn('rubrica', ['Incoporação'])
            ->pluck('id');

        if ($profile->listExcludesPze25() && $ovs->isNotEmpty()) {
            // Mesma regra do SQL `pze != '25'`: PZE nulo também fica fora.
            $ovs = DB::table('notes')->whereIn('id', $ovs->all())->get(['id', 'pze'])
                ->filter(fn ($row) => $row->pze !== null && (string) $row->pze !== '25')
                ->pluck('id');
        }

        $notes = DB::table('notes')
            ->where('type_note', 1)
            ->where(fn ($w) => $w->where('centerjob', 'like', 'VIAB%')->orWhereNull('centerjob'))
            ->pluck('id');

        return $ovs->merge($notes)->map(fn ($id) => (int) $id)->all();
    }

    private static function control(ProjectValidationProfile $profile, User $user, array $f): Builder
    {
        $visible    = $profile->visibleUserIds($user);
        $validators = $f['filters']['validator'] ?? [];
        $latest     = '(SELECT MAX(r2.id) FROM viability_approval_reclaim AS vr2 JOIN reclaims AS r2 ON r2.id = vr2.reclaim_id'
            . ' WHERE vr2.viability_approval_id = viability_approvals.id)';

        // `notes.id IN (aprovações)` em vez de `whereHas`: o EXISTS correlacionado varria `notes` (centenas de milhares de linhas).
        return Note::query()->select('notes.*')->whereIn('notes.id', ViabilityApproval::query()->select('note_id')->where(function (Builder $q) use ($profile, $visible, $validators, $latest, $f) {
            $q->where('approved', false)
                ->when($profile->controlExcludesTacit(), fn ($w) => $w->where('tacit', false))
                ->when($visible !== null, fn ($w) => $w->whereIn('user_id', $visible))
                ->when($validators, fn ($w) => $w->whereIn('user_id', $validators));

            match ($f['situation']) {
                'sem'       => $q->whereDoesntHave('Reclaims'),
                'aberto'    => $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('reclaims as r1')->whereRaw("r1.id = {$latest}")->where('r1.completed', false)),
                'concluido' => $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('reclaims as r1')->whereRaw("r1.id = {$latest}")->where('r1.completed', true)),
                default     => null,
            };
        }));
    }

    private static function history(ProjectValidationProfile $profile, User $user, array $f): Builder
    {
        $visible = $profile->visibleUserIds($user);

        return Note::query()->select('notes.*')->whereIn('notes.id', ViabilityApproval::query()->select('note_id')->where(function (Builder $q) use ($visible, $f) {
            $q->where('approved', true)
                ->when($visible !== null, fn ($w) => $w->whereIn('user_id', $visible))
                ->when($f['form'] === 'tacita', fn ($w) => $w->where('tacit', true))
                ->when($f['form'] === 'manual', fn ($w) => $w->where(fn ($t) => $t->where('tacit', false)->orWhereNull('tacit')))
                ->when($f['from'], fn ($w) => $w->where('approved_at', '>=', $f['from'] . ' 00:00:00'))
                ->when($f['to'], fn ($w) => $w->where('approved_at', '<=', $f['to'] . ' 23:59:59'));
        }));
    }

    // ── Critérios comuns ────────────────────────────────────────────────────

    private static function applyCommon(Builder $query, array $f): void
    {
        $filters = $f['filters'];

        $query->when($f['ids'], fn ($q) => $q->whereIn('notes.id', $f['ids']))
            ->when($f['type'] !== '', fn ($q) => $q->where('notes.type_note', (int) $f['type']))
            ->when($f['search'] !== '', function ($q) use ($f) {
                $term = '%' . $f['search'] . '%';
                $q->where(fn ($w) => $w->where('notes.note', 'like', $term)->orWhereHas('Orders', fn ($o) => $o->where('ordem', 'like', $term)));
            })
            ->when($f['mass'], function ($q) use ($f) {
                $q->where(fn ($w) => $w->whereIn('notes.note', $f['mass'])->orWhereHas('Orders', fn ($o) => $o->whereIn('ordem', $f['mass'])));
            })
            ->when($filters['rubrica'] ?? [], fn ($q, $values) => $q->whereIn('notes.rubrica', $values))
            ->when($filters['operacao'] ?? [], function ($q, $values) {
                // "Empreiteira": centro de trabalho (cenTrab) da operação 0010 de uma ordem da obra.
                $q->whereHas('Orders.Operations', fn ($op) => $op->where('operacao', '0010')->whereIn('cenTrab', $values));
            });

        $region   = $filters['region'] ?? [];
        $regional = $filters['regional'] ?? [];
        $city     = $filters['city'] ?? [];

        if ($region || $regional || $city) {
            // Região/Regional/Município viram códigos de município (rdMunicipio), comparados com notes.nexp.
            $codes = City::query()
                ->when($region, fn ($q) => $q->whereIn('regiao', $region))
                ->when($regional, fn ($q) => $q->whereIn('baseConstrucao', $regional))
                ->when($city, fn ($q) => $q->whereIn('rdMunicipio', $city))
                ->whereNotNull('rdMunicipio')
                ->pluck('rdMunicipio')
                ->map(fn ($v) => trim((string) $v))
                ->unique()->values()->all();

            $query->whereIn('notes.nexp', $codes);
        }
    }
}
