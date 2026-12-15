<?php

namespace App\Http\Livewire\Admin\Control;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\WithListFilters;
use App\Models\{Company, WorkReport};
use App\Services\WorkReports\{WorkReportControlRowPresenter, WorkReportDataQuality};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use App\Traits\WildcardFormmater;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\{Component, WithPagination};

/**
 * Controle de dados → Informe de obra: conferência e correção dos informes finais (`work_reports`).
 * Lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10): cartões de aprovação e de conferência (`WorkReportDataQuality`)
 * servem de filtro e contam no mesmo recorte; busca simples e em massa, Empresa e Situação no fluxo pelo `WithListFilters`, tudo na URL.
 * A edição é o `Admin\Control\WorkReportEdit`, aberto pela linha.
 */
class WorkReportList extends Component
{
    use TextFormatter;
    use WildcardFormmater;
    use WithListFilters;
    use WithPagination;

    public const APPROVALS = [
        'pending'  => ['label' => 'Pendentes', 'tone' => 'amber', 'icon' => 'ri-time-line'],
        'approved' => ['label' => 'Aprovados', 'tone' => 'green', 'icon' => 'ri-checkbox-circle-line'],
        'rejected' => ['label' => 'Rejeitados', 'tone' => 'red', 'icon' => 'ri-close-circle-line'],
        'canceled' => ['label' => 'Cancelados', 'tone' => 'muted', 'icon' => 'ri-forbid-line'],
    ];

    protected $paginationTheme = 'bootstrap';

    public int $perPage = 50;

    public string $search = '';

    public ?string $advancedSearch = null;

    /** @var array<int, string> */
    public array $multiSearch = [];

    /** Cartão de aprovação marcado (chave de APPROVALS) ou ''. */
    public string $approval = '';

    /** Cartão de conferência marcado (chave de WorkReportDataQuality::CHECKS) ou ''. */
    public string $check = '';

    /** Informe aguardando a confirmação de remoção (modal). */
    public ?int $removeId = null;

    protected $queryString = [
        'search'      => ['except' => '', 'as' => 'buscar'],
        'multiSearch' => ['except' => [], 'as' => 'lote'],
        'approval'    => ['except' => '', 'as' => 'situacao'],
        'check'       => ['except' => '', 'as' => 'conferir'],
        'page'        => ['except' => 1, 'as' => 'p'],
        'perPage'     => ['except' => 50, 'as' => 'pp'],
        'filters'     => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list' => '$refresh',
    ];

    public function mount(): void
    {
        $this->approval = array_key_exists($this->approval, self::APPROVALS) ? $this->approval : '';
        $this->check    = WorkReportDataQuality::has($this->check) ? $this->check : '';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->resetPage();
    }

    public function toggleApproval(string $key): void
    {
        $this->approval = ($this->approval === $key || !array_key_exists($key, self::APPROVALS)) ? '' : $key;
        $this->resetPage();
    }

    public function toggleCheck(string $key): void
    {
        $this->check = ($this->check === $key || !WorkReportDataQuality::has($key)) ? '' : $key;
        $this->resetPage();
    }

    /** Busca em massa: notas, ordens, DDs ou ids, um por linha (ou separados por espaço, vírgula, ponto e vírgula). */
    public function buscarMulti(): void
    {
        if (!trim((string) $this->advancedSearch)) {
            return;
        }

        $this->multiSearch = array_values(array_unique(array_filter(array_map('trim', $this->formatTextToArray($this->advancedSearch)))));

        if ($this->multiSearch) {
            $this->search         = '';
            $this->advancedSearch = null;
            $this->resetPage();
            $this->dispatchBrowserEvent('hideModal');
        }
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->resetPage();
    }

    public function hasCriteria(): bool
    {
        return $this->search !== '' || $this->multiSearch || $this->approval !== '' || $this->check !== '' || $this->hasListFilters();
    }

