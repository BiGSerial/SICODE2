<?php

namespace App\Services\Users;

use App\Models\{User, UserIdentityHistory};
use App\Support\SicodeRules;
use App\Support\Users\PersonName;
use Illuminate\Support\Collection;

/**
 * Busca por contexto de usuários (docs/admin/USUARIOS.md): acha a mesma pessoa mesmo com o nome escrito de outro jeito,
 * outro e-mail ou outra empresa. Serve ao assistente "Novo usuário" (evitar cadastro duplicado) e à busca da lista.
 *
 * Lê todos os usuários (removidos incluídos) e o histórico de identidade numa consulta cada e pontua em PHP: a base tem
 * centenas de pessoas, e a comparação (pedaços do nome, pronúncia, erro de digitação, e-mail × nome) não cabe num LIKE.
 *
 * Nota: o sinal mais forte vale; cada sinal independente a mais (≥ 40) soma 10, até 100.
 */
final class UserIdentityMatcher
{
    public const PROBABLE = 70;

    public const SIMILAR = 45;

    public const WEAK = 30;

    /** @var array<string, array{id: string, name: string, email: string, registration: string, company_id: ?string, tokens: list<string>, local: string, names: list<list<string>>, emails: list<string>, registrations: list<string>}>|null */
    private ?array $index = null;

    /**
     * Cadastros que podem ser a mesma pessoa de um cadastro novo (nota ≥ "parecido"), do mais provável ao menos.
     *
     * @return Collection<int, UserMatch>
     */
    public function forIdentity(?string $name, ?string $email = null, ?string $registration = null, ?string $ignoreId = null, int $limit = 8): Collection
    {
        $query = $this->describe($name, $email, $registration);

        if ($query['tokens'] === [] && $query['email'] === '' && $query['registration'] === '') {
            return collect();
        }

        return collect($this->index())
            ->reject(fn (array $row) => $ignoreId !== null && $row['id'] === $ignoreId)
            ->map(fn (array $row) => $this->scoreIdentity($query, $row))
            ->filter(fn (?UserMatch $m) => $m && $m->score >= self::SIMILAR)
            ->sortByDesc(fn (UserMatch $m) => $m->score)
            ->take($limit)
            ->values();
    }

    /**
     * Busca livre da lista (nome, pedaço do nome, e-mail, matrícula ou id): ids do mais relevante ao menos.
     *
     * @return array<string, UserMatch> id => resultado, já ordenado
     */
    public function search(string $term, int $limit = 500): array
    {
        $term = trim($term);

        if ($term === '') {
            return [];
        }

        $plain = PersonName::normalize($term);
        $query = $this->describe(
            str_contains($term, '@') ? null : $term,
            str_contains($term, '@') ? $term : null,
            preg_match('/\d/', $term) ? $term : null,
        );

        return collect($this->index())
            ->map(fn (array $row) => $this->scoreSearch($term, $plain, $query, $row))
            ->filter(fn (?UserMatch $m) => $m && $m->score >= self::WEAK)
            ->sortByDesc(fn (UserMatch $m) => $m->score)
            ->take($limit)
            ->keyBy(fn (UserMatch $m) => $m->userId)
            ->all();
    }

    /**
     * Separa o que o usuário logado pode ver (empresas visíveis do perfil contrato) do que fica fora do alcance dele.
     *
     * @param  Collection<int, UserMatch>  $matches
     * @return array{0: Collection<int, UserMatch>, 1: Collection<int, UserMatch>} [visíveis, fora do alcance]
     */
    public function partitionFor(?User $actor, Collection $matches): array
    {
        if (!UserListQuery::isScoped($actor)) {
            return [$matches, collect()];
        }

        $visible = collect(SicodeRules::visibleCompanyIdsFor($actor))->map(fn ($id) => (string) $id)->all();
        $index   = $this->index();

        return $matches->partition(fn (UserMatch $m) => in_array((string) ($index[$m->userId]['company_id'] ?? ''), $visible, true))
            ->map(fn ($c) => $c->values())
            ->all();
    }

    // ---- pontuação --------------------------------------------------------------------------------------------------

    /** @return array{tokens: list<string>, email: string, local: string, registration: string} */
    private function describe(?string $name, ?string $email, ?string $registration): array
    {
        return [
            'tokens'       => PersonName::tokens($name),
            'email'        => mb_strtolower(trim((string) $email)),
            'local'        => PersonName::emailLocal($email),
            'registration' => PersonName::registration($registration),
        ];
    }

