<?php

namespace App\Services\Reports;

use App\Custom\Notestatus;
use App\Models\{Production, Service, SystemSetting};
use App\Services\ProjectReview\Governance\GovernanceAnalytics;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Excel do Dashboard de Governança da Análise de Projeto. O recorte e TODOS os números agregados vêm do `GovernanceAnalytics`
 * (o mesmo da tela), para tela e Excel nunca divergirem; aqui ficam só as abas de detalhe (por produção e por apontamento).
 */
class ProjectReviewGovernanceExportService
{
    public function __construct(private readonly GovernanceAnalytics $analytics)
    {
    }

    private function decisionPt(?string $decision): string
    {
        return match ((string) $decision) {
            'PENDING'               => 'Pendente',
            'APPROVED'              => 'Aprovado',
            'APPROVED_WITH_REMARKS' => 'Aprovado com ressalvas',
            'REJECTED'              => 'Reprovado',
            'FINALIZED'             => 'Finalizado',
            default                 => $decision ?: '—',
        };
    }

    /**
     * @param array<string,mixed> $filters filtros do `GovernanceAnalytics` (os mesmos da tela)
     * @return array<int, array{title:string, headings:array<int,string>, rows:array<int,array<int,mixed>>}>
     */
    public function buildSheets(array $filters): array
    {
        $snapshot      = $this->analytics->snapshot($filters, false);
        $productionIds = collect($this->analytics->productionIds($snapshot['filters']));

        return [
            $this->sheetSummary($snapshot),
            $this->sheetProductions($productionIds),
            $this->sheetRejectionsDetail($productionIds),
            $this->sheetFindingsOriginDetail($productionIds),
            $this->sheetUsers($snapshot),
            $this->sheetCompanies($snapshot),
            $this->ranking('Categorias', 'Categoria', $snapshot['categories'], 'Apontamentos'),
            $this->ranking('Subcategorias', 'Subcategoria', $snapshot['subcategories'], 'Apontamentos'),
            [
                'title'    => 'Itens',
                'headings' => ['Categoria', 'Subcategoria', 'Item', 'Apontamentos'],
                'rows'     => array_map(fn ($r) => [$r['category'], $r['subcategory'], $r['item'], $r['total']], $snapshot['items']),
            ],
            [
                'title'    => 'Origens',
                'headings' => ['Origem', 'Itens errados'],
                'rows'     => array_map(fn ($r) => [$r['name'], $r['total']], $snapshot['origins']),
            ],
            $this->ranking('Desenhistas (itens)', 'Desenhista', $snapshot['user_errors'], 'Itens errados'),
            $this->ranking('Obras com mais itens', 'Nota/OV', $snapshot['works'], 'Itens errados'),
            [
                'title'    => 'Histórico Temporal',
                'headings' => ['Dia', 'Enviadas', 'Reprovadas', 'Aprovadas com ressalvas', 'Aprovadas sem ressalvas'],
                'rows'     => array_map(fn ($r) => [\Carbon\Carbon::parse($r['day'])->format('d/m/Y'), $r['submitted'], $r['rejected'], $r['approved_with_remarks'], $r['approved_without_remarks']], $snapshot['timeline']),
            ],
        ];
    }

    /** Indicadores, tempos e custos: os mesmos números do painel executivo, de "Decisões e tempos" e de "Custo revisado". */
    private function sheetSummary(array $snapshot): array
    {
        $s = $snapshot['summary'];
        $c = $snapshot['costs'];
        $f = $snapshot['filters'];

        return [
            'title'    => 'Resumo',
            'headings' => ['Indicador', 'Valor'],
            'rows'     => [
                ['Período de envio', $f['from']->format('d/m/Y') . ' a ' . $f['to']->format('d/m/Y')],
                ['Produções analisadas', $s['total_productions']],
                ['Produções com reprovação', $s['with_rejection']],
                ['Produções sem reprovação', $s['without_rejection']],
                ['Aprovação de primeira (%)', $s['first_pass_pct']],
                ['Rodadas enviadas no período', $s['submitted']],
                ['Aguardando análise', $s['waiting']],
                ['Reprovadas', $s['rejected']],
                ['Aprovadas com ressalvas', $s['approved_with_remarks']],
                ['Aprovadas sem ressalvas', $s['approved_without_remarks']],
                ['Aprovadas (total)', $s['approved']],
                ['Tempo médio envio → decisão (h)', $s['avg_send_to_decision_hours']],
                ['Tempo médio reprovação → reenvio (h)', $s['avg_reject_to_resubmit_hours']],
                ['Tempo médio 1º envio → aprovação (h)', $s['avg_until_approval_hours']],
                ['Valor planejado total', $c['planned']],
                ['Valor revisado total', $c['revised']],
                ['Planejado empresa', $c['planned_company']],
                ['Planejado cliente', $c['planned_client']],
                ['Revisado empresa', $c['revised_company']],
                ['Revisado cliente', $c['revised_client']],
                ['Acréscimos', $c['increase']],
                ['Reduções', $c['economy']],
                ['Saldo (revisado − planejado)', $c['net']],
                ['Diferença empresa (revisado − planejado)', $c['net_company']],
                ['Diferença cliente (revisado − planejado)', $c['net_client']],
                ['Ordens sem alteração de valor', $c['maintained']],
            ],
        ];
    }

