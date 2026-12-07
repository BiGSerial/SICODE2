<?php

namespace App\Http\Livewire\Responsible\ViabilityTracking;

use App\Helpers\TextFormatter;
use App\Http\Livewire\Concerns\WithListFilters;
use App\Models\{City, Company, File, Note, User, Viability};
use App\Services\Files\FileStorageService;
use App\Services\Viability\ViabilityTrackingProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\{DB, Gate};

/**
 * Base comum do Histórico e do "Em tratativa" de viabilidade (Responsável e Engenharia): perfil, filtros na URL
 * (`WithListFilters`), busca simples e em massa, escopo de visibilidade e download de arquivo.
 * Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. O que é de um perfil só vem de `ViabilityTrackingProfile`.
 */
trait WithViabilityTrackingFilters
{
    use TextFormatter;
    use WithListFilters;

    public $perPage = 50;

    public $search = '';

    public $advanceSearch = '';

    public $multinotas = [];

    /** Perfil da tela (`responsible` | `engineer`); o componente declara qual é. */
    abstract protected function trackingProfile(): string;

    /** Recorte de visibilidade do usuário, sem busca nem filtros (usado também para conferir download). */
    abstract protected function visibleViabilities(): Builder;

    public function canTracking(string $capability): bool
    {
        return ViabilityTrackingProfile::allows($this->trackingProfile(), $capability);
    }

    protected function authorizeTracking(): void
    {
        abort_unless(Gate::allows(ViabilityTrackingProfile::gate($this->trackingProfile())), 403);
    }

    protected function listFilterCacheScope(): string
    {
        return 'viability-tracking:' . ViabilityTrackingProfile::normalize($this->trackingProfile());
    }

    protected function listFilterDefinitions(): array
    {
        $all = [
            'company'     => ['label' => 'Empreiteira'],
            'responsible' => ['label' => 'Responsável'],
            'rubrica'     => ['label' => 'Rubrica'],
            'region'      => ['label' => 'Região'],
            'city'        => ['label' => 'Município', 'depends' => ['region']],
        ];

        $defs = [];

        foreach (ViabilityTrackingProfile::filterKeys($this->trackingProfile()) as $key) {
            $defs[$key] = $all[$key];
        }

        return $defs;
    }

    protected function listFilterOptions(): array
    {
        $options = [];

        foreach (array_keys($this->listFilterDefinitions()) as $key) {
            $options[$key] = match ($key) {
                'company' => $this->rememberFilterOptions('company', fn () => Company::query()
                    ->whereIn('id', Viability::query()->select('company_id')->whereNotNull('company_id')->distinct())
                    ->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all()),
                // Tela legada: usuários com `responsible`; somam-se os engenheiros que já aparecem em viabilidade.
                'responsible' => $this->rememberFilterOptions('responsible', fn () => User::query()
                    ->where(fn ($q) => $q->where('responsible', true)
                        ->orWhereIn('id', Viability::query()->select('engineer_id')->whereNotNull('engineer_id')->distinct()))
                    ->orderBy('name')->get(['id', 'name'])
                    ->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->all()),
                'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                    ->whereIn('id', Viability::query()->select('note_id')->whereNotNull('note_id'))
                    ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                    ->distinct()->orderBy('rubrica')->pluck('rubrica')
                    ->map(fn ($v) => ['v' => (string) $v, 'l' => (string) $v])->all()),
                'region' => $this->rememberFilterOptions('region', fn () => City::query()->whereNotNull('regiao')->distinct()->orderBy('regiao')->pluck('regiao')
                    ->map(fn ($v) => ['v' => (string) $v, 'l' => (string) $v])->all()),
                // Município = `cidade`, comparado com `notes.lexp` (mesma regra do filtro legado).
                'city' => $this->rememberFilterOptions('city', fn () => City::query()->whereNotNull('cidade')->select('cidade', 'regiao')->orderBy('cidade')->get()->unique('cidade')
                    ->map(fn ($c) => ['v' => (string) $c->cidade, 'l' => (string) $c->cidade, 'p' => ['region' => (string) $c->regiao]])->values()->all()),
                default => [],
            };
        }

