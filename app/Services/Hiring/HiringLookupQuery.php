<?php

namespace App\Services\Hiring;

use App\Models\{City, Note};
use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Consulta única da "Consulta de notas/OV" da Contratação (tela e cartões de situação; também a de Consultas → Situação de
 * contratação, que monta a mesma tela sem atividade).
 *
 * Entram as obras em situação de contratação (regra herdada da tela antiga, sem mudança):
 *  - OV (`type_note` 2) com status 46 a 50 e rubrica diferente de "Incoporação" (rubrica vazia fica de fora, como antes); ou
 *    Nota (`type_note` 1) com centro de trabalho `VIAB%` ou sem centro de trabalho;
 *  - com alguma ordem não ENTE/ENCE cuja operação 0010 está aberta (`ABER%`);
 *  - prioridade diferente de "Emergente" (Emergente vai direto para a lista da Contratação).
 *
 * Situação na Contratação (uma só, na ordem): `hired` contratada (alguma viabilidade contratada) → `ri` em retorno interno
 * (aguardando retorno interno da Contratação ou RI da análise ainda aberto) → `viability` em viabilidade (viabilidade aberta,
 * ainda não contratada) → aguardando/em validação ou com a Contratação (ver `situationSql`). É uma expressão SQL só (`situationSql`): filtro, cartões e linha leem a mesma.
 * A tela lê o `index()` (ids + situação, uma consulta) e filtra a situação nele; `build()` aceita o filtro `situation` direto no SQL.
 *
 * Filtros (`$f`, todos opcionais): `search` (parte da nota ou da ordem), `mass` (notas ou ordens, código inteiro), `type`
 * ('1' Nota | '2' OV), `situation`, `contractors` (cenTrab da operação 0010), `rubricas`, `regions`, `regionals`, `cities`
 * (código do município, `notes.nexp`).
 */
final class HiringLookupQuery
{
    /**
     * Situações, na ordem do fluxo (cartões): a obra espera a Validação de Projetos, está nela, está em RI, está com a Contratação,
     * com a empreiteira (viabilidade) ou já contratada. Mesma leitura da posição do `HiringStatusBuilder` (log gerencial).
     */
    public const SITUATIONS = [
        'awaiting' => [
            'label' => 'Aguardando validação',
            'one'   => 'Aguardando validação',
            'tone'  => 'muted',
            'icon'  => 'ri-inbox-line',
            'hint'  => 'Na fila da Validação de Projetos: nenhum programador assumiu a obra',
        ],
        'validating' => [
            'label' => 'Em validação',
            'one'   => 'Em validação',
            'tone'  => 'secondary',
            'icon'  => 'ri-file-search-line',
            'hint'  => 'Um programador assumiu a obra na Validação de Projetos e ainda não aprovou',
        ],
        'ri' => [
            'label' => 'Em RI',
            'one'   => 'Em RI',
            'tone'  => 'amber',
            'icon'  => 'ri-arrow-go-back-line',
            'hint'  => 'Retorno interno aberto (pedido pela Validação de Projetos, pela Contratação ou pela viabilidade)',
        ],
        'hiring' => [
            'label' => 'Na Contratação',
            'one'   => 'Na Contratação',
            'tone'  => 'teal',
            'icon'  => 'ri-briefcase-4-line',
            'hint'  => 'Pronta para a Contratação: validada, RI da Contratação concluído ou região sem Validação de Projetos',
        ],
        'viability' => [
            'label' => 'Em viabilidade',
            'one'   => 'Em viabilidade',
            'tone'  => 'blue',
            'icon'  => 'ri-survey-line',
            'hint'  => 'Viabilidade aberta: com a empreiteira, ou devolvida por ela e aguardando o programador da Construção',
        ],
        'hired' => [
            'label' => 'Contratadas',
            'one'   => 'Contratada',
            'tone'  => 'green',
            'icon'  => 'ri-checkbox-circle-line',
            'hint'  => 'Já tem viabilidade contratada',
        ],
    ];

    /** Situação de uma linha (rótulo, tom, ícone e explicação); desconhecida vira "Na Contratação". */
    public static function situation(?string $key): array
    {
        $def = self::SITUATIONS[$key] ?? self::SITUATIONS['hiring'];

        return ['key' => isset(self::SITUATIONS[$key]) ? $key : 'hiring', 'label' => $def['one'], 'tone' => $def['tone'], 'icon' => $def['icon'], 'hint' => $def['hint']];
    }