    private function sheetUsers(array $snapshot): array
    {
        return [
            'title'    => 'Desenhistas',
            'headings' => ['Desenhista', 'Enviadas', 'Analisadas', 'Reprovadas', 'Aprovadas', '% erro', 'Principal erro'],
            'rows'     => array_map(fn ($r) => [$r['user'], $r['submitted'], $r['analyzed'], $r['rejected'], $r['approved'], $r['error_pct'], $r['main_error'] ?? '—'], $snapshot['users']),
        ];
    }

    private function sheetCompanies(array $snapshot): array
    {
        return [
            'title'    => 'Empresas',
            'headings' => ['Empresa', 'Itens errados', 'Análises', 'Itens por análise', 'Principal erro'],
            'rows'     => array_map(fn ($r) => [$r['company'], $r['errors'], $r['analyses'], $r['errors_per_analysis'], $r['main_error'] ?? '—'], $snapshot['companies']),
        ];
    }

    /** @param array<int, array{label: string, total: int}> $rows */
    private function ranking(string $title, string $label, array $rows, string $value): array
    {
        return ['title' => $title, 'headings' => [$label, $value], 'rows' => array_map(fn ($r) => [$r['label'], $r['total']], $rows)];
    }

    private function findingsBase(Collection $productionIds)
    {
        return DB::table('project_review_findings as f')
            ->join('project_review_cycles as cy', 'cy.id', '=', 'f.cycle_id')
            ->join('productions as p', 'p.id', '=', 'cy.production_id')
            ->whereIn('p.id', $productionIds)
            ->where('f.is_conform', false);   // só pendências: item conferido como conforme não é erro do projeto
    }

