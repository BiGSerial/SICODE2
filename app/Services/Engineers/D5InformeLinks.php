<?php

namespace App\Services\Engineers;

use App\Models\{FiveNote, WorkReport};
use App\Services\WorkReports\WorkReportFinalScopeResolver;
use Illuminate\Support\Collection;

/**
 * Informes de uma D5 (lista "Aguardando resolução" e o Excel dela): o informe gravado na própria D5, com os escopos escolhidos;
 * sem ele, os informes ligados às productions da D5 (vínculo atual). Cada item é um informe + escopo (Rede, Ligação ou Geral), e as
 * ordens de cada item são só as do escopo, como o informe as divide. Usa as relações já carregadas (WorkReport.Orders,
 * productions.WorkReportFlowProductions.WorkReport.Orders) quando existem.
 */
class D5InformeLinks
{
    public const SCOPE_LABELS = ['network' => 'Rede', 'connection' => 'Ligação', 'general' => 'Geral'];

    /** @return Collection<int, array{report: int, scope: string}> */
    public function associations(FiveNote $five): Collection
    {
        $items = collect();

        if ($five->work_report_id) {
            foreach (collect($five->WorkReport?->selected_final_scopes ?? ['general'])->filter() as $scope) {
                $items->push(['report' => (int) $five->work_report_id, 'scope' => (string) $scope]);
            }
        } else {
            foreach (($five->productions ?? collect()) as $production) {
                foreach (($production->WorkReportFlowProductions ?? collect())->where('is_current', true)->whereNotNull('work_report_id') as $link) {
                    $items->push(['report' => (int) $link->work_report_id, 'scope' => (string) ($link->final_scope ?: 'general')]);
                }
            }
        }

        return $items->unique(fn (array $item) => $item['report'] . '|' . $item['scope'])->values();
    }

    /** O informe (model) de cada número citado pela D5, a partir das relações carregadas. @return Collection<int, WorkReport> */
    public function reports(FiveNote $five): Collection
    {
        return collect([$five->WorkReport])
            ->merge(($five->productions ?? collect())->flatMap(fn ($production) => ($production->WorkReportFlowProductions ?? collect())->pluck('WorkReport')))
            ->filter()
            ->keyBy('id');
    }

    /**
     * Ordens do informe no escopo pedido (todas, se o informe não divide por escopo ou o escopo não existe nele).
     *
     * @param Collection<int, object> $orders ordens do informe (com `ordem`)
     *
     * @return array<int, string>
     */
    public function scopeOrders(Collection $orders, ?int $noteType, string $scope): array
    {
        $all = $orders->pluck('ordem')->filter()->unique()->sort()->values();

        $payload = collect(app(WorkReportFinalScopeResolver::class)->resolve($noteType, $orders->map(fn ($o) => (object) ['order_id' => $o->id ?? null, 'order_number' => $o->ordem])))
            ->firstWhere('scope', $scope);

        return $payload ? collect($payload['orders'])->pluck('number')->filter()->sort()->values()->all() : $all->all();
    }
}
