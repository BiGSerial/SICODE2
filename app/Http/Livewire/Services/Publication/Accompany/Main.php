<?php

namespace App\Http\Livewire\Services\Publication\Accompany;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Http\Livewire\Services\Concerns\{BuildsLegalNoteTags, FinishesCanceledInforme};
use App\Models\{File, Note, Production, Service, User};
use App\Models\WorkReportFlowProduction;
use App\Services\Accompany\PublicationAccompanyRowPresenter;
use App\Services\Files\FileStorageService;
use App\Support\Ops\{ReportSapPending};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{Cache, DB, Gate};
use Livewire\{Component, WithPagination};

/**
 * Acompanhamento de Publicação (Serviços): a fila de trabalho do usuário, em três abas (Produção, Publicados em espera e Transferências).
 * Busca, tipo e filtros (Rubrica, Município) seguem o padrão de docs/PADRAO_LISTAS_OPERACIONAIS.md (`WithListFilters`, na URL); a linha
 * sai pronta do `PublicationAccompanyRowPresenter`. Só o superadm enxerga a fila de outro usuário (`user_s`, na URL como `usuario`).
 */
class Main extends Component
{
    use \App\Http\Livewire\Concerns\WithSapWaitingToggle;
    use WithPagination;
    use BuildsLegalNoteTags;
    use FinishesCanceledInforme;
    use WithListFilters;

    protected $paginationTheme = 'bootstrap';

    public const PAGE_SIZES = [25, 50, 100, 250];

    public const TABS = ['producao', 'espera', 'transferencias'];

    /** Status da produção "publicado em espera" (Notestatus 28). */
    private const STATUS_WAITING = 28;

    public $service;

    public $perPage = 50;

    public $search = '';

    /** Tipo de nota: 1 = Nota, 2 = OV, vazio = ambos. */
    public $typeNote = '';

    /** Aba aberta (na URL como `aba`): estado do servidor, para sobreviver a qualquer re-render. */
    public $tab = 'producao';

    /** Visão administrativa: o superadm vê a fila de outro usuário. */
    public $user_s = '';

    public $advanceSearch;

    /** @var array<int, string> notas ou pedidos da busca em lote */
    public $multiSearch = [];

    /** Método (e não propriedade): o trait não redeclara `$queryString` do Livewire\Component. */
    protected function queryString(): array
    {
        return [
            'search'         => ['except' => '', 'as' => 'buscar'],
            'typeNote'       => ['except' => '', 'as' => 'tipo'],
            'filters'        => ['except' => [], 'as' => 'f'],
            'perPage'        => ['except' => 50, 'as' => 'pp'],
            'tab'            => ['except' => 'producao', 'as' => 'aba'],
            'user_s'         => ['except' => '', 'as' => 'usuario'],
            'hideSapWaiting' => ['except' => false, 'as' => 'ocultar_finalizadas'],
        ];
    }

    protected $listeners = [
        'refresh_accomany'        => '$refresh',
        'refresh_list'            => '$refresh',
        'getCopy'                 => 'copy',
        'confirm_finish_canceled' => 'finishCanceled',
    ];

    public function mount($service)
    {
        $this->service = Service::where('uuid', $service)->first();

        $this->perPage  = in_array((int) $this->perPage, self::PAGE_SIZES, true) ? (int) $this->perPage : 50;
        $this->tab      = in_array($this->tab, self::TABS, true) ? $this->tab : 'producao';
        $this->typeNote = in_array((string) $this->typeNote, ['1', '2'], true) ? (string) $this->typeNote : '';
        $this->filters  = $this->normalizeFilters($this->filters);
    }

    /** De quem é a fila: do próprio usuário, ou do usuário escolhido pelo superadm. */
    protected function targetUserId(): string
    {
        return $this->user_s && Gate::allows('superadm') ? (string) $this->user_s : (string) auth()->id();
    }

    // ---------- Estado da tela ----------

    public function updated($name): void
    {
        if ($name === 'page' || str_starts_with((string) $name, 'advanceSearch')) {
            return;
        }

        $this->resetPage();
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'producao';
        $this->resetPage();
    }