    /** "Limpar filtros": busca (simples e em massa), cartões e filtros. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search      = '';
        $this->multiSearch = [];
        $this->approval    = '';
        $this->check       = '';
        $this->clearListFilters();
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empresa'],
            'flow'    => ['label' => 'Situação no fluxo'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->rememberFilterOptions('company', fn () => Company::withTrashed()
                ->whereIn('id', WorkReport::query()->whereNotNull('company_id')->distinct()->select('company_id'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn (Company $company) => ['v' => (string) $company->id, 'l' => (string) $company->name])
                ->all()),
            'flow' => $this->rememberFilterOptions('flow', fn () => WorkReport::query()
                ->whereNotNull('current_status_key')->where('current_status_key', '<>', '')
                ->selectRaw('current_status_key as k, MAX(current_status_label) as l')
                ->groupBy('current_status_key')
                ->orderBy('l')
                ->get()
                ->map(fn ($row) => ['v' => (string) $row->k, 'l' => (string) $row->l])
                ->all()),
        ];
    }

    /** Recorte da lista sem os cartões: busca, lote e filtros. Os cartões contam aqui. */
    private function scopedQuery(): Builder
    {
        $query = WorkReport::query();

        if ($this->search !== '') {
            $search = $this->formatWithWildcard($this->search);
            $query->where(function (Builder $q) use ($search) {
                $q->where('work_reports.id', $search->type, $search->search)
                    ->orWhere('dd', $search->type, $search->search)
                    ->orWhere('informer', $search->type, $search->search)
                    ->orWhere('responsible', $search->type, $search->search)
                    ->orWhere('team', $search->type, $search->search)
                    ->orWhereHas('Note', fn ($n) => $n->where('note', $search->type, $search->search))
                    ->orWhereHas('Orders', fn ($o) => $o->where('ordem', $search->type, $search->search));
            });
        }

        if ($this->multiSearch) {
            $values = $this->multiSearch;
            $query->where(function (Builder $q) use ($values) {
                $q->whereIn('work_reports.id', array_filter($values, 'ctype_digit'))
                    ->orWhereIn('dd', $values)
                    ->orWhereHas('Note', fn ($n) => $n->whereIn('note', $values))
                    ->orWhereHas('Orders', fn ($o) => $o->whereIn('ordem', $values));
            });
        }

        if ($companies = $this->filterValues('company')) {
            $query->whereIn('company_id', $companies);
        }

        if ($flows = $this->filterValues('flow')) {
            $query->whereIn('current_status_key', $flows);
        }

        return $query;
    }

    private function applyApproval(Builder $query, string $approval): Builder
    {
        $off = fn (string $column) => fn (Builder $q) => $q->where($column, false)->orWhereNull($column);

        return match ($approval) {
            'pending'  => $query->where('canceled', false)->where($off('approved'))->where($off('rejected')),
            'approved' => $query->where('canceled', false)->where('approved', true)->where($off('rejected')),
            'rejected' => $query->where('canceled', false)->where('rejected', true)->where($off('approved')),
            'canceled' => $query->where('canceled', true),
            default    => $query,
        };
    }

    private function listQuery(): Builder
    {
        $query = $this->applyApproval($this->scopedQuery(), $this->approval);

        if ($this->check !== '') {
            WorkReportDataQuality::apply($query, $this->check);
        }

        return $query->orderByDesc('work_reports.created_at')->orderByDesc('work_reports.id');
    }

    /** Contagem dos cartões de aprovação numa consulta só, no recorte atual (sem o cartão marcado). */
    private function approvalCounts(): array
    {
        $row = $this->scopedQuery()->toBase()->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN canceled = 0 AND COALESCE(approved, 0) = 0 AND COALESCE(rejected, 0) = 0 THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN canceled = 0 AND approved = 1 AND COALESCE(rejected, 0) = 0 THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN canceled = 0 AND rejected = 1 AND COALESCE(approved, 0) = 0 THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN canceled = 1 THEN 1 ELSE 0 END) as canceled
        ')->first();