    private function scoreIdentity(array $q, array $row): ?UserMatch
    {
        $signals = [];

        if ($q['registration'] !== '' && strlen($q['registration']) >= 3) {
            if ($q['registration'] === $row['registration']) {
                $signals[] = [100, 'Mesma matrícula'];
            } elseif (in_array($q['registration'], $row['registrations'], true)) {
                $signals[] = [95, 'Já teve esta matrícula'];
            }
        }

        if ($q['email'] !== '') {
            if ($q['email'] === $row['email']) {
                $signals[] = [100, 'Mesmo e-mail'];
            } elseif (in_array($q['email'], $row['emails'], true)) {
                $signals[] = [95, 'Já usou este e-mail'];
            } elseif (strlen($q['local']) >= 4 && $q['local'] === $row['local']) {
                $signals[] = [65, 'Mesmo início de e-mail (antes do @), em outro domínio'];
            }
        }

        if ($q['tokens'] !== []) {
            $best = null;

            foreach ($row['names'] as $i => $tokens) {
                $signal = $this->nameSignal($q['tokens'], $tokens, $i > 0);

                if ($signal && (!$best || $signal[0] > $best[0])) {
                    $best = $signal;
                }
            }

            if ($best) {
                $signals[] = $best;
            }

            if ($this->emailLooksLikeName($row['local'], $q['tokens'])) {
                $signals[] = [40, 'O e-mail dele lembra o nome digitado'];
            }
        }

        if ($q['local'] !== '' && $this->emailLooksLikeName($q['local'], $row['tokens'])) {
            $signals[] = [40, 'O e-mail digitado lembra o nome dele'];
        }

        return $this->combine($row['id'], $signals);
    }

    private function scoreSearch(string $raw, string $plain, array $q, array $row): ?UserMatch
    {
        $signals = [];
        $lower   = mb_strtolower($raw);

        if ($row['id'] === $lower || ($lower !== '' && strlen($lower) >= 6 && str_starts_with($row['id'], $lower))) {
            $signals[] = [100, 'ID'];
        }

        if ($q['registration'] !== '' && $row['registration'] !== '' && str_contains($row['registration'], $q['registration'])) {
            $signals[] = [$row['registration'] === $q['registration'] ? 100 : 70, 'Matrícula'];
        }

        if (strlen($lower) >= 3 && str_contains($row['email'], $lower)) {
            $signals[] = [$row['email'] === $lower ? 100 : 70, 'E-mail'];
        } elseif (strlen($lower) >= 3 && collect($row['emails'])->contains(fn ($e) => str_contains($e, $lower))) {
            $signals[] = [65, 'E-mail antigo'];
        }

        if ($plain !== '' && str_contains(PersonName::normalize($row['name']), $plain)) {
            $signals[] = [80, 'Nome'];
        }

        if ($q['tokens'] !== []) {
            foreach ($row['names'] as $i => $tokens) {
                if ($signal = $this->nameSignal($q['tokens'], $tokens, $i > 0, true)) {
                    $signals[] = $signal;
                }
            }
        }

        return $this->combine($row['id'], $signals);
    }

    /**
     * Compara dois nomes já em pedaços. Em busca (`$loose`), um pedaço só já conta (achar "rabelo" em "Antônio Rabelo").
     *
     * @return array{0: int, 1: string}|null
     */
    private function nameSignal(array $a, array $b, bool $fromHistory, bool $loose = false): ?array
    {
        if ($a === [] || $b === []) {
            return null;
        }

        $suffix = $fromHistory ? ' (nome antigo)' : '';

        // Busca de um pedaço só: igual, parecido ou começo de um pedaço do nome.
        if (count($a) === 1) {
            if (!$loose) {
                return null;
            }

            $q    = $a[0];
            $best = max(array_map(fn ($t) => PersonName::tokenSimilarity($q, $t), $b));

            if ($best >= 0.8) {
                return [$best === 1.0 ? 60 : 45, 'Nome parecido' . $suffix];
            }

            if (strlen($q) >= 3 && collect($b)->contains(fn ($t) => str_starts_with($t, $q))) {
                return [40, 'Começo do nome' . $suffix];
            }

            return null;
        }

        [$short, $long] = count($a) <= count($b) ? [$a, $b] : [$b, $a];

        $first   = PersonName::tokenSimilarity($a[0], $b[0]);
        $last    = PersonName::tokenSimilarity(end($a), end($b));
        $matched = 0;
        $exact   = true;

        foreach ($short as $token) {
            $sim = max(array_map(fn ($t) => PersonName::tokenSimilarity($token, $t), $long));

            if ($sim >= 0.8) {
                $matched++;
                $exact = $exact && $sim === 1.0;
            } elseif ($sim >= 0.5) {
                $matched += 0.5; // inicial abreviada ("M." para Marcos)
            }
        }

        $spelling = $exact ? '' : ' (grafia parecida)';

        if ($first >= 0.8 && $last >= 0.8) {
            if ($a === $b) {
                return [95, 'Mesmo nome completo' . $suffix];
            }

            if ($matched >= count($short)) {
                return [count($short) === count($long) ? 90 : 85, ($exact && count($short) === count($long) ? 'Mesmo nome completo' : 'Mesmo nome e sobrenome') . $spelling . $suffix];
            }

            return [75, 'Mesmo primeiro nome e último sobrenome' . $spelling . $suffix];
        }

        if ($first >= 0.8 && $matched >= 2) {
            return [60, 'Mesmo primeiro nome e outro sobrenome em comum' . $suffix];
        }

        if ($matched >= 2 && count($short) >= 2) {
            return [50, 'Sobrenomes em comum' . $suffix];
        }

        if ($loose && $first >= 0.8) {
            return [35, 'Mesmo primeiro nome' . $suffix];
        }

        return null;
    }

