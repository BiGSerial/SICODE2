<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\Concerns\WithListFilters;
use App\Http\Livewire\Partner\Concerns\PartnerListToolkit;
use App\Jobs\Engineers\WorkedListExportJob;
use App\Models\File;
use App\Services\Engineers\WorkedListQuery;
use App\Services\Files\FileStorageService;
use App\Support\Ops\Tone;
use Carbon\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\{Component, WithPagination};

/**
 * Lista de informes finais (lista de controle: docs/PADRAO_LISTAS_OPERACIONAIS.md §10), do mais recente para o mais antigo.
 * A consulta (e o resumo) vêm de WorkedListQuery, a mesma do Excel.
 *
 * Uma tela, dois perfis (o perfil é a CLASSE, nunca um dado vindo do navegador):
 *  - Engenharia (`engineers.workedlist`, esta classe): situação Informados/Rejeitados/Todos e o dossiê do informe (`engineers.inform-detail`).
 *  - Responsável (`responsible.workedlist`, `Responsible\Workedlist`): só informes não rejeitados e o detalhe enxuto (`partner.show.show-work-form`).
 * O que cada perfil pode fica em `capabilities()`; as ações conferem a permissão no servidor.
 */
class Workedlist extends Component
{
    use PartnerListToolkit;
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    public const PER_PAGE = [25, 50, 100, 250];

    public $perPage = 50;

    public string $search = '';

    /** @var array<int, string> notas/ordens da busca em lote (código inteiro) */
    public array $multiSearch = [];

    public string $advanceSearch = '';

    public string $situacao = 'informados';

    /** com | sem | tacita | atrasada | '' (cartões da ADS). */
    public string $ads = '';

    public string $preset = 'all';

    public ?string $dt_in = null;

    public ?string $dt_out = null;

    protected $queryString = [
        'search'   => ['except' => '', 'as' => 'buscar'],
        'situacao' => ['except' => 'informados', 'as' => 'situacao'],
        'ads'      => ['except' => '', 'as' => 'ads'],
        'preset'   => ['except' => 'all', 'as' => 'periodo'],
        'dt_in'    => ['except' => '', 'as' => 'dtin'],
        'dt_out'   => ['except' => '', 'as' => 'dtout'],
        'page'     => ['except' => 1, 'as' => 'p'],
        'perPage'  => ['as' => 'pp'],
        'filters'  => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list' => '$refresh',
    ];

    /** Perfil da tela: `engineer` | `responsible` (também é a gate exigida). */
    protected function profile(): string
    {
        return 'engineer';
    }

    /**
     * O que o perfil pode fazer na tela (decidido no servidor).
     *
     * @return array{situation: bool, dossier: bool, export: bool}
     */
    public function capabilities(): array
    {
        $engineer = $this->profile() === 'engineer';

        return [
            'situation' => $engineer, // ver rejeitados (Informados/Rejeitados/Todos)
            'dossier'   => $engineer, // dossiê com PEP, operações e evidências (engineers.inform-detail)
            'export'    => true,
        ];
    }

    /** Textos do cabeçalho por perfil. */
    protected function screenTexts(): array
    {
        return [
            'eyebrow'  => 'Controle · Engenharia · Informes finais',
            'subtitle' => 'Todos os informes finais de obra, do mais recente para o mais antigo: onde foi, de quem é, em que situação está e se a ADS chegou.',
        ];
    }

    public function mount(): void
    {
        $this->authorizeProfile();
        Carbon::setLocale('pt_BR');

        $this->perPage  = $this->validPerPage($this->perPage);
        $this->situacao = $this->validSituation($this->situacao);
        $this->ads      = array_key_exists($this->ads, WorkedListQuery::ADS) ? $this->ads : '';
        $this->filters  = $this->normalizeFilters($this->filters);

        if (!in_array($this->preset, ['custom', 'all'], true)) {
            $this->applyPreset($this->preset);
        }
    }

    public function hydrate(): void
    {
        $this->authorizeProfile();
        Carbon::setLocale('pt_BR');
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empreiteira'],
            'rubrica' => ['label' => 'Rubrica'],
            'region'  => ['label' => 'Região'],
            'city'    => ['label' => 'Município', 'depends' => ['region']],
            'changes' => ['label' => 'Alteração no projeto'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->companyFilterOptions(),
            'changes' => [['v' => 'sim', 'l' => 'Com alteração'], ['v' => 'nao', 'l' => 'Sem alteração']],
        ] + $this->reportLocationFilterOptions();
    }

    /** Empreiteiras que o usuário enxerga (a mesma regra de acesso da consulta). */
    protected function companyFilterOptions(): array
    {
        return app(WorkedListQuery::class)->options(auth()->user())['companies']
            ->map(fn ($company) => ['v' => (string) $company->id, 'l' => (string) $company->name])
            ->values()
            ->all();
    }

    /** As opções de empresa dependem de quem vê (superadm vê todas). */
    protected function listFilterCacheScope(): string
    {
        return static::class . ':' . (auth()->user()?->superadm ? 'all' : auth()->id());
    }

    public function updated($name): void
    {
        if (!in_array($name, ['page', 'advanceSearch'], true)) {
            $this->resetPage();
        }
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->validPerPage($this->perPage);
    }

    public function updatedSituacao(): void
    {
        $this->situacao = $this->validSituation($this->situacao);
    }

    public function updatedDtIn(): void
    {
        $this->preset = 'custom';
    }

    public function updatedDtOut(): void
    {
        $this->preset = 'custom';
    }

    public function setPreset(string $preset): void
    {
        $this->applyPreset($preset);
        $this->resetPage();
    }

