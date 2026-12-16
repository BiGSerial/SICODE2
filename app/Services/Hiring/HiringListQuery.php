<?php

namespace App\Services\Hiring;

use App\Models\{City, ExternalOrganRelease, Note};
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Builder;

/**
 * Consulta única da "Lista de Contratação" (`construction.main`, `Construction\Hiring\Main`): tela, Excel e conferência das
 * ações leem daqui, para nunca divergirem. Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md.
 *
 * Regras de entrada (as mesmas da tela antiga, `getListsProperty()`):
 *  - OV (`type_note = 2`) com `nstats` 46–51 e rubrica diferente de "Incoporação"; Nota (`type_note = 1`) com `centerjob`
 *    VIAB% ou vazio;
 *  - última viabilidade não contratada (`LastViability`) e sem retorno interno (RI) em espera aberto;
 *  - ao menos uma ordem aberta (fora de ENTE/ENCE) com a operação 0010 aberta (ABER%);
 *  - OV em 47–50 sem liberação de órgão externo pendente;
 *  - com a Validação de Projetos ligada na região (`SicodeRules::projectValidationEnabled()`): projeto aprovado, prioridade
 *    "Emergente", viabilidade ou RI já existente, ou nota expressa (pze 25).
 * `allCenters` ("Exibir em todos os centros", só com busca em massa) tira as regras de centro/status, de viabilidade/RI, da
 * operação 0010 e da aprovação: sobra a ordem aberta e a liberação de órgão externo.
 *
 * Critérios: `search` (parte da nota, da ordem, do município ou da rubrica), `multi` (nota ou ordem exatas), `allCenters`,
 * `typeNote` ('1' Nota, '2' OV), `filters` (`company` = centro de trabalho da op. 0010 aberta, `rubrica`, `region`,
 * `regional`, `city`).
 */
class HiringListQuery
{
    /** Status da OV que entram na lista. */
    public const OV_STATUSES = [46, 47, 48, 49, 50, 51];

    /** Lista ordenada (tela). */
    public function query(array $criteria = []): Builder
    {
        return $this->base($criteria)
            ->orderBy('notes.mesalization')
            ->orderByDesc('notes.is45')
            ->orderBy('notes.type_note')
            ->orderBy('notes.days_left')
            ->orderBy('notes.note')
            ->orderBy('notes.id');
    }

    /** Mesmo recorte, sem ordenação (contagem, subconsulta do Excel e conferência das ações). */
    public function base(array $criteria = []): Builder
    {
        $all   = !empty($criteria['allCenters']);
        $query = Note::query()->select('notes.*')
            ->withoutPendingExternalOrganReleaseInStatuses(ExternalOrganRelease::HIRING_BLOCK_STATUSES);

        if (!$all) {
            $query->where(function (Builder $q) {
                $q->where(function (Builder $ov) {
                    $ov->whereIn('notes.nstats', self::OV_STATUSES)
                        ->whereNotIn('notes.rubrica', ['Incoporação'])
                        ->where('notes.type_note', 2);
                })
                    ->orWhere(function (Builder $note) {
                        $note->where('notes.type_note', 1)->where('notes.centerjob', 'like', 'VIAB%');
                    })
                    ->orWhere(function (Builder $note) {
                        $note->where('notes.centerjob', '')->where('notes.type_note', 1);
                    });
            });

            // Só a última viabilidade vale: recontratada e com nova viabilidade não contratada volta a aparecer.
            $query->whereNotIn('notes.id', LastViability::hiredNoteIds());
            $query->whereDoesntHave('Waitings', fn (Builder $w) => $w->where('complete', false));
        }

        $query->whereHas('Orders', function (Builder $order) use ($all) {
            $order->where('statusSist', 'not like', 'ENTE%')
                ->where('statusSist', 'not like', 'ENCE%');

            if (!$all) {
                $order->whereHas('Operations', fn (Builder $op) => $op->where('operacao', '0010')->where('status', 'like', 'ABER%'));
            }
        });

        // Sem a etapa de Validação de Projetos na região (SP), a obra não depende da aprovação para entrar na Contratação.
        if (!$all && SicodeRules::projectValidationEnabled()) {
            $query->where(function (Builder $q) {
                $q->whereHas('Approval', fn (Builder $a) => $a->where('approved', true))
                    ->orWhereIn('notes.txpriority', ['Emergente'])
                    ->orWhereHas('Viabilities')
                    ->orWhereHas('Waitings')
                    ->orWhere('notes.pze', 25);
            });
        }

        $this->applySearch($query, $criteria);
        $this->applyFilters($query, (array) ($criteria['filters'] ?? []));

        $type = (string) ($criteria['typeNote'] ?? '');

        if (in_array($type, ['1', '2'], true)) {
            $query->where('notes.type_note', (int) $type);
        }

        return $query;
    }

