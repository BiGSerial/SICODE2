<?php

namespace App\Http\Livewire\Quality;

use App\Http\Livewire\Quality\Concerns\WithQualityListFilters;
use App\Models\{Company, QualityMember};
use App\Services\Quality\{QualityActivities, QualityBulkSearch, QualityEligibilityService, QualityNoteFilters};
use Livewire\{Component, WithPagination};

/**
 * Pool de Notas da Gestão no padrão de listas operacionais (docs/PADRAO_LISTAS_OPERACIONAIS.md): busca e filtros da Nota
 * na URL, tabela .ops-table, seleção em lote. O despacho ao N1 continua postando em `quality.dispatch` (mesma regra).
 */
class Pool extends Component
{
    use WithPagination;
    use WithQualityListFilters;

    public const PER_PAGE = 20;

    protected $paginationTheme = 'bootstrap';

    public function queryString(): array
    {
        return $this->qualityQueryString();
    }

    protected function qualityFilterKeys(): array
    {
        return ['rubrica', 'nstats', 'region', 'regional', 'city'];
    }

    /** Entrada no formato do Pool (o mesmo que o despacho "todas do filtro" refaz a partir de `filter_query`). */
    public function poolInput(): array
    {
        $input = $this->qualityInput();
        $note  = $input['q'] ?? null;
        unset($input['q']);

        return array_filter(['note' => $note] + $input, fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    public function render(QualityEligibilityService $eligibility, QualityActivities $activities, QualityNoteFilters $filters, QualityBulkSearch $bulk)
    {
        $input     = $this->poolInput();
        $bulkNotes = $bulk->get('pool');
        $query     = $filters->apply($eligibility->query(['note' => $input['note'] ?? null, 'notes' => $bulkNotes]), $input);
        $report    = $bulkNotes ? $bulk->missingReport($bulkNotes, (clone $query)->reorder()->toBase()->get(['note', 'numPedido'])->flatMap(fn ($n) => [$n->note, $n->numPedido]), null, true) : [];

        return view('livewire.quality.pool', [
            'pool'              => $query->with('City:rdMunicipio,municipio,cidade')->select(['id', 'nexp', 'note', 'numPedido', 'material', 'nstats', 'rubrica', 'lexp', 'group1', 'days_left', 'dt_status'])->paginate(self::PER_PAGE),
            'bulkNotes'         => $bulkNotes,
            'bulkReport'        => $report,
            'companies'         => Company::query()->whereIn('id', QualityMember::query()->where('role', QualityMember::N1)->where('active', true)->pluck('company_id'))->orderBy('name')->get(),
            'rules'             => $eligibility->rules(),
            'fixedRules'        => QualityEligibilityService::FIXED_RULES,
            'missingActivities' => $activities->missing(),
            'filterQuery'       => http_build_query($input),
            'pickLimit'         => QualityBulkSearch::LIMIT,
        ]);
    }
}