    /** Cartões da ADS: um por vez; clicar de novo desmarca. */
    public function quickAds(string $ads): void
    {
        $ads       = array_key_exists($ads, WorkedListQuery::ADS) ? $ads : '';
        $this->ads = $this->ads === $ads ? '' : $ads;
        $this->resetPage();
    }

    /** Cartão "Alteração no projeto": liga/desliga o filtro (que também está no painel de filtros). */
    public function quickChanges(): void
    {
        $this->applyListFilters(array_merge($this->filters, ['changes' => $this->filterValues('changes') === ['sim'] ? [] : ['sim']]));
    }

    public function applyMultiSearch(): void
    {
        $this->search        = '';
        $this->multiSearch   = $this->parseSearchTerms($this->advanceSearch);
        $this->advanceSearch = '';
        $this->resetPage();
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->resetPage();
    }

    /** "Limpar filtros": busca, lote, situação, ADS, período e filtros. Não mexe na quantidade por página. */
    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'multiSearch', 'advanceSearch', 'ads', 'dt_in', 'dt_out']);
        $this->situacao = 'informados';
        $this->preset   = 'all';
        $this->clearListFilters();
    }

    public function exportToExcel(): void
    {
        $this->skipRender();
        abort_unless($this->capabilities()['export'], 403);

        WorkedListExportJob::dispatch($this->queryFilters(), auth()->id(), $this->profile())
            ->onConnection((string) config('queue.channels.exports.connection', 'database'))
            ->onQueue((string) config('queue.channels.exports.queue', 'exports'));

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'EXPORTAÇÃO EM ANDAMENTO.',
            'html'     => "<div class='card'><div class='card-body'><p>A lista de informes está sendo gerada em Excel, com todos os registros dos filtros atuais. Você será notificado quando o arquivo estiver pronto para download.</p><p class='fw-bold'>Verifique sua Central de Notificação.</p></div></div>",
            'timer'    => 5000,
        ]);
    }

    /** Baixa um arquivo da nota de um informe que o usuário enxerga nesta tela (nunca um arquivo qualquer por id). */
    public function downloadFile($id)
    {
        $file    = File::find($id);
        $service = app(WorkedListQuery::class);
        $visible = $file && $service->query(auth()->user(), $service->normalize(['situacao' => $this->capabilities()['situation'] ? 'todos' : 'informados']))
            ->reorder()->where('work_reports.note_id', $file->note_id)->exists();

        if ($visible) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }
        }

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'error',
            'title'    => 'ARQUIVO INEXISTENTE!',
            'timer'    => 5000,
        ]);
    }

    /** Tom semântico do status atual do informe (a classe `text-bg-*` gravada no informe). */
    public function statusTone(?string $class): string
    {
        return Tone::fromBootstrap($class ? trim(str_replace(['text-bg-', 'border'], '', $class)) : null);
    }

    public function render()
    {
        $service = app(WorkedListQuery::class);
        $user    = auth()->user();
        $raw     = $this->queryFilters();
        $f       = $service->normalize($raw);

        $lists = $service->withRelations($service->query($user, $f))->paginate((int) $this->perPage);

        // Arquivos só da página; o componente de arquivos lê `$file->note`: reaproveita a nota já carregada.
        $lists->getCollection()->load('Note.Files.service');
        $files = $lists->getCollection()->flatMap(function ($report) {
            $report->Note?->Files->each(fn ($file) => $file->setRelation('note', $report->Note));

            return $report->Note?->Files ?? collect();
        });

        $hasCriteria = $this->hasListFilters() || trim($this->search) !== '' || $this->multiSearch !== [] || $this->ads !== ''
            || $this->situacao !== 'informados' || $this->dt_in || $this->dt_out;

        return view('livewire.engineers.workedlist', [
            'lists' => $lists,
            // Cartões: o recorte da lista sem o filtro da ADS (os cartões são esse filtro).
            'summary'     => $service->summary($user, $service->normalize(array_merge($raw, ['ads' => '']))),
            'service'     => $service,
            'range'       => $f,
            'can'         => $this->capabilities(),
            'texts'       => $this->screenTexts(),
            'tacitFiles'  => $this->tacitFileIdsFor($files->pluck('id')),
            'hasCriteria' => $hasCriteria,
        ]);
    }

    /** Filtros da tela no formato da WorkedListQuery (tela e Excel leem o mesmo). */
    protected function queryFilters(): array
    {
        return [
            'from'     => $this->dt_in,
            'to'       => $this->dt_out,
            'search'   => $this->search,
            'multi'    => $this->multiSearch,
            'company'  => $this->filterValues('company'),
            'rubrica'  => $this->filterValues('rubrica'),
            'region'   => $this->filterValues('region'),
            'city'     => $this->filterValues('city'),
            'changes'  => $this->filterValues('changes'),
            'ads'      => $this->ads,
            'situacao' => $this->validSituation($this->situacao),
        ];
    }

    protected function authorizeProfile(): void
    {
        abort_unless(Gate::allows($this->profile()), 403);
    }

    /** Só a Engenharia escolhe a situação; o Responsável vê sempre os informes não rejeitados. */
    private function validSituation(?string $situation): string
    {
        return $this->capabilities()['situation'] && array_key_exists((string) $situation, WorkedListQuery::SITUATIONS)
            ? (string) $situation
            : 'informados';
    }

    private function validPerPage($value): int
    {
        return in_array((int) $value, self::PER_PAGE, true) ? (int) $value : 50;
    }

    private function applyPreset(string $preset): void
    {
        $this->preset = array_key_exists($preset, WorkedListQuery::PRESETS) ? $preset : 'all';

        [$this->dt_in, $this->dt_out] = app(WorkedListQuery::class)->presetRange($this->preset);
    }
}
