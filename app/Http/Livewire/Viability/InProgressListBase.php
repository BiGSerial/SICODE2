<?php

namespace App\Http\Livewire\Viability;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Viability\Concerns\WithViabilityWorkFilters;
use App\Jobs\Viability\ExportViabilityInProgressJob;
use App\Models\{File, Viability};
use App\Services\Files\FileStorageService;
use App\Services\PartnerAccess\PartnerAccessGate;
use App\Services\Viability\{ViabilityWorkProfile, ViabilityWorkQuery};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{Crypt, DB, Gate};
use Livewire\{Component, WithPagination};
use ZipArchive;

/**
 * "Em viabilidade" (Responsável e Engenharia): viabilidades enviadas à parceira e ainda em execução.
 * Lista de controle (docs/PADRAO_LISTAS_OPERACIONAIS.md §10). Um componente por perfil (`Responsible\ViabList`,
 * `Engineers\ViabList`) só diz o perfil e a view; o que cada perfil pode ver/fazer vem de `ViabilityWorkProfile`.
 * Consulta única (tela e Excel) em `ViabilityWorkQuery::inProgress`.
 */
abstract class InProgressListBase extends Component
{
    use TextFormatter;
    use WithPagination;
    use WithViabilityWorkFilters;

    /** Perfil da tela; o padrão é o mais restrito (Responsável). */
    public const PROFILE = ViabilityWorkProfile::RESPONSIBLE;

    /** Até quantos dias depois do envio o prazo da viabilidade ainda pode ser estendido (regra da tela antiga). */
    public const ADD_TIME_UNTIL_DAYS = 21;

    protected $paginationTheme = 'bootstrap';

    public $perPage = 50;

    public $search = '';

    public $advanceSearch = '';

    public $multiSearch = [];

    public $files_selected = [];

    protected $queryString = [
        'search'  => ['except' => '', 'as' => 'buscar'],
        'page'    => ['except' => 1, 'as' => 'p'],
        'perPage' => ['except' => 50, 'as' => 'pp'],
        'filters' => ['except' => [], 'as' => 'f'],
    ];

    protected $listeners = [
        'refresh_list' => '$refresh',
    ];

    abstract protected function viewName(): string;

    public function profile(): string
    {
        return ViabilityWorkProfile::normalize(static::PROFILE);
    }

    protected function viabilityFilterKeys(): array
    {
        return ViabilityWorkProfile::inProgressFilterKeys($this->profile());
    }

    public function mount(): void
    {
        abort_unless(Gate::allows(ViabilityWorkProfile::gate($this->profile())), 403);

        $this->filters = $this->normalizeFilters($this->filters);
        $this->perPage = $this->sanePerPage($this->perPage);
    }

    // ---------- Capacidades (servidor) ----------

    /** Coluna "Responsável" (engenheiro da viabilidade): só na Engenharia. */
    public function showsResponsible(): bool
    {
        return ViabilityWorkProfile::showsResponsibleColumn($this->profile());
    }

    /**
     * "Ver detalhes" abre o modal da parceira (`partner.actions.responserviab`), que exige a permissão `viability.respond`
     * do portal e o escopo da empresa do usuário. Só mostra a ação a quem o modal de fato atende.
     */
    public function canOpenDetails(): bool
    {
        return PartnerAccessGate::allows(auth()->user(), 'viability.respond');
    }

    /** "Adicionar prazo" vale enquanto a viabilidade está aberta e foi enviada há até 21 dias (regra da tela antiga). */
    public function canAddTime(Viability $viability): bool
    {
        return !$viability->completed && $viability->sended_at && (int) $viability->sended_at->diffInDays(now(), true) <= self::ADD_TIME_UNTIL_DAYS;
    }