    /**
     * Expressão SQL da situação da nota (`notes.id`), sempre pela última viabilidade (recontratação cria outra), na precedência do `HiringStatusBuilder`: contratada → RI aberto (da
     * Contratação — espera aberta com o RI ainda aberto; RI concluído com a espera aberta já é da contratante —, da Validação de Projetos ou da viabilidade) → viabilidade aberta → (com Validação de Projetos na região) sem
     * validação nem passagem pela Contratação = aguardando validação; validação assumida e não aprovada = em validação → o resto
     * está com a Contratação (validada, RI da Contratação concluído, viabilidade devolvida ou região sem a etapa).
     *
     * Viabilidade = aberta e ainda não aprovada pela empreiteira (com ela, ou devolvida e aguardando o programador); aprovada e não
     * contratada volta para a Contratação. RI aberto = ainda com o destino, pela subconsulta do módulo (`InternalReturnQuery::ids`): o
     * entregue já voltou para quem pediu.
     */
    public static function situationSql(): string
    {
        // `notes.id IN (subconsulta sem correlação)`: o MariaDB materializa cada conjunto uma vez (viabilities não tem índice em
        // note_id; o EXISTS correlacionado varria a tabela por linha).
        $validation = SicodeRules::projectValidationEnabled()
            ? "WHEN notes.id NOT IN (SELECT a1.note_id FROM viability_approvals a1)
                AND notes.id NOT IN (SELECT w1.note_id FROM hiring_waitings w1)
                AND notes.id NOT IN (SELECT v1.note_id FROM viabilities v1) THEN 'awaiting'
            WHEN notes.id IN (SELECT a2.note_id FROM viability_approvals a2 WHERE a2.approved = 0)
                AND notes.id NOT IN (SELECT w2.note_id FROM hiring_waitings w2)
                AND notes.id NOT IN (SELECT v2.note_id FROM viabilities v2) THEN 'validating'"
            : '';

        // RIs a resolver (fila ou executor), pelo módulo de RI: já sem parâmetros soltos, para compor a expressão.
        $open = app(InternalReturnQuery::class)->ids(withDestination: true)->toRawSql();

        // Sempre a ÚLTIMA viabilidade da nota (maior id): a obra pode ser recontratada (nova viabilidade) e o que vale é a situação atual.
        $last = LastViability::SQL;

        return "CASE
            WHEN notes.id IN (SELECT hv.note_id FROM {$last} hv WHERE hv.hired = 1) THEN 'hired'
            WHEN notes.id IN (SELECT hw.note_id FROM hiring_waitings hw
                    WHERE hw.complete = 0 AND (hw.reclaim_id IS NULL OR hw.reclaim_id IN ({$open})))
              OR notes.id IN (SELECT va.note_id FROM viability_approvals va
                    JOIN viability_approval_reclaim var ON var.viability_approval_id = va.id
                    WHERE var.reclaim_id IN ({$open}) AND va.approved = 0)
              OR notes.id IN (SELECT rv.note_id FROM {$last} rv
                    JOIN reclaim_viability rvr ON rvr.viability_id = rv.id
                    WHERE rvr.reclaim_id IN ({$open}) AND rv.hired = 0) THEN 'ri'
            WHEN notes.id IN (SELECT ov.note_id FROM {$last} ov WHERE ov.completed = 0 AND ov.hired = 0 AND (ov.approved = 0 OR ov.status = 1)) THEN 'viability'
            {$validation}
            ELSE 'hiring'
        END";
    }