    /** "Limpar tudo": filtros, busca (simples e em lote), tipo e visão administrativa. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->typeNote      = '';
        $this->advanceSearch = '';
        $this->multiSearch   = [];
        $this->user_s        = '';
        $this->filters       = [];

        $this->afterListFiltersChanged();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || filled($this->search) || filled($this->typeNote) || $this->multiSearch !== [] || filled($this->user_s);
    }

    public function buscarMulti(): void
    {
        $this->search = '';
        // Separa por linha, espaço, vírgula ou ponto e vírgula.
        $this->multiSearch = collect(preg_split('/[\s,;\r\n\t]+/', (string) $this->advanceSearch))
            ->map(fn ($term) => trim((string) $term))->filter()->unique()->take(300)->values()->all();

        $this->advanceSearch = '';
        $this->resetPage();
        $this->dispatchBrowserEvent('hideModal');
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->resetPage();
    }

    public function copy($msg)
    {
        $this->dispatchBrowserEvent('torrada', ['status' => 'success', 'menssage' => $msg]);
    }

    // ---------- Filtros (WithListFilters) ----------

    protected function listFilterDefinitions(): array
    {
        return [
            'rubrica' => ['label' => 'Rubrica'],
            'city'    => ['label' => 'Município'],
        ];
    }

    protected function listFilterOptions(): array
    {
        $noteIds = fn () => Production::query()
            ->where('service_id', $this->service->uuid)->where('user_id', $this->targetUserId())->where('completed', false)
            ->select('note_id');

        $distinct = fn (string $column) => $this->rememberFilterOptions($column, fn () => Note::query()
            ->whereIn('id', $noteIds())->whereNotNull($column)->where($column, '!=', '')
            ->distinct()->orderBy($column)->pluck($column)
            ->map(fn ($value) => ['v' => (string) $value, 'l' => (string) $value])->all());

        return ['rubrica' => $distinct('rubrica'), 'city' => $distinct('lexp')];
    }

    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . $this->service->uuid . ':' . $this->targetUserId();
    }

    /** A fila muda a cada nota assumida ou concluída: as opções valem pouco tempo. */
    protected function listFilterCacheTtl(): int
    {
        return 120;
    }

    /**
     * Usuários com atividade em aberto nesta atividade, para a visão administrativa do superadm.
     *
     * @return array<int, array{id: string, name: string, total: int}>
     */
    protected function adminUserOptions(): array
    {
        if (!Gate::allows('superadm')) {
            return [];
        }

        return Cache::remember('accompany-admin-users:' . $this->service->uuid, 300, fn () => Production::query()
            ->join('users', 'users.id', '=', 'productions.user_id')
            ->where('productions.service_id', $this->service->uuid)->where('productions.completed', false)
            ->groupBy('users.id', 'users.name')->orderBy('users.name')
            ->get(['users.id', 'users.name', DB::raw('COUNT(*) as total')])
            ->map(fn ($u) => ['id' => (string) $u->id, 'name' => (string) $u->name, 'total' => (int) $u->total])->all());
    }

    // ---------- Consultas ----------

    /** Escopo comum das duas abas: fila do usuário, busca, tipo e filtros. O OR da busca fica num grupo só e nunca escapa do escopo. */
    protected function baseQuery(): Builder
    {
        $query = Production::query()
            ->join('notes', 'productions.note_id', '=', 'notes.id')
            ->where('productions.service_id', $this->service->uuid)
            ->where('productions.user_id', $this->targetUserId())
            // Finalizada fica até o SAP confirmar a 0020 em todas as ordens do informe (24 h sem isso = vermelha).
            ->tap(fn ($q) => $this->sapWaitingScope($q, WorkReportFlowProduction::STAGE_PUBLICATION))
            ->select('productions.*');

        $term = trim((string) $this->search);

        $query->when($term !== '', function ($q) use ($term) {
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';

            return $q->where(fn ($w) => $w->where('notes.note', 'like', $like)->orWhere('notes.material', 'like', $like)->orWhere('notes.numPedido', 'like', $like));
        });

        $query->when($this->multiSearch, fn ($q) => $q->where(fn ($w) => $w->whereIn('notes.note', $this->multiSearch)->orWhereIn('notes.numPedido', $this->multiSearch)));
        $query->when($this->typeNote, fn ($q, $type) => $q->where('notes.type_note', $type));
        $query->when($this->filterValues('rubrica'), fn ($q, $values) => $q->whereIn('notes.rubrica', $values));
        $query->when($this->filterValues('city'), fn ($q, $values) => $q->whereIn('notes.lexp', $values));

        return $query;
    }