    // ---------- Estado da tela ----------

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        if (trim((string) $this->search) !== '') {
            $this->multiSearch   = [];
            $this->advanceSearch = '';
        }
    }

    public function updatedPerPage(): void
    {
        $this->perPage = $this->sanePerPage($this->perPage);
        $this->resetPage();
    }

    private function sanePerPage($value): int
    {
        return in_array((int) $value, [25, 50, 100, 250, 500], true) ? (int) $value : 50;
    }

    public function buscarMulti(): void
    {
        $values = array_values(array_unique(array_map('trim', $this->formatTextToArray((string) $this->advanceSearch))));

        if ($values) {
            $this->multiSearch   = $values;
            $this->search        = '';
            $this->advanceSearch = '';
            $this->resetPage();
            $this->dispatchBrowserEvent('hideModal');
        }
    }

    public function clearMultiSearch(): void
    {
        $this->multiSearch = [];
        $this->resetPage();
    }

    public function clearAllCriteria(): void
    {
        $this->search        = '';
        $this->multiSearch   = [];
        $this->advanceSearch = '';
        $this->clearListFilters();
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '' || $this->multiSearch !== [];
    }

    // ---------- Consulta ----------

    /** Critérios da tela, os mesmos que vão para o Job do Excel. */
    protected function criteria(): array
    {
        return [
            'search'  => (string) $this->search,
            'multi'   => array_values((array) $this->multiSearch),
            'filters' => $this->filters,
        ];
    }

    protected function listQuery(): Builder
    {
        return app(ViabilityWorkQuery::class)->inProgress(auth()->user(), $this->profile(), $this->criteria());
    }

    /** Compatível com o nome antigo (`$this->lists`). */
    public function getListsProperty(): Builder
    {
        return $this->listQuery();
    }

    // ---------- Ações ----------

    public function export_excel(): void
    {
        ExportViabilityInProgressJob::dispatch(['profile' => $this->profile()] + $this->criteria(), (string) auth()->id());

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Exportação iniciada',
            'text'     => 'Você receberá uma notificação quando o Excel estiver pronto.',
            'timer'    => 5000,
        ]);
    }

    /** Liga/desliga "em atividade" das viabilidades da nota, só das que estão nesta lista (escopo do usuário). */
    public function putInActvity($id): void
    {
        if (!$id) {
            return;
        }

        $this->listQuery()->where('viabilities.note_id', $id)->get()
            ->each(fn (Viability $viab) => $viab->update(['inActivity' => !$viab->inActivity]));
    }

    public function checkInActivity($item): bool
    {
        return (bool) ($item->inActivity ?? false);
    }

    public function downloadFile($id)
    {
        if ($file = File::find($id)) {
            $storage = app(FileStorageService::class);

            if ($storage->exists($file)) {
                return $storage->download($file);
            }

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'ARQUIVO INEXISTENTE!',
                'timer'    => 5000,
            ]);
        }
    }

    public function openForms($id)
    {
        if ($id) {
            return redirect()->route('forms.viability', ['id' => Crypt::encrypt($id)]);
        }
    }

    public function downloadZip()
    {
        if (!count($this->files_selected)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Nenhum Arquivo foi selecionado para Download',
                'timer'    => 5000,
            ]);

            return;
        }

        $files = File::find($this->files_selected);

        if (!$files || $files->isEmpty()) {
            return;
        }

        $zipFile = 'Arquivos-Lote-' . hash('crc32', time()) . '.zip';
        $zip     = new ZipArchive();
        $zip->open($zipFile, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $storage    = app(FileStorageService::class);
        $tempCopies = [];

        foreach ($files as $file) {
            $tempCopy = $storage->temporaryLocalCopy($file);

            if (!$tempCopy) {
                continue;
            }

            if (!$storage->matchesStoredChecksum($file, $tempCopy)) {
                $zip->close();

                foreach (array_merge($tempCopies, [$tempCopy]) as $copy) {
                    if (is_file($copy)) {
                        @unlink($copy);
                    }
                }

                if (file_exists($zipFile)) {
                    @unlink($zipFile);
                }

                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'error',
                    'title'    => 'Checksum divergente!',
                    'html'     => 'O arquivo ' . e($file->original_name ?: $file->file_name) . ' não confere com o hash gravado no servidor.',
                    'timer'    => 5000,
                ]);

                return;
            }

            $zip->addFile($tempCopy, FileStorageService::safeDownloadName($file->display_name));
            $tempCopies[] = $tempCopy;
        }

        $zip->close();

        foreach ($tempCopies as $tempCopy) {
            if (is_file($tempCopy)) {
                @unlink($tempCopy);
            }
        }

        $this->files_selected = [];

        return response()->download($zipFile)->deleteFileAfterSend(true);
    }

    // ---------- Render ----------

    /** Ids (chave => 0) dos anexos de ADS tácita da página, numa consulta só (o seletor de arquivos não consulta por linha). */
    private function tacitFileIdsFor($lists): array
    {
        $ids = collect($lists->items())->flatMap(fn ($v) => $v->Note?->Files?->pluck('id') ?? [])->unique()->values()->all();

        if ($ids === []) {
            return [];
        }

        return DB::table('adsforms_files as af')
            ->join('adsforms as a', 'a.id', '=', 'af.adsform_id')
            ->whereIn('af.file_id', $ids)
            ->where('a.tacit', true)
            ->whereNotNull('a.work_report_id')
            ->pluck('af.file_id')
            ->flip()
            ->all();
    }

    public function render()
    {
        $with = [
            'Note:id,note,rubrica,lexp,nexp,type_note,mesalization,dt_vencimento,days_left',
            'Note.City:rdMunicipio,regiao',
            'Note.Orders:id,note_id,ordem,statusSist',
            'Note.Files:id,note_id,service_id,file_name,ext,path',
            'Note.Files.service:uuid,service',
            'Note.Files.note:id,note',
            'Orders:orders.id,orders.note_id,orders.ordem',
            'Company:id,name',
        ];

        if ($this->showsResponsible()) {
            $with[] = 'Engineer:id,name,email';
        }

        $lists = $this->listQuery()->with($with)->paginate($this->perPage);

        return view($this->viewName(), [
            'lists'        => $lists,
            'tacitFileIds' => $this->tacitFileIdsFor($lists),
            'hasCriteria'  => $this->hasCriteria(),
            'profileArea'  => ViabilityWorkProfile::area($this->profile()),
        ]);
    }
}