    /** Recorte da tela (sem ordenação nem colunas extras). */
    public static function build(array $f): Builder
    {
        $query = Note::query()
            ->where(function (Builder $scope) {
                $scope->where(fn (Builder $ov) => $ov->whereIn('notes.nstats', [46, 47, 48, 49, 50])
                    ->whereNotIn('notes.rubrica', ['Incoporação'])
                    ->where('notes.type_note', 2))
                    ->orWhere(fn (Builder $note) => $note->where('notes.type_note', 1)
                        ->where(fn (Builder $center) => $center->where('notes.centerjob', 'like', 'VIAB%')->orWhereNull('notes.centerjob')));
            })
            ->whereHas('Orders', fn (Builder $order) => $order
                ->where('statusSist', 'not like', 'ENTE%')
                ->where('statusSist', 'not like', 'ENCE%')
                ->whereHas('Operations', fn (Builder $op) => $op->where('operacao', '0010')->where('status', 'like', 'ABER%')))
            ->where(fn (Builder $priority) => $priority->where('notes.txpriority', '!=', 'Emergente')->orWhereNull('notes.txpriority'));

        $type = (string) ($f['type'] ?? '');

        if (in_array($type, ['1', '2'], true)) {
            $query->where('notes.type_note', (int) $type);
        }

        $search = trim((string) ($f['search'] ?? ''));

        if ($search !== '') {
            $term = '%' . $search . '%';
            $query->where(fn (Builder $q) => $q->where('notes.note', 'like', $term)
                ->orWhereHas('Orders', fn (Builder $order) => $order->where('ordem', 'like', $term)));
        }

        $mass = self::tokens($f['mass'] ?? []);

        if ($mass) {
            $query->where(fn (Builder $q) => $q->whereIn('notes.note', $mass)
                ->orWhereHas('Orders', fn (Builder $order) => $order->whereIn('ordem', $mass)));
        }

        if (!empty($f['contractors'])) {
            $contractors = array_values((array) $f['contractors']);
            $query->whereHas('Orders.Operations', fn (Builder $op) => $op->where('operacao', '0010')->whereIn('cenTrab', $contractors));
        }

        if (!empty($f['rubricas'])) {
            $query->whereIn('notes.rubrica', array_values((array) $f['rubricas']));
        }

        $cities = self::cityCodes((array) ($f['regions'] ?? []), (array) ($f['regionals'] ?? []), (array) ($f['cities'] ?? []));

        if ($cities !== null) {
            $query->whereIn('notes.nexp', $cities ?: ['__nenhum__']);
        }

        $situation = (string) ($f['situation'] ?? '');

        if (isset(self::SITUATIONS[$situation])) {
            $query->whereRaw('(' . self::situationSql() . ') = ?', [$situation]);
        }

        return $query;
    }

    /**
     * Índice do recorte (sem o filtro de situação), na ordem da tela: status mais antigo primeiro, como antes. Cada item:
     * `['id' => int, 'situation' => string]`. Uma consulta só alimenta contagem, cartões e paginação (o recorte é pequeno:
     * algumas centenas de obras); a página carrega os models depois, só para os ids dela.
     *
     * @return Collection<int, array{id: int, situation: string}>
     */
    public static function index(array $f): Collection
    {
        unset($f['situation']);

        return self::build($f)->toBase()
            ->select('notes.id')
            ->selectRaw('(' . self::situationSql() . ') as hiring_situation')
            ->orderBy('notes.dt_status')
            ->orderBy('notes.id')
            ->get()
            ->map(fn ($row) => ['id' => (int) $row->id, 'situation' => (string) $row->hiring_situation]);
    }

    /** Contagem por situação de um índice (os cartões): `total` + uma chave por situação. */
    public static function counts(Collection $index): array
    {
        $by  = $index->countBy('situation');
        $out = ['total' => $index->count()];

        foreach (array_keys(self::SITUATIONS) as $key) {
            $out[$key] = (int) ($by[$key] ?? 0);
        }

        return $out;
    }

    /** Códigos de nota/ordem da busca em massa: aparados, sem vazios e sem repetição. */
    public static function tokens(array|string|null $values): array
    {
        return array_values(array_unique(array_filter(array_map(fn ($v) => trim((string) $v), (array) $values), fn ($v) => $v !== '')));
    }

    /** Municípios (`rdMunicipio` = `notes.nexp`) da Região / Regional / Município marcados, ou null sem filtro de localidade. */
    private static function cityCodes(array $regions, array $regionals, array $cities): ?array
    {
        if (!$regions && !$regionals && !$cities) {
            return null;
        }

        return City::query()
            ->when($regions, fn ($q) => $q->whereIn('regiao', $regions))
            ->when($regionals, fn ($q) => $q->whereIn('baseConstrucao', $regionals))
            ->when($cities, fn ($q) => $q->whereIn('rdMunicipio', $cities))
            ->pluck('rdMunicipio')->filter()->unique()->values()->all();
    }

    /** Empreiteiras (cenTrab da operação 0010) para o filtro. */
    public static function contractorOptions(): array
    {
        return DB::table('operations')
            ->where('operacao', '0010')
            ->whereNotNull('cenTrab')->where('cenTrab', '!=', '')
            ->distinct()->orderBy('cenTrab')
            ->pluck('cenTrab')
            ->map(fn ($c) => ['v' => (string) $c, 'l' => (string) $c])
            ->all();
    }
}
