<?php

namespace App\Http\Livewire\Dispatchs\Supervision\Concerns;

use App\Http\Livewire\Concerns\WithNoteListFilters;
use App\Http\Livewire\Services\Concerns\BuildsLegalNoteTags;
use App\Models\{City, Note};
use Illuminate\Support\Facades\Cache;

/**
 * Peças comuns das listas de Despacho da Fiscalização (`Main` e `PartnerMain`) no padrão de listas operacionais
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md): filtros da tela (Rubrica, Região, Regional, Município) e a tradução deles
 * para o formato que `SupervisionDispatchListQuery` já lê (`filter['rubrica']`, `filter['city']`), sem `$_SESSION`.
 */
trait HasSupervisionList
{
    use WithNoteListFilters;
    use \App\Http\Livewire\Concerns\WithRowStateShortcuts;
    use BuildsLegalNoteTags;

    protected function listFilterDefinitions(): array
    {
        return [
            'rubrica'  => ['label' => 'Rubrica'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'rubrica' => $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all()),
        ] + $this->locationFilterOptions();
    }

    /** As opções não dependem da atividade nem da parceira: a lista operacional e a da parceira dividem o cache. */
    protected function listFilterCacheScope(): string
    {
        return 'supervision-dispatch';
    }

    /**
     * Filtros da tela no formato da consulta (`SupervisionDispatchListQuery` / `ExportSupervisionList`):
     * `rubrica` => [..], `city` => [códigos rdMunicipio]. Região/Regional/Município viram a lista de municípios.
     */
    protected function listQueryFilter(): array
    {
        $filter  = [];
        $rubrica = $this->filterValues('rubrica');

        if ($rubrica) {
            $filter['rubrica'] = $rubrica;
        }

        $codes = $this->locationCityCodes();

        if ($codes !== null) {
            $filter['city'] = $codes;
        }

        return $filter;
    }

    /** Códigos `rdMunicipio` dos filtros de localidade; `null` quando nenhum está marcado. */
    protected function locationCityCodes(): ?array
    {
        $region   = $this->filterValues('region');
        $regional = $this->filterValues('regional');
        $city     = $this->filterValues('city');

        if (!$region && !$regional && !$city) {
            return null;
        }

        return City::query()
            ->when($region, fn ($q) => $q->whereIn('regiao', $region))
            ->when($regional, fn ($q) => $q->whereIn('baseConstrucao', $regional))
            ->when($city, fn ($q) => $q->whereIn('rdMunicipio', $city))
            ->pluck('rdMunicipio')->filter()->unique()->values()->all();
    }

    /** "Limpar tudo": filtros, busca (simples e em massa), tipo, atalhos e "buscar em qualquer status". */
    public function clearAllCriteria(): void
    {
        $this->filters             = [];
        $this->search              = '';
        $this->multiSearch         = [];
        $this->advanceSearch       = '';
        $this->not_assigned        = false;
        $this->filter_d5           = false;
        $this->typeNote            = '';
        $this->bulkSearchAnyStatus = false;

        // Lista com vencimento (`WithDueWindow`): atalhos de prazo e ordenação também.
        if (property_exists($this, 'prazos')) {
            $this->prazos  = [];
            $this->sortDue = '';
        }

        if (property_exists($this, 'sapPending')) {
            $this->sapPending = false;
        }

        $this->afterListFiltersChanged();
    }

    /**
     * Relações que a linha lê e a consulta da lista não traz (evita uma consulta por linha). Chamar logo após paginar.
     *
     * @param \Illuminate\Database\Eloquent\Collection<int, Note> $notes
     */
    protected function preloadRowRelations($notes): void
    {
        $notes->loadMissing(['Adsform', 'Partials.Orders', 'WorkForms.Note:id,type_note']);
    }

    /**
     * Linhas cuja `WorkForm` não foi definida pelo componente (D5 passiva, busca em qualquer status) a carregam preguiçosamente
     * no avaliador e na linha; aqui ela vem de uma vez só para a página. Chamar depois de definir as relações das linhas.
     */
    protected function preloadLazyWorkForms($notes): void
    {
        $lazy = $notes->filter(fn (Note $note) => !$note->relationLoaded('WorkForm'));

        if ($lazy->isNotEmpty()) {
            (new \Illuminate\Database\Eloquent\Collection($lazy->all()))->load(['WorkForm.Orders:id,ordem', 'WorkForm.Adsform', 'WorkForm.Note:id,type_note']);
        }
    }