    /**
     * Linhas em que se pode agir (enviar à viabilidade, retorno interno): sem viabilidade nenhuma e sem RI em espera aberto
     * (as demais aparecem na lista, mas bloqueadas, como na tela antiga).
     */
    public function selectable(Builder $query): Builder
    {
        return $query->whereDoesntHave('Viabilities')
            ->whereDoesntHave('Waitings', fn (Builder $w) => $w->where('complete', false));
    }

    /**
     * Dos ids vindos do navegador, os que a tela realmente oferece para ação (recorte da tela sem busca nem filtros, para a
     * seleção feita antes de mudar a busca continuar valendo, e só as linhas selecionáveis).
     *
     * @param  array<int, mixed>  $ids
     * @return array<int, int>
     */
    public function actionableIds(array $ids, bool $allCenters = false): array
    {
        $ids = self::cleanIds($ids);

        if ($ids === []) {
            return [];
        }

        return $this->selectable($this->base(['allCenters' => $allCenters]))
            ->whereIn('notes.id', $ids)
            ->pluck('notes.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** @return array<int, int> */
    public static function cleanIds(array $ids): array
    {
        return array_values(array_unique(array_map('intval', array_filter($ids, fn ($id) => is_scalar($id) && ctype_digit((string) $id) && (int) $id > 0))));
    }

    private function applySearch(Builder $query, array $criteria): void
    {
        $term = trim((string) ($criteria['search'] ?? ''));

        if ($term !== '') {
            $like = '%' . addcslashes($term, '%_\\') . '%';

            // Tudo dentro de um grupo: o OR nunca escapa das regras da lista.
            $query->where(function (Builder $q) use ($like) {
                $q->where('notes.note', 'like', $like)
                    ->orWhere('notes.lexp', 'like', $like)
                    ->orWhere('notes.rubrica', 'like', $like)
                    ->orWhereHas('Orders', fn (Builder $o) => $o->where('ordem', 'like', $like));
            });
        }

        $multi = array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) ($criteria['multi'] ?? [])), fn ($v) => $v !== ''));

        if ($multi) {
            $query->where(function (Builder $q) use ($multi) {
                $q->whereIn('notes.note', $multi)
                    ->orWhereHas('Orders', fn (Builder $o) => $o->whereIn('ordem', $multi));
            });
        }
    }

    /** @param array<string, array<int, string>> $filters */
    private function applyFilters(Builder $query, array $filters): void
    {
        $clean = [];

        foreach (['company', 'rubrica', 'region', 'regional', 'city'] as $key) {
            $values = array_values(array_filter(array_map('strval', array_filter((array) ($filters[$key] ?? []), 'is_scalar')), fn ($v) => $v !== ''));

            if ($values) {
                $clean[$key] = $values;
            }
        }

        if ($centers = $clean['company'] ?? []) {
            // Empreiteira = centro de trabalho da operação 0010 aberta (mesma regra do filtro antigo).
            $query->whereHas('Orders.Operations', fn (Builder $op) => $op->where('operacao', '0010')
                ->where('status', 'like', 'ABER%')
                ->whereIn('cenTrab', $centers));
        }

        if ($rubrica = $clean['rubrica'] ?? []) {
            $query->whereIn('notes.rubrica', $rubrica);
        }

        $codes = $this->locationCodes($clean);

        if ($codes !== null) {
            $query->whereIn('notes.nexp', $codes ?: ['__nenhum__']);
        }
    }

    /** Códigos de município (`notes.nexp`) de Região / Regional / Município; null sem filtro de localidade. */
    private function locationCodes(array $filters): ?array
    {
        $region   = $filters['region'] ?? [];
        $regional = $filters['regional'] ?? [];
        $city     = $filters['city'] ?? [];

        if (!$region && !$regional && !$city) {
            return null;
        }

        return City::query()
            ->when($region, fn ($q) => $q->whereIn('regiao', $region))
            ->when($regional, fn ($q) => $q->whereIn('baseConstrucao', $regional))
            ->when($city, fn ($q) => $q->whereIn('rdMunicipio', $city))
            ->pluck('rdMunicipio')->filter()->unique()->values()->all();
    }
}