        return $options;
    }

    /** Filtros marcados: Empreiteira/Responsável na viabilidade; Rubrica, Município e Região na nota. */
    protected function applyTrackingFilters(Builder $query): Builder
    {
        // `filterValues` só devolve chaves que o perfil declara (normalizeFilters descarta as outras).
        $company     = $this->filterValues('company');
        $responsible = $this->filterValues('responsible');
        $rubrica     = $this->filterValues('rubrica');
        $city        = $this->filterValues('city');
        $region      = $city ? [] : $this->filterValues('region');

        $query->when($company, fn ($q) => $q->whereIn('viabilities.company_id', $company))
            ->when($responsible, fn ($q) => $q->whereIn('viabilities.engineer_id', $responsible));

        if ($rubrica || $city || $region) {
            $query->whereHas('Note', fn ($note) => $note
                ->when($rubrica, fn ($q) => $q->whereIn('notes.rubrica', $rubrica))
                ->when($city, fn ($q) => $q->whereIn('notes.lexp', $city))
                ->when($region, fn ($q) => $q->whereHas('City', fn ($c) => $c->whereIn('regiao', $region))));
        }

        return $query;
    }

    /** Busca por nota ou ordem (código inteiro), simples ou em massa. */
    protected function applyTrackingSearch(Builder $query): Builder
    {
        $term = trim((string) $this->search);

        if ($term !== '') {
            $query->where(fn ($q) => $q->whereRelation('Note', 'note', $term)
                ->orWhereRelation('Note.Orders', 'ordem', $term));
        }

        if ($this->multinotas) {
            $values = array_values(array_map('trim', (array) $this->multinotas));

            $query->where(fn ($q) => $q->whereHas('Note', fn ($n) => $n->whereIn('note', $values))
                ->orWhereHas('Note.Orders', fn ($o) => $o->whereIn('ordem', $values)));
        }

        return $query;
    }

    public function buscarMultinotas(): void
    {
        if (!trim((string) $this->advanceSearch)) {
            return;
        }

        $this->search     = '';
        $this->multinotas = array_values($this->formatTextToArray($this->advanceSearch));
        $this->resetPage();

        if ($this->multinotas) {
            $this->advanceSearch = '';
            $this->dispatchBrowserEvent('hideModal');
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();

        if (trim((string) $this->search)) {
            $this->multinotas    = [];
            $this->advanceSearch = '';
        }
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array((int) $this->perPage, [25, 50, 100, 250, 500], true) ? (int) $this->perPage : 50;
        $this->resetPage();
    }

    protected function hasTrackingCriteria(): bool
    {
        return $this->hasListFilters() || trim((string) $this->search) !== '' || (bool) $this->multinotas;
    }

    /** Baixa um anexo da nota de uma viabilidade visível nesta tela (antes baixava qualquer arquivo pelo id). */
    public function downloadFile($id)
    {
        $this->authorizeTracking();

        $file = File::find($id);

        if (!$file || !$file->note_id || !$this->visibleViabilities()->where('viabilities.note_id', $file->note_id)->exists()) {
            return $this->missingFile();
        }

        $storage = app(FileStorageService::class);

        return $storage->exists($file) ? $storage->download($file) : $this->missingFile();
    }

    private function missingFile(): void
    {
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'error',
            'title'    => 'ARQUIVO INEXISTENTE!',
            'timer'    => 5000,
        ]);
    }

    /** Ids (chave => 0) dos arquivos de ADS tácita da página, em uma consulta (o seletor de arquivos não consulta por linha). */
    protected function tacitFileIdsFor($lists): array
    {
        $ids = collect($lists->items())
            ->flatMap(fn ($viability) => $viability->Note?->Files?->pluck('id') ?? [])
            ->unique()->values()->all();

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

    /** Relações que a linha usa, carregadas depois de paginar (consultas por linha ≈ 0). */
    protected function trackingRowRelations(): array
    {
        return [
            'Note:id,note,rubrica,lexp,nexp,type_note',
            'Note.Orders:id,note_id,ordem,statusSist',
            'Note.Files:id,note_id,service_id,file_name,ext,path',
            'Note.Files.service:uuid,service',
            'Note.Files.note:id,note',
            'Orders:id,note_id,ordem',
            'Company:id,name',
        ];
    }
}