    private function sheetProductions(Collection $productionIds): array
    {
        $headings = [
            'ID da produção', 'Nota', 'Desenhista', 'Empresa', 'Status final', 'Rodadas',
            'Qtd reprovações', 'Aprovado na 1ª rodada', 'Último envio', 'Última decisão', 'Principais motivos',
            'Analista (última decisão)', 'Laudo técnico (última decisão)',
            'Valor planejado', 'Valor revisado',
            'Planejado empresa', 'Planejado cliente', 'Revisado empresa', 'Revisado cliente',
            'Economia', 'Aumento', 'Saldo total', 'Ganho empresa', 'Ganho cliente',
        ];

        if ($productionIds->isEmpty()) {
            return ['title' => 'Produções', 'headings' => $headings, 'rows' => []];
        }

        $productions = DB::table('productions as p')
            ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('companies as co', 'co.id', '=', 'p.company_id')
            ->whereIn('p.id', $productionIds)
            ->selectRaw("
                p.id as production_id,
                COALESCE(n.note, '-') as note_number,
                COALESCE(u.name, '-') as user_name,
                COALESCE(co.name, '-') as company_name,
                p.status as final_status,
                (SELECT COUNT(*) FROM project_review_cycles c WHERE c.production_id = p.id) as total_rounds,
                (SELECT COUNT(*) FROM project_review_cycles c WHERE c.production_id = p.id AND c.decision = 'REJECTED') as rejected_rounds,
                (SELECT c.decision FROM project_review_cycles c WHERE c.production_id = p.id AND c.round_number = 1 LIMIT 1) as first_round_decision,
                (SELECT MAX(c.submitted_at) FROM project_review_cycles c WHERE c.production_id = p.id) as last_submitted_at,
                (SELECT c.decision FROM project_review_cycles c WHERE c.production_id = p.id ORDER BY c.round_number DESC LIMIT 1) as last_decision,
                (SELECT COALESCE(uu.name, '-') FROM project_review_cycles c LEFT JOIN users uu ON uu.id = c.decided_by WHERE c.production_id = p.id ORDER BY c.round_number DESC LIMIT 1) as last_analyst_name,
                (SELECT COALESCE(c.analyst_note, '') FROM project_review_cycles c WHERE c.production_id = p.id ORDER BY c.round_number DESC LIMIT 1) as last_analyst_note
            ")
            ->orderByDesc('p.id')
            ->get();

        $motives = $this->findingsBase($productionIds)
            ->leftJoin('project_review_items as i', 'i.id', '=', 'f.item_id')
            ->join('project_review_subcategories as s', 's.id', '=', 'f.subcategory_id')
            ->join('project_review_categories as c', 'c.id', '=', 's.category_id')
            ->where('cy.decision', 'REJECTED')
            ->selectRaw("
                p.id as production_id,
                CONCAT(COALESCE(f.action_type, 'FALTA'), ' ', COALESCE(i.name, s.name)) as reason,
                COUNT(*) as total
            ")
            ->groupBy('p.id', 'f.action_type', 'i.name', 's.name')
            ->orderBy('p.id')
            ->orderByDesc('total')
            ->get()
            ->groupBy('production_id')
            ->map(fn ($rows) => $rows->take(5)->map(fn ($r) => "{$r->reason} ({$r->total})")->implode(' | '));

        $costByProduction = collect($this->analytics->costByProduction($productionIds));

        $rows = $productions->map(function ($row) use ($motives, $costByProduction) {
            $cost = $costByProduction->get((int) $row->production_id, [
                'planned'        => 0, 'revised' => 0, 'planned_company' => 0, 'planned_client' => 0, 'revised_company' => 0,
                'revised_client' => 0, 'economy' => 0, 'increase' => 0,
            ]);

            return [
                $row->production_id,
                $row->note_number,
                $row->user_name,
                $row->company_name,
                Notestatus::status((int) $row->final_status)->status,
                (int) $row->total_rounds,
                (int) $row->rejected_rounds,
                in_array($row->first_round_decision, ['APPROVED', 'APPROVED_WITH_REMARKS'], true) ? 'Sim' : 'Não',
                $row->last_submitted_at,
                $this->decisionPt($row->last_decision),
                $motives->get($row->production_id, '—'),
                $row->last_analyst_name ?: '—',
                $row->last_analyst_note ?: '—',
                round((float) $cost['planned'], 2),
                round((float) $cost['revised'], 2),
                round((float) $cost['planned_company'], 2),
                round((float) $cost['planned_client'], 2),
                round((float) $cost['revised_company'], 2),
                round((float) $cost['revised_client'], 2),
                round((float) $cost['economy'], 2),
                round((float) $cost['increase'], 2),
                round((float) $cost['revised'] - (float) $cost['planned'], 2),
                round((float) $cost['planned_company'] - (float) $cost['revised_company'], 2),
                round((float) $cost['planned_client'] - (float) $cost['revised_client'], 2),
            ];
        })->all();

        return ['title' => 'Produções', 'headings' => $headings, 'rows' => $rows];
    }

    private function sheetRejectionsDetail(Collection $productionIds): array
    {
        $headings = [
            'ID da produção', 'Nota', 'Rodada', 'Data reprovação', 'Categoria', 'Subcategoria',
            'Item', 'Ação', 'Origem', 'Quantidade', 'Observação', 'Analista', 'Laudo técnico',
            'Última produção levantamento', 'Último levantador',
        ];

        if ($productionIds->isEmpty()) {
            return ['title' => 'Reprovações Detalhe', 'headings' => $headings, 'rows' => []];
        }

        $surveyByNote = $this->latestSurveyByNote($productionIds);

        $rows = $this->findingsBase($productionIds)
            ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
            ->join('project_review_subcategories as s', 's.id', '=', 'f.subcategory_id')
            ->join('project_review_categories as c', 'c.id', '=', 's.category_id')
            ->leftJoin('project_review_items as i', 'i.id', '=', 'f.item_id')
            ->where('cy.decision', 'REJECTED')
            ->selectRaw("
                p.id as production_id,
                p.note_id as note_id,
                COALESCE(n.note, '-') as note_number,
                cy.round_number,
                cy.decided_at as rejected_at,
                c.name as category_name,
                s.name as subcategory_name,
                COALESCE(i.name, 'Estrutura sem item') as item_name,
                COALESCE(f.action_type, 'FALTA') as action_type,
                COALESCE(f.origin, '-') as origin_name,
                COALESCE(f.quantity, 0) as quantity,
                COALESCE(f.note, '') as note,
                COALESCE(u.name, '-') as analyst_name,
                COALESCE(cy.analyst_note, '') as analyst_note
            ")
            ->leftJoin('users as u', 'u.id', '=', 'cy.decided_by')
            ->orderByDesc('cy.decided_at')
            ->get()
            ->map(function ($r) use ($surveyByNote) {
                $survey = $surveyByNote->get((int) $r->note_id);

                return [
                    $r->production_id,
                    $r->note_number,
                    $r->round_number,
                    $r->rejected_at,
                    $r->category_name,
                    $r->subcategory_name,
                    $r->item_name,
                    $r->action_type,
                    $r->origin_name,
                    $r->quantity,
                    $r->note,
                    $r->analyst_name,
                    $r->analyst_note,
                    $survey->production_id ?? '-',
                    $survey->user_name ?? '-',
                ];
            })
            ->all();

        return ['title' => 'Reprovações Detalhe', 'headings' => $headings, 'rows' => $rows];
    }

    private function latestSurveyByNote(Collection $productionIds): Collection
    {
        if ($productionIds->isEmpty()) {
            return collect();
        }

        $noteIds = Production::query()
            ->whereIn('id', $productionIds)
            ->pluck('note_id')
            ->filter()
            ->unique()
            ->values();

        if ($noteIds->isEmpty()) {
            return collect();
        }

        $surveyServiceId = $this->resolveSurveyServiceId();

        $query = DB::table('productions as p')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->whereIn('p.note_id', $noteIds)
            ->selectRaw("
                p.note_id,
                p.id as production_id,
                COALESCE(u.name, '-') as user_name
            ")
            ->orderByDesc('p.id');

        if ($surveyServiceId) {
            $query->where('p.service_id', $surveyServiceId);
        } else {
            $query->join('services as sv', 'sv.uuid', '=', 'p.service_id')
                ->whereRaw('LOWER(sv.service) like ?', ['%levantamento%']);
        }

        return $query->get()
            ->groupBy('note_id')
            ->map(fn ($rows) => $rows->first());
    }

    private function resolveSurveyServiceId(): ?string
    {
        $configured = SystemSetting::getValue('project_review_survey_service_id');

        if ($configured && Service::query()->where('uuid', $configured)->exists()) {
            return $configured;
        }

        return Service::query()
            ->whereRaw('LOWER(service) like ?', ['%levantamento%'])
            ->value('uuid');
    }

    private function sheetFindingsOriginDetail(Collection $productionIds): array
    {
        $headings = [
            'Projeto',
            'ID da produção',
            'Origem',
            'Categoria',
            'Subcategoria',
            'Item',
            'Desenhista',
            'Levantador',
            'Quando terminou',
            'SLA enviado em',
            'SLA decidido em',
            'SLA horas',
            'Analista',
        ];

        if ($productionIds->isEmpty()) {
            return ['title' => 'Erros por Origem', 'headings' => $headings, 'rows' => []];
        }

        $surveyByNote = $this->latestSurveyByNote($productionIds);

        $rows = $this->findingsBase($productionIds)
            ->leftJoin('notes as n', 'n.id', '=', 'p.note_id')
            ->join('project_review_subcategories as s', 's.id', '=', 'f.subcategory_id')
            ->join('project_review_categories as c', 'c.id', '=', 's.category_id')
            ->leftJoin('project_review_items as i', 'i.id', '=', 'f.item_id')
            ->leftJoin('users as ud', 'ud.id', '=', 'p.user_id')
            ->leftJoin('users as ua', 'ua.id', '=', 'cy.decided_by')
            ->where('cy.decision', 'REJECTED')
            ->selectRaw("
                p.id as production_id,
                p.note_id as note_id,
                p.completed_at as completed_at,
                COALESCE(n.note, '-') as note_number,
                COALESCE(f.origin, '-') as origin_name,
                COALESCE(c.name, '-') as category_name,
                COALESCE(s.name, '-') as subcategory_name,
                COALESCE(i.name, 'Estrutura sem item') as item_name,
                COALESCE(ud.name, '-') as designer_name,
                cy.submitted_at as sla_submitted_at,
                cy.decided_at as sla_decided_at,
                COALESCE(ua.name, '-') as analyst_name,
                TIMESTAMPDIFF(HOUR, cy.submitted_at, cy.decided_at) as sla_hours
            ")
            ->orderByDesc('cy.decided_at')
            ->get()
            ->map(function ($r) use ($surveyByNote) {
                $survey = $surveyByNote->get((int) $r->note_id);

                return [
                    $r->note_number,
                    $r->production_id,
                    $r->origin_name,
                    $r->category_name,
                    $r->subcategory_name,
                    $r->item_name,
                    $r->designer_name,
                    $survey->user_name ?? '-',
                    $r->completed_at,
                    $r->sla_submitted_at,
                    $r->sla_decided_at,
                    is_null($r->sla_hours) ? null : (int) $r->sla_hours,
                    $r->analyst_name,
                ];
            })
            ->all();

        return ['title' => 'Erros por Origem', 'headings' => $headings, 'rows' => $rows];
    }
}
