<?php

namespace App\Services\Reports;

use App\Models\{City, Note, WorkReport};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única do relatório "Obras informadas" (Consultas → Informes, `Reports\Workreports`): a tela e o Excel
 * (`ExportWorkreportsJob`) leem daqui, então nunca divergem. Só informes ativos (não cancelados).
 *
 * Critérios (`$criteria`):
 *  - `dateBy`: `first_informed` (informado em, ou criação quando o informe não tem data) | `informed_at` | `created_at`;
 *  - `date_in` / `date_out`: `Y-m-d`, inclusivos;
 *  - `search`: termos (começo do número da nota/OV ou da ordem); `multi`: lista exata de notas/OVs/ordens da busca em massa;
 *  - `filters`: seleção do `WithListFilters` (company, status, rubrica, region, regional, city = códigos `rdMunicipio`).
 */
class WorkReportsReportQuery
{
    public const DATE_COLUMNS = [
        'first_informed' => 'Informado em (ou criação)',
        'informed_at'    => 'Informado em',
        'created_at'     => 'Enviado ao SICODE',
    ];

    public function build(array $criteria): Builder
    {
        $query   = WorkReport::query()->active();
        $filters = (array) ($criteria['filters'] ?? []);

        $this->applyDates($query, (string) ($criteria['dateBy'] ?? 'first_informed'), $criteria['date_in'] ?? null, $criteria['date_out'] ?? null);

        // Busca: começo do número da nota/OV ou da ordem (usa o índice; `%termo%` varria as ~700 mil notas). Os ids são resolvidos
        // antes, numa consulta por origem: `OR` entre subconsultas `IN` fazia o MariaDB avaliar a subconsulta por informe.
        if ($terms = self::searchableTerms((string) ($criteria['search'] ?? ''))) {
            $query->whereIn('work_reports.id', $this->reportIdsMatching($terms, false));
        }

        if ($multi = array_values(array_filter(array_map('trim', (array) ($criteria['multi'] ?? []))))) {
            $query->whereIn('work_reports.id', $this->reportIdsMatching($multi, true));
        }

        if ($companies = (array) ($filters['company'] ?? [])) {
            $query->whereIn('company_id', $companies);
        }

        if ($status = (array) ($filters['status'] ?? [])) {
            $query->whereIn('current_status_key', $status);
        }

        if ($rubricas = (array) ($filters['rubrica'] ?? [])) {
            $query->whereIn('note_id', Note::query()->select('id')->whereIn('rubrica', $rubricas));
        }

        $cityCodes = $this->cityCodes($filters);

        if ($cityCodes !== null) {
            // Localidade marcada sem município correspondente: nenhum informe (nunca "sem filtro").
            $cityCodes
                ? $query->whereIn('note_id', Note::query()->select('id')->whereIn('nexp', $cityCodes))
                : $query->whereRaw('1 = 0');
        }

        // Filtros da nota por `note_id IN (…)`: o `whereHas` correlacionado varria os informes (2 s por página no banco real).
        // Mais recentes primeiro; desempate pelo id para a ordem não mudar entre páginas.
        return $query->orderByRaw('COALESCE(informed_at, created_at) DESC')->orderByDesc('id');
    }

    /**
     * Ids dos informes cuja nota/OV ou alguma ordem é um dos termos (`$exact`) ou começa por um deles.
     *
     * @return array<int, int>
     */
    private function reportIdsMatching(array $terms, bool $exact): array
    {
        $match = function ($q, string $column) use ($terms, $exact) {
            if ($exact) {
                return $q->whereIn($column, $terms);
            }

            return $q->where(function ($w) use ($terms, $column) {
                foreach ($terms as $term) {
                    $w->orWhere($column, 'like', addcslashes($term, '%_\\') . '%');
                }
            });
        };

        $byNote = DB::table('work_reports')
            ->whereIn('note_id', $match(DB::table('notes')->select('id'), 'note'))
            ->pluck('id');

        $byOrder = $match(DB::table('order_work_report as ow')->join('orders as o', 'o.id', '=', 'ow.order_id'), 'o.ordem')
            ->pluck('ow.work_report_id');

        return $byNote->merge($byOrder)->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** Menor termo da busca simples: prefixo mais curto casa milhares de informes e custa segundos sem filtrar nada útil. */
    public const MIN_SEARCH_LENGTH = 5;

    /** Termos da busca simples com o tamanho mínimo (os curtos demais são ignorados; a tela avisa). */
    public static function searchableTerms(?string $value): array
    {
        return array_values(array_filter(self::terms($value), fn (string $t) => mb_strlen($t) >= self::MIN_SEARCH_LENGTH));
    }

    /** Termos da busca simples (separados por espaço, vírgula ou ponto e vírgula). */
    public static function terms(?string $value): array
    {
        if (!filled($value)) {
            return [];
        }

        return collect(preg_split('/[\s,;]+/', trim((string) $value)))->map(fn ($t) => trim($t))->filter()->unique()->values()->all();
    }

    private function applyDates(Builder $query, string $dateBy, ?string $from, ?string $to): void
    {
        if (!$from && !$to) {
            return;
        }

        $column = in_array($dateBy, ['informed_at', 'created_at'], true) ? $dateBy : DB::raw('COALESCE(informed_at, created_at)');

        if ($from) {
            $query->whereDate($column, '>=', $from);
        }

        if ($to) {
            $query->whereDate($column, '<=', $to);
        }
    }

    /** Códigos de município (`rdMunicipio`) da Região/Regional/Município marcados; null quando não há filtro de localidade. */
    private function cityCodes(array $filters): ?array
    {
        $cities    = (array) ($filters['city'] ?? []);
        $regions   = (array) ($filters['region'] ?? []);
        $regionals = (array) ($filters['regional'] ?? []);

        if (!$cities && !$regions && !$regionals) {
            return null;
        }

        return City::query()
            ->when($cities, fn ($q) => $q->whereIn('rdMunicipio', $cities))
            ->when($regions, fn ($q) => $q->whereIn('regiao', $regions))
            ->when($regionals, fn ($q) => $q->whereIn('baseConstrucao', $regionals))
            ->whereNotNull('rdMunicipio')
            ->distinct()
            ->pluck('rdMunicipio')
            ->map(fn ($c) => (string) $c)
            ->all();
    }
}