    /** Ordem da fila de Publicação: com informe da obra e sem ele (só BT Zero) por último. */
    private function withFormsOrder(Builder $query): Builder
    {
        return $query->selectRaw('
            CASE
                WHEN (SELECT COUNT(*) FROM ramal_reports WHERE ramal_reports.note_id = productions.note_id) > 0
                 AND (SELECT COUNT(*) FROM work_reports WHERE work_reports.note_id = productions.note_id) = 0
                THEN 1 ELSE 0
            END as forms
        ');
    }

    protected function productionQuery(): Builder
    {
        return $this->withFormsOrder($this->baseQuery())
            ->where(fn ($q) => $q->where('productions.status', '!=', self::STATUS_WAITING)->orWhereHas('Note.WorkForm'))
            ->whereDoesntHave('Note.RamalForm', fn ($q) => $q->where('rejected', true))
            ->orderByDesc('productions.priority')
            // Finalizada com SAP pendente (24 h ou mais) no topo; finalizada há pouco, aguardando o SAP, no fim.
            ->orderByRaw('CASE WHEN productions.completed = 1 THEN (CASE WHEN productions.completed_at <= ? THEN 0 ELSE 2 END) ELSE 1 END ASC', [now()->subHours(ReportSapPending::PENDING_HOURS)])
            ->orderByDesc('notes.is45')
            ->orderByDesc('productions.d5')
            ->orderByDesc('forms');
    }

    protected function waitingQuery(): Builder
    {
        return $this->withFormsOrder($this->baseQuery())
            ->where('productions.status', self::STATUS_WAITING)
            ->whereDoesntHave('Note.WorkForm')
            ->orderByDesc('productions.priority')
            ->orderByDesc('productions.d5')
            ->orderByDesc('forms');
    }

    /** Relações que a linha lê, carregadas uma vez para a página (sem consulta por linha). */
    private function loadRows($paginator)
    {
        $paginator->getCollection()->load([
            // minúsculas: `x-files.select-download-list` lê `$file->note` e `$file->service`, e o Eloquent guarda a relação pelo nome usado
            'Note.Files.note',
            'Note.Files.service',
            'Note.WorkForm.Orders',
            'Note.WorkForm.Equipment',
            'Note.WorkForm.Company',
            'Note.WorkForm.Note',
            'Note.RamalForm.Orders',
            'Note.RamalForm.BtzeroEquipment',
            'Note.RamalForm.Company',
            // Informe do vínculo do despacho de Publicação: ordens e duplo clique são dele, não do último informe da nota.
            'WorkReportFlowProductions' => fn ($q) => $q
                ->where('stage', WorkReportFlowProduction::STAGE_PUBLICATION)
                ->where('is_current', true)
                ->with(['WorkReport.Orders', 'WorkReport.Equipment', 'WorkReport.Company', 'WorkReport.Note']),
        ]);

        return $paginator;
    }

    /** Arquivos de ADS tácita da página inteira, numa consulta só (o componente de arquivos faria uma por linha). */
    private function tacitFileIds($paginator): array
    {
        $fileIds = collect($paginator->items())->flatMap(fn (Production $p) => $p->Note?->Files?->pluck('id') ?? [])->all();

        return $fileIds === [] ? [] : DB::table('adsforms_files as af')
            ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->whereIn('af.file_id', $fileIds)->where('a.tacit', true)->whereNotNull('a.work_report_id')
            ->pluck('af.file_id')->flip()->all();
    }

    public function blockWaiting($status)
    {
        if (!(session_status() == PHP_SESSION_ACTIVE) && !session()->isStarted()) {
            session()->start();
        }

        return isset($_SESSION['waitingForm']) && $status != 27;
    }

    // ---------- Ações da linha ----------

    /** A produção é da fila que está na tela? (o usuário, ou o escolhido pelo superadm) */
    private function ownsProduction($productionId): bool
    {
        return Production::query()
            ->whereKey($productionId)
            ->where('service_id', $this->service->uuid)
            ->where('user_id', $this->targetUserId())
            ->exists();
    }

    public function showForm($production): void
    {
        $production = $this->ownsProduction($production) ? Production::with('Note.RamalForm', 'Note.WorkForm')->find($production) : null;

        if (!$production) {
            return;
        }

        $work = PublicationAccompanyRowPresenter::workReport($production);

        if ($production->Note->RamalForm) {
            $this->emitTo('btzero.view.compare-form', 'showCompareForm', $production->Note->id);
        } elseif ($work) {
            $this->emitTo('partner.show.show-work-form', 'show_form', $work->id);
        }
    }

    public function goTransferProd($prod_id)
    {
        if ($this->ownsProduction($prod_id)) {
            $this->emit('transfer_production', $prod_id);
        }
    }

    /** Ao abrir a tela: se o usuário ainda tem uma nota em atividade, abre o formulário dela (e avisa que é preciso encerrá-la ou pausá-la). */
    public function checkOpen()
    {
        $check = Production::where('service_id', $this->service->uuid)->where('user_id', auth()->id())->where('status', 3)->first();

        if (!$check) {
            return;
        }

        $this->emitTo('services.publication.forms.jobform', 'showProduction', $check->id);

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'info',
            'title'    => 'NOTA AINDA EM ATIVIDADE',
            'html'     => "Para iniciar uma nova OV/NOTA, esta precisa ser ENCERRADA ou PAUSADA. \n
                <p class='text-bg-light mt-2 p-2'>
                    É importante salientar que existe um limite para interromper notas. Uma vez atingido esse limite, essas notas deverão ter uma destinação
                    adequada.
                </p>
            ",
        ]);
    }

    public function downloadFile($id)
    {
        if ($file = File::find($id)) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file, $file->file_name);
            }
        }
    }

    /** Copia "nota + ordens" da página para colar no Excel. */
    public function sendCopyToExcel()
    {
        $query = $this->tab === 'espera' ? $this->waitingQuery() : $this->productionQuery();

        $rows = $this->loadRows($query->paginate((int) $this->perPage))->getCollection()->map(function (Production $production) {
            $form = PublicationAccompanyRowPresenter::workReport($production) ?? $production->Note->RamalForm;

            return [$production->Note->note, $form ? $form->Orders->pluck('ordem')->all() : []];
        });

        $this->dispatchBrowserEvent('copyToExcel', ['lists' => $rows]);
    }

    public function render()
    {
        $presenter = app(PublicationAccompanyRowPresenter::class);
        $waiting   = $this->tab === 'espera';

        $lists = $this->tab === 'transferencias' ? null : $this->loadRows(($waiting ? $this->waitingQuery() : $this->productionQuery())->paginate((int) $this->perPage));
        $legal = $lists ? $this->buildLegalTagsByNoteIds(collect($lists->items())->pluck('note_id')->all()) : [];
        // Informe cancelado: a atividade não tem o que executar; só Finalizar (por cancelamento), que registra quem cancelou e quando.
        $canceled = $lists ? app(\App\Services\Production\CanceledInformeService::class)->forProductions(collect($lists->items())->pluck('id')->all()) : [];

        return view('livewire.services.publication.accompany.main', [
            'sapWaiting'   => $this->sapWaitingCounts(WorkReportFlowProduction::STAGE_PUBLICATION, $this->targetUserId()),
            'lists'        => $lists,
            'tacitFileIds' => $lists ? $this->tacitFileIds($lists) : [],
            'rows'         => $lists ? collect($lists->items())->map(function (Production $p) use ($presenter, $legal, $canceled) {
                $row             = $presenter->present($p, $legal[$p->note_id] ?? [], $this->blockWaiting($p->status));
                $row['canceled'] = $canceled[$p->id] ?? null;

                if ($row['canceled']) {
                    $row['informeId'] ??= $row['canceled']['id'];
                    $row['canFinish']  = !$p->completed;
                    $row['canAct']     = false;
                    $row['returnKind'] = null;
                }

                return $row;
            })->values() : collect(),
            'waitingTotal' => $this->waitingQuery()->toBase()->getCountForPagination(),
            'pageSizes'    => self::PAGE_SIZES,
            'hasCriteria'  => $this->hasCriteria(),
            'adminUsers'   => $this->adminUserOptions(),
            'viewingName'  => $this->user_s && Gate::allows('superadm') ? User::whereKey($this->user_s)->value('name') : null,
        ]);
    }
}