    /** @var array<int, int>|null Empresas visíveis do usuário (a regra faz 3 consultas; a lista a lia por linha). */
    private ?array $visibleCompanyIdsMemo = null;

    /** @return array<int, int> */
    protected function visibleCompanyIds(): array
    {
        return $this->visibleCompanyIdsMemo ??= array_map('intval', \App\Support\SicodeRules::visibleCompanyIdsFor(Auth()->User()));
    }

    /** Data da última atualização vinda do SAP (cabeçalho): cache curto, não muda a cada render. */
    protected function lastSapUpdate()
    {
        return Cache::remember('supervision-dispatch:last-status-at', 60, fn () => optional(Note::orderByDesc('dt_status')->first())->dt_status);
    }

    // ---------- Atalhos "SAP pendente" e "Não atribuídos" pela cor da linha (WithRowStateShortcuts) ----------

    /** Monta as linhas como a página (relações + contexto da linha: informe, Parcial ou D5). */
    abstract protected function prepareSupervisionRows(\Illuminate\Database\Eloquent\Collection $notes): \Illuminate\Support\Collection;

    protected function shortcutRecorte(): \Illuminate\Database\Eloquent\Builder
    {
        return $this->listQuery(false);
    }

    protected function evaluateShortcutRows(\Illuminate\Database\Eloquent\Builder $recorte): array
    {
        $index = [];

        foreach ((clone $recorte)->get()->chunk(200) as $chunk) {
            $notes = new \Illuminate\Database\Eloquent\Collection($chunk->values()->all());
            $this->preloadRowRelations($notes);

            foreach ($this->prepareSupervisionRows($notes) as $row) {
                $index[$this->rowDispatchState($row)['key']] = [
                    'note' => (int) $row->id,
                    'wr'   => (int) ($row->operational_work_report_id ?? 0),
                    'pt'   => (int) ($row->row_partial_id ?? 0),
                    'd5'   => (int) ($row->passive_d5_id ?? 0),
                ] + $this->shortcutEntryFor($row);
            }
        }

        return $index;
    }

    /** Uma linha por informe, Parcial ou D5 passiva: restringe pela identidade da linha em `dispatch_rows`. */
    protected function restrictToShortcutRows(\Illuminate\Database\Eloquent\Builder $query, array $entries): \Illuminate\Database\Eloquent\Builder
    {
        $ids            = fn (string $k) => array_values(array_unique(array_filter(array_column($entries, $k))));
        [$wr, $pt, $d5] = [$ids('wr'), $ids('pt'), $ids('d5')];

        if ($wr === [] && $pt === [] && $d5 === []) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(fn ($q) => $q
            ->when($wr, fn ($w) => $w->orWhereIn('dispatch_rows.work_report_id', $wr))
            ->when($pt, fn ($w) => $w->orWhereIn('dispatch_rows.partial_id', $pt))
            ->when($d5, fn ($w) => $w->orWhereIn('dispatch_rows.passive_d5_id', $d5)));
    }

    /** Cor da linha como o apresentador pinta; "SAP pendente" = vermelha do avaliador (fiscalização concluída e o SAP sem refletir). */
    protected function shortcutEntryFor(Note $row): array
    {
        $state = $this->rowDispatchState($row);

        return [
            'state' => \App\Services\Supervision\SupervisionListRowPresenter::stateFor($state['stack'], $state['eval']),
            'sap'   => !$state['stack'] && (int) $state['eval']['block'] === \App\Services\Supervision\BlockEvaluator::HOLD_RED,
        ];
    }

    protected function applySapPending(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $this->restrictToShortcutRows($query, array_filter($this->rowStateIndex(), fn ($e) => $e['sap']));
    }

    /** Parâmetros do Excel com atalho ligado e sem seleção manual: as linhas que a tela mostra. */
    protected function shortcutExportSelection(): array
    {
        $entries = $this->hasRowStateShortcut() ? $this->shortcutEntries() : null;

        if ($entries === null) {
            return [];
        }

        return [
            'not_assigned'             => false,
            'shortcut_empty'           => $entries === [],
            'selected_work_report_ids' => array_values(array_unique(array_filter(array_column($entries, 'wr')))),
            'selected_partial_ids'     => array_values(array_unique(array_filter(array_column($entries, 'pt')))),
            'selected_five_note_ids'   => array_values(array_unique(array_filter(array_column($entries, 'd5')))),
        ];
    }
}
