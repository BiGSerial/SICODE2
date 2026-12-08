<?php

namespace App\Support\Ops;

use App\Models\{Production, Service, WorkReportFlowProduction};
use Illuminate\Database\Eloquent\Builder;

/**
 * Controles do Despacho (Stack): além das atividades abertas, ficam as FINALIZADAS que ainda aguardam o SAP, pela MESMA regra da pilha
 * do usuário (`WithSapWaitingToggle`), e a linha fica verde até 24 h e vermelha depois (`ops-row-done` / `ops-row-late`). O que o controle
 * já mostrava (ex.: concluída não confirmada) continua; só ganha cor quem de fato aguarda o SAP.
 *
 *  - Medição, Fiscalização e Publicação: a operação da atividade (0050, 0030, 0020) ainda não confirmada em todas as ordens do informe
 *    (`ReportSapPending`).
 *  - Atividades por nota (Desenho, Análises, Pré-análise, Reverso, Levantamento, Cadastro…): o SAP igual ao da atribuição e a nota ainda
 *    na condição da pilha da atividade (`SapUnchanged`); no Desenho, a finalizada em Análise de Projeto (30, 31, 32) também fica.
 *  - RI, D5, Parcial e status SAP 98/99 (e, por ora, 29) não esperam o SAP (`SapUnchanged::exemptSql()`).
 *
 * Não precisa de `notes` ligada à consulta (a comparação com a nota é por subconsulta).
 */
final class ControlSapWaiting
{
    /** Atividades cuja finalizada espera a operação confirmada nas ordens do informe. */
    public const REPORT_STAGES = [
        'pagamento'    => WorkReportFlowProduction::STAGE_PAYMENT,
        'fiscalizacao' => WorkReportFlowProduction::STAGE_FISCALIZATION,
        'publicacao'   => WorkReportFlowProduction::STAGE_PUBLICATION,
    ];

    /** @var array<string, Service> */
    private static array $services = [];

    /** Aceita o model ou o uuid (alguns controles guardam só o uuid). */
    public static function service(Service|string $service): Service
    {
        return $service instanceof Service ? $service : (self::$services[$service] ??= Service::query()->where('uuid', $service)->with('Status')->firstOrFail());
    }

    public static function stage(Service $service): ?string
    {
        return self::REPORT_STAGES[(string) $service->folder] ?? null;
    }

    /**
     * Linhas do controle: o que o controle já mostrava (`$current`, ex.: não confirmadas) MAIS as finalizadas que aguardam o SAP.
     *
     * @param \Closure(Builder): Builder|null $current padrão: abertas (`productions.completed = false`)
     */
    public static function scope(Builder $query, Service|string $service, ?\Closure $current = null): Builder
    {
        $service = self::service($service);
        $current ??= fn (Builder $q) => $q->where('productions.completed', false);
        $held = self::heldProductionIds($service);

        return $query->where(fn ($w) => $w->where(fn ($q) => $current($q))
            ->when($held !== [], fn ($q) => $q->orWhereIn('productions.id', $held)));
    }

    /**
     * Quais destas produções são finalizadas que aguardam o SAP (as que ganham cor). Uma consulta por página.
     *
     * @param array<int, int|string> $productionIds
     * @return array<string, true> id => true
     */
    public static function heldIds(Service|string $service, array $productionIds): array
    {
        $held = array_fill_keys(array_map('strval', self::heldProductionIds(self::service($service))), true);

        return array_intersect_key($held, array_fill_keys(array_map('strval', $productionIds), true));
    }

    /**
     * Ids de TODAS as produções da atividade que estão finalizadas aguardando o SAP (a mesma regra de `hold()`), calculados por consultas
     * dirigidas e em cache de 60 s: Medição/Fiscalização/Publicação partem das ordens do informe com a operação pendente; as atividades
     * por nota partem das notas na condição da pilha da atividade. Assim o controle não varre todas as produções concluídas
     * (a forma correlacionada levava de 26 s a 65 s por controle no banco de dev).
     *
     * @return array<int, int>
     */
    public static function heldProductionIds(Service|string $service): array
    {
        $service = self::service($service);

        return \Illuminate\Support\Facades\Cache::remember('control-sap-held:v1:' . $service->uuid, 60, function () use ($service) {
            $stage = self::stage($service);
            $ids   = $stage ? self::reportCandidates($service, $stage) : self::noteCandidates($service);

            return self::inPile($ids, $service);
        });
    }