    /** "arabelo", "antonio.rabelo", "rabeloa", "antoniomarcosrabelo" lembram "Antônio Marcos Rabelo". */
    private function emailLooksLikeName(string $local, array $tokens): bool
    {
        if (strlen($local) < 4 || count($tokens) < 2) {
            return false;
        }

        $local = preg_replace('/\d+$/', '', $local) ?? $local;
        $first = $tokens[0];
        $last  = end($tokens);

        if (strlen($last) < 3) {
            return false;
        }

        $forms = [
            $first . $last,
            $last . $first,
            $first[0] . $last,
            $last . $first[0],
            implode('', $tokens),
        ];

        foreach ($tokens as $middle) {
            if (strlen($middle) >= 3 && $middle !== $first) {
                $forms[] = $first . $middle;
                $forms[] = $first[0] . $middle;
            }
        }

        if (in_array($local, $forms, true)) {
            return true;
        }

        return strlen($first) >= 3 && str_contains($local, $first) && str_contains($local, $last);
    }

    /** @param list<array{0: int, 1: string}> $signals */
    private function combine(string $id, array $signals): ?UserMatch
    {
        if ($signals === []) {
            return null;
        }

        usort($signals, fn ($x, $y) => $y[0] <=> $x[0]);

        $score   = $signals[0][0];
        $reasons = [];

        foreach ($signals as $i => [$value, $reason]) {
            if (in_array($reason, $reasons, true)) {
                continue;
            }

            if ($i > 0 && $value >= 40) {
                $score += 10;
            }

            $reasons[] = $reason;
        }

        return new UserMatch($id, min(100, $score), $reasons);
    }

    // ---- índice -----------------------------------------------------------------------------------------------------

    /** Todos os usuários (removidos incluídos) já normalizados, com o histórico de identidade de cada um. */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $history = UserIdentityHistory::available()
            ? UserIdentityHistory::query()->whereIn('field', ['email', 'registration', 'name'])->get(['user_id', 'field', 'old_value'])->groupBy('user_id')
            : collect();

        $this->index = [];

        User::withTrashed()
            ->select(['id', 'name', 'email', 'Registration', 'company_id'])
            ->orderBy('id')
            ->chunk(1000, function ($users) use ($history) {
                foreach ($users as $user) {
                    $past = $history->get($user->id, collect());

                    $tokens = PersonName::tokens($user->name);
                    $names  = [$tokens];

                    foreach ($past->where('field', 'name') as $old) {
                        $names[] = PersonName::tokens($old->old_value);
                    }

                    $this->index[(string) $user->id] = [
                        'id'            => (string) $user->id,
                        'name'          => (string) $user->name,
                        'email'         => mb_strtolower(trim((string) $user->email)),
                        'registration'  => PersonName::registration($user->Registration),
                        'company_id'    => $user->company_id ? (string) $user->company_id : null,
                        'tokens'        => $tokens,
                        'local'         => PersonName::emailLocal($user->email),
                        'names'         => array_values(array_filter($names)),
                        'emails'        => $past->where('field', 'email')->map(fn ($h) => mb_strtolower(trim((string) $h->old_value)))->values()->all(),
                        'registrations' => $past->where('field', 'registration')->map(fn ($h) => PersonName::registration($h->old_value))->filter()->values()->all(),
                    ];
                }
            });

        return $this->index;
    }
}