        return collect(['total', ...array_keys(self::APPROVALS)])->mapWithKeys(fn ($k) => [$k => (int) ($row->{$k} ?? 0)])->all();
    }

    /** Valores da busca em massa que não bateram com nenhum informe (id, DD, nota ou ordem). */
    private function missingFromMultiSearch(): array
    {
        if (!$this->multiSearch) {
            return [];
        }

        $ids    = $this->scopedQuery()->select('work_reports.id');
        $found  = WorkReport::query()->whereIn('id', $ids)->pluck('id')->map(fn ($v) => (string) $v);
        $found  = $found->merge(WorkReport::query()->whereIn('id', $ids)->whereNotNull('dd')->pluck('dd'));
        $found  = $found->merge(DB::table('notes')->join('work_reports', 'work_reports.note_id', '=', 'notes.id')->whereIn('work_reports.id', $ids)->pluck('notes.note'));
        $found  = $found->merge(DB::table('orders')->join('order_work_report as owr', 'owr.order_id', '=', 'orders.id')->whereIn('owr.work_report_id', $ids)->pluck('orders.ordem'));
        $lookup = $found->map(fn ($v) => (string) $v)->flip();

        return array_values(array_filter($this->multiSearch, fn ($v) => !isset($lookup[(string) $v])));
    }

    public function askRemove(int $id): void
    {
        $this->removeId = WorkReport::query()->whereKey($id)->exists() ? $id : null;
    }

    public function cancelRemove(): void
    {
        $this->removeId = null;
    }

    /** O que some junto com o informe (o modal mostra antes de confirmar). */
    public function getRemoveSummaryProperty(): ?array
    {
        if (!$this->removeId) {
            return null;
        }

        $report = WorkReport::query()
            ->with('Note:id,note')
            ->withCount(['Orders', 'Equipment', 'Meeters', 'Returnwork', 'Files', 'FlowProductions'])
            ->withExists('Adsform')
            ->find($this->removeId);

        if (!$report) {
            return null;
        }

        return [
            'id'          => $report->id,
            'note'        => $report->Note?->note,
            'orders'      => $report->orders_count,
            'equipment'   => $report->equipment_count,
            'meeters'     => $report->meeters_count,
            'returns'     => $report->returnwork_count,
            'files'       => $report->files_count,
            'productions' => $report->flow_productions_count,
            'ads'         => (bool) $report->adsform_exists,
        ];
    }

    public function confirmRemove(): void
    {
        $workReport     = $this->removeId ? WorkReport::find($this->removeId) : null;
        $this->removeId = null;

        if (!$workReport) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Informe não encontrado', 'timer' => 2500]);

            return;
        }

        try {
            DB::transaction(function () use ($workReport) {
                $workReport->Orders()->detach();
                $workReport->Equipment()->delete();
                $workReport->Meeters()->delete();
                $workReport->Returnwork()->delete();

                $ads = $workReport->Adsform()->first();

                if ($ads) {
                    $ads->Files()->detach();
                    $ads->delete();
                }

                $workReport->delete();
            });
        } catch (\Throwable $e) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Não foi possível remover',
                'text'     => 'O informe tem vínculos que impedem a remoção (ex.: produções ou D5). Desfaça-os no editor e tente de novo.' . UnexpectedError::suffix($e, ErrorCode::AdminUnexpected, ['component' => static::class]),
            ]);

            return;
        }

        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => "Informe #{$workReport->id} removido", 'timer' => 2000]);
    }

    public function render()
    {
        $lists  = $this->listQuery()->with(['Note:id,note,type_note', 'Company:id,name', 'User:id,name', 'Orders:id,ordem'])->paginate($this->perPage);
        $issues = WorkReportDataQuality::issuesFor($lists->pluck('id')->all());

        return view('livewire.admin.control.work-report-list', [
            'lists'          => $lists,
            'rows'           => $lists->getCollection()->map(fn (WorkReport $r) => WorkReportControlRowPresenter::present($r, $issues[$r->id] ?? [])),
            'approvalCounts' => $this->approvalCounts(),
            'checkCounts'    => WorkReportDataQuality::counts($this->applyApproval($this->scopedQuery(), $this->approval)),
            'missing'        => $this->missingFromMultiSearch(),
        ]);
    }
}