    /** Medição/Fiscalização/Publicação: produções concluídas vinculadas a informe (não cancelado) com ordem sem a operação confirmada. */
    private static function reportCandidates(Service $service, string $stage): array
    {
        $operation = ReportSapPending::OPERATIONS[$stage];

        return \Illuminate\Support\Facades\DB::table('work_report_flow_productions as f')
            ->join('productions', 'productions.id', '=', 'f.production_id')
            ->join('work_reports as wr', fn ($j) => $j->on('wr.id', '=', 'f.work_report_id')->where('wr.canceled', 0))
            ->join('order_work_report as ow', 'ow.work_report_id', '=', 'f.work_report_id')
            ->join('orders as o', 'o.id', '=', 'ow.order_id')
            ->where('f.stage', $stage)
            ->where('productions.service_id', $service->uuid)
            ->where('productions.completed', 1)
            ->whereRaw("COALESCE(o.statusSist, '') NOT REGEXP '(^| )(ENCE|ENTE)( |\$)'")
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('operations as x')->whereColumn('x.order_id', 'o.id')
                ->where('x.operacao', $operation)->where('x.status', 'like', 'CONF%'))
            ->whereRaw('NOT ' . SapUnchanged::exemptSql('productions'))
            ->distinct()
            ->pluck('productions.id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Atividades por nota: produções concluídas com o SAP igual ao da atribuição. Primeiro as notas da pilha da atividade (regras do
     * serviço, pelo índice de notas), depois as produções delas (pelo índice de `note_id`); sem regra, todas as concluídas da atividade.
     */
    private static function noteCandidates(Service $service): array
    {
        $rules = $service->relationLoaded('Status') ? $service->Status : $service->Status()->get();
        $base  = function () use ($service) {
            $query = \Illuminate\Support\Facades\DB::table('productions')
                ->join('notes as sap_note', 'sap_note.id', '=', 'productions.note_id')
                ->where('productions.service_id', $service->uuid)
                ->where('productions.completed', 1)
                ->whereNotNull('productions.dt_note')
                ->whereRaw(SapUnchanged::sql('productions', 'sap_note'));

            if ((string) $service->folder === 'desenho') {
                $query->where(fn ($q) => $q->whereIn('productions.status', [Production::STATUS_IN_PROJECT_REVIEW, Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH])
                    ->orWhereRaw('NOT ' . SapUnchanged::exemptSql('productions')));
            } else {
                $query->whereRaw('NOT ' . SapUnchanged::exemptSql('productions'));
            }

            return $query;
        };

        if ($rules->isEmpty()) {
            return $base()->distinct()->pluck('productions.id')->map(fn ($id) => (int) $id)->all();
        }

        $pile = \App\Models\Note::query()->select('notes.id');
        \App\Custom\RuleBuilder::applyRules($pile, $rules);

        return $pile->toBase()->pluck('notes.id')
            ->chunk(2000)
            ->flatMap(fn ($notes) => $base()->whereIn('productions.note_id', $notes->values()->all())->distinct()->pluck('productions.id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /** A nota ainda na condição da pilha da atividade (`SapUnchanged::inServicePile`), sobre os candidatos. */
    private static function inPile(array $ids, Service $service): array
    {
        if ($ids === []) {
            return [];
        }

        $rules = $service->relationLoaded('Status') ? $service->Status : $service->Status()->get();

        if ($rules->isEmpty()) {
            return array_values(array_unique($ids));
        }

        return collect(array_chunk(array_values(array_unique($ids)), 2000))
            ->flatMap(fn ($chunk) => SapUnchanged::inServicePile(Production::query()->whereIn('productions.id', $chunk), $service)->pluck('productions.id'))
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    /** Condição da finalizada que ainda aguarda o SAP (consulta de `productions`). Definição de referência; o controle usa `heldProductionIds()`. */
    public static function hold(Builder $done, Service|string $service): Builder
    {
        $service = self::service($service);
        $stage   = self::stage($service);

        if ($stage) {
            return SapUnchanged::inServicePile($done->whereRaw(ReportSapPending::sql($stage)), $service);
        }

        $sapUnchanged = fn ($q) => $q->selectRaw('1')->from('notes as sap_note')
            ->whereColumn('sap_note.id', 'productions.note_id')
            ->whereRaw(SapUnchanged::sql('productions', 'sap_note'));

        $done->where('productions.completed', true)
            ->whereNotNull('productions.dt_note')
            ->whereExists($sapUnchanged);

        // Desenho: a finalizada em Análise de Projeto segue a regra dela (não é dispensada pelas exceções), como na pilha do usuário.
        if ((string) $service->folder === 'desenho') {
            $done->where(fn ($q) => $q->whereIn('productions.status', [Production::STATUS_IN_PROJECT_REVIEW, Production::STATUS_REJECTED_PROJECT_REVIEW, Production::STATUS_RELEASED_TO_FINISH])
                ->orWhereRaw('NOT ' . SapUnchanged::exemptSql('productions')));
        } else {
            $done->whereRaw('NOT ' . SapUnchanged::exemptSql('productions'));
        }

        return SapUnchanged::inServicePile($done, $service);
    }

    /**
     * Selo e cor da linha finalizada que aguarda o SAP (`$held` vem de `heldIds()`): verde até 24 h, vermelho depois. Senão, null.
     *
     * @param array<string, true> $held
     * @return array{state: string, label: string, hint: string}|null
     */
    public static function badge(Production $production, Service|string $service, array $held): ?array
    {
        if (!$production->completed || !isset($held[(string) $production->id])) {
            return null;
        }

        $stage = self::stage(self::service($service));

        return $stage ? ReportSapPending::badge($production, $stage) : SapUnchanged::badge($production);
    }

    /**
     * Selo de cada produção da página que aguarda o SAP (uma consulta): id => {state, label, hint}. A view pinta a linha
     * (`ops-row-{state}`) e mostra `<x-ops.sap-control-badge>`.
     *
     * @param iterable<Production> $productions
     * @return array<string, array{state: string, label: string, hint: string}>
     */
    public static function badges(Service|string $service, iterable $productions): array
    {
        $service     = self::service($service);
        $productions = collect($productions);
        $held        = self::heldIds($service, $productions->where('completed', true)->pluck('id')->all());
        $badges      = [];

        foreach ($productions as $production) {
            if ($badge = self::badge($production, $service, $held)) {
                $badges[(string) $production->id] = $badge;
            }
        }

        return $badges;
    }
}
