<?php

namespace App\Http\Livewire\ProjectValidation\Concerns;

use App\Http\Livewire\Concerns\{WithListFilters, WithLocationFilterOptions};
use App\Jobs\ProjectValidation\ExportProjectValidationJob;
use App\Models\{File, Note, Operation, User, ViabilityApproval};
use App\Services\Files\FileStorageService;
use App\Services\ProjectValidation\{ProjectValidationActions, ProjectValidationProfile, ProjectValidationQuery, ProjectValidationRowPresenter};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Livewire\WithPagination;

/**
 * Base das três telas da Validação de projetos (Responsável e Engenharia), no padrão docs/PADRAO_LISTAS_OPERACIONAIS.md:
 * busca (simples e em massa), tipo Nota/OV, filtros na URL (`WithListFilters`: Empreiteira, Rubrica, Região, Regional, Município e,
 * no "Em validação" da Engenharia, Validador), seleção em lote, confirmação em `x-ops.modal`, download de arquivo e Excel por Job.
 *
 * O componente só diz o perfil (`profileKey()`) e a tela (`screenKind()`); o que cada perfil pode fazer está em `ProjectValidationProfile`
 * e é conferido no servidor a cada requisição (gate do perfil) e em cada ação.
 * Trait Livewire não declara `$queryString` nem `$listeners` (colidem com `Livewire\Component`): usa os métodos.
 */
trait ProjectValidationScreen
{
    use WithListFilters;
    use WithLocationFilterOptions;
    use WithPagination;

    public static array $perPageSizes = [25, 50, 100, 200];

    protected $paginationTheme = 'bootstrap';

    public string $search = '';

    /** Busca em massa aplicada (códigos); `massText` é o texto do modal antes de aplicar. */
    public array $multiSearch = [];

    public string $massText = '';

    public string $type = '';

    public int $perPage = 50;

    /** @var array<int, string> */
    public array $selected = [];

    /** Ação aguardando confirmação no modal (assume | approve | remove) e as obras dela. */
    public ?string $pendingAction = null;

    /** @var array<int, int> */
    public array $pendingIds = [];

    /** responsible | engineer */
    abstract protected function profileKey(): string;

    /** pending | control | history */
    abstract protected function screenKind(): string;

    /** Critérios próprios da tela (atalhos, cartões, período), somados aos comuns. */
    abstract protected function screenCriteria(): array;

    /** Executa a ação confirmada no modal. */
    abstract protected function runPendingAction(string $action, array $ids): void;

    protected function queryString(): array
    {
        return array_merge([
            'search'  => ['except' => '', 'as' => 'busca'],
            'type'    => ['except' => '', 'as' => 'tipo'],
            'perPage' => ['except' => 50, 'as' => 'pp'],
            'filters' => ['except' => [], 'as' => 'f'],
        ], $this->screenQueryString());
    }

    protected function screenQueryString(): array
    {
        return [];
    }

    protected function getListeners()
    {
        return ['refresh_list' => '$refresh', 'update_list' => '$refresh'];
    }

    public function mountProjectValidationScreen(): void
    {
        $this->guardProfile();
        $this->perPage = in_array((int) $this->perPage, static::$perPageSizes, true) ? (int) $this->perPage : 50;
        $this->type    = in_array($this->type, ['1', '2'], true) ? $this->type : '';
    }

    /** Toda requisição Livewire passa pelo gate do perfil (as rotas protegem só a página; as ações vêm por /livewire/message). */
    public function hydrateProjectValidationScreen(): void
    {
        $this->guardProfile();
    }

    public function updatingProjectValidationScreen($name): void
    {
        if (in_array($name, ['search', 'type', 'perPage'], true)) {
            $this->resetPage();
            $this->selected = [];
        }
    }

    public function profile(): ProjectValidationProfile
    {
        return ProjectValidationProfile::make($this->profileKey());
    }

    protected function guardProfile(): void
    {
        abort_unless($this->profile()->allows(auth()->user()), 403);
    }

    // ── Filtros (WithListFilters) ───────────────────────────────────────────

    protected function listFilterDefinitions(): array
    {
        $defs = [
            'operacao' => ['label' => 'Empreiteira'],
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];

        if ($this->screenKind() === ProjectValidationQuery::CONTROL && $this->profile()->hasValidatorFilter()) {
            $defs['validator'] = ['label' => 'Validador'];
        }

        return $defs;
    }

    protected function listFilterOptions(): array
    {
        $options = [
            // "Empreiteira" = centro de trabalho da operação 0010 (o mesmo do legado `components.filter.filter`).
            'operacao' => $this->rememberFilterOptions('operacao', fn () => Operation::query()
                ->where('operacao', '0010')->whereNotNull('cenTrab')->where('cenTrab', '!=', '')
                ->distinct()->orderBy('cenTrab')->pluck('cenTrab')
                ->map(fn ($c) => ['v' => (string) $c, 'l' => (string) $c])->all()),
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();

        if (isset($this->listFilterDefinitions()['validator'])) {
            $options['validator'] = $this->rememberFilterOptions('validator', fn () => User::query()
                ->whereIn('id', ViabilityApproval::query()->select('user_id')->distinct())
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->all());
        }

        return $options;
    }

    protected function listFilterCacheScope(): string
    {
        return 'project-validation:' . $this->profileKey() . ':' . $this->screenKind();
    }

    // ── Critérios e consulta ────────────────────────────────────────────────

    /** Critérios crus da tela (o que vai para o Job do Excel). */
    public function criteria(): array
    {
        return array_merge([
            'search'  => $this->search,
            'mass'    => $this->multiSearch,
            'type'    => $this->type,
            'filters' => $this->filters,
        ], $this->screenCriteria());
    }

    protected function normalizedCriteria(array $extra = []): array
    {
        return ProjectValidationQuery::normalize(array_merge($this->criteria(), $extra), $this->profile());
    }

    protected function listQuery(array $extra = [])
    {
        return ProjectValidationQuery::build($this->screenKind(), $this->profile(), auth()->user(), $this->normalizedCriteria($extra));
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->multiSearch !== [] || $this->type !== '' || $this->hasScreenCriteria();
    }

    protected function hasScreenCriteria(): bool
    {
        return false;
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'multiSearch', 'massText', 'type']);
        $this->resetScreenCriteria();
        $this->clearListFilters();
    }

    protected function resetScreenCriteria(): void
    {
    }

    public function applyMassSearch(): void
    {
        $this->multiSearch = ProjectValidationQuery::tokens($this->massText);
        $this->search      = '';
        $this->selected    = [];
        $this->resetPage();
        $this->dispatchBrowserEvent('hideModal');
    }

    public function clearMultiSearch(): void
    {
        $this->reset(['multiSearch', 'massText']);
        $this->resetPage();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /** @return array<int, int> */
    protected function selectedIds(): array
    {
        return collect($this->selected)->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
    }

    // ── Confirmação (x-ops.modal) ───────────────────────────────────────────

    public function cancelPending(): void
    {
        $this->pendingAction = null;
        $this->pendingIds    = [];
    }

    public function confirmPending(): void
    {
        $action = $this->pendingAction;
        $ids    = $this->pendingIds;
        $this->cancelPending();

        if (!$action || !$ids) {
            return;
        }

        try {
            $this->runPendingAction($action, $ids);
        } catch (AuthorizationException $e) {
            $this->warn('Ação não permitida', $e->getMessage());
        } catch (\Throwable $e) {
            $this->warn('Não foi possível concluir a ação', UnexpectedError::message($e, ErrorCode::GeneralUnexpected, ['component' => static::class]), 'error');
        }
    }

    protected function openPending(string $action, array $ids, string $emptyMessage): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));

        if (!$ids) {
            $this->warn($emptyMessage);

            return;
        }

        $this->pendingAction = $action;
        $this->pendingIds    = $ids;
    }

    protected function actions(): ProjectValidationActions
    {
        return app(ProjectValidationActions::class);
    }

    protected function warn(string $title, string $html = '', string $icon = 'warning'): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => $icon, 'title' => $title, 'html' => $html, 'timer' => 3500]);
    }

    protected function success(string $title): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => $title, 'timer' => 2500]);
    }

    // ── Arquivos e Excel ────────────────────────────────────────────────────

    /** Baixa um arquivo da obra (só de obra visível nesta tela; arquivo de ADS tácita só para o superadm). */
    public function downloadFile($id)
    {
        $file = File::find((int) $id);

        if (!$file || !$this->listQuery(['filters' => [], 'search' => '', 'mass' => [], 'type' => ''])->reorder()->whereKey($file->note_id)->exists()) {
            $this->warn('ARQUIVO INEXISTENTE!', '', 'error');

            return;
        }

        $tacit = DB::table('adsforms_files as af')->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->where('af.file_id', $file->id)->where('a.tacit', true)->whereNotNull('a.work_report_id')->exists();

        if ($tacit && !auth()->user()->superadm) {
            $this->warn('Arquivo de ADS tácita', 'O download deste arquivo é bloqueado.');

            return;
        }

        $storage = app(FileStorageService::class);

        if (!$storage->exists($file)) {
            $this->warn('ARQUIVO INEXISTENTE!', '', 'error');

            return;
        }

        return $storage->download($file);
    }

    public function exportList(bool $onlySelected = false): void
    {
        $criteria = $this->criteria();

        if ($onlySelected && $this->selectedIds()) {
            $criteria['ids'] = $this->selectedIds();
        }

        ExportProjectValidationJob::dispatch($this->screenKind(), $this->profileKey(), $criteria, (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'html'     => 'O Excel está sendo gerado. <strong>Você será notificado quando o download estiver pronto.</strong>',
            'timer'    => 5000,
        ]);
    }

    // ── Render ──────────────────────────────────────────────────────────────

    /** Dados comuns da view: paginação, linhas prontas e ids de ADS tácita da página. */
    protected function screenData(): array
    {
        $perPage   = in_array((int) $this->perPage, static::$perPageSizes, true) ? (int) $this->perPage : 50;
        $lists     = $this->listQuery()->paginate($perPage);
        $presented = ProjectValidationRowPresenter::present($lists->items(), $this->screenKind());

        return [
            'lists'        => $lists,
            'rows'         => $presented['rows'],
            'tacitFileIds' => $presented['tacitFileIds'],
            'profile'      => $this->profile(),
            'routes'       => $this->profile()->routes(),
            'pendingNotes' => $this->pendingIds ? Note::whereIn('id', $this->pendingIds)->orderBy('note')->pluck('note')->all() : [],
            'hasCriteria'  => $this->hasCriteria(),
            'sizes'        => static::$perPageSizes,
        ];
    }
}
