<?php

namespace App\Http\Livewire\Quality\Concerns;

use App\Enum\QualityStageType;
use App\Http\Livewire\Concerns\WithListFilters;
use App\Models\Company;
use App\Services\Quality\{QualityNoteFilters, QualityRoles};
use Illuminate\Support\Collection;

/**
 * Filtros das listas da Qualidade no padrão das listas operacionais (WithListFilters + <x-ops.filters>, na URL):
 * empresa, usuário e ciclo do processo + os filtros por dado da Nota (rubrica, status, região → regional → município).
 *
 * Cada lista escolhe quais usa em `qualityFilterKeys()`. `qualityInput()` devolve a seleção no formato que
 * `QualityNoteFilters::apply()` e `QualityBoard::listQuery()` já entendem (o mesmo que o despacho em massa recebe).
 */
trait WithQualityListFilters
{
    use WithListFilters;

    public string $search = '';

    public ?string $dtFrom = null;

    public ?string $dtTo = null;

    /** @return array<int, string> chaves de filtro desta lista, na ordem da tela */
    abstract protected function qualityFilterKeys(): array;

    protected function listFilterDefinitions(): array
    {
        $all = [
            'company'  => ['label' => 'Empresa'],
            'designer' => ['label' => 'Usuário'],
            'phase'    => ['label' => 'Ciclo'],
            'rubrica'  => ['label' => 'Rubrica'],
            'nstats'   => ['label' => 'Status da Nota'],
            'region'   => ['label' => 'Região'],
            'regional' => ['label' => 'Regional', 'depends' => ['region']],
            'city'     => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];

        return array_intersect_key($all, array_flip($this->qualityFilterKeys()));
    }

    protected function listFilterOptions(): array
    {
        $note    = fn () => app(QualityNoteFilters::class)->options();
        $options = [];

        foreach ($this->qualityFilterKeys() as $key) {
            $options[$key] = match ($key) {
                'company'  => $this->qualityCompanies()->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->values()->all(),
                'designer' => $this->qualityDesigners()->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->values()->all(),
                'phase'    => collect(QualityStageType::cases())->map(fn ($p) => ['v' => $p->value, 'l' => $p->label()])->all(),
                'rubrica', 'nstats' => $this->rememberFilterOptions($key, fn () => collect($note()[$key] ?? [])->map(fn ($v) => ['v' => (string) $v, 'l' => (string) $v])->all()),
                'region'   => $this->rememberFilterOptions($key, fn () => collect($note()['region'] ?? [])->map(fn ($v) => ['v' => (string) $v, 'l' => (string) $v])->all()),
                'regional' => $this->rememberFilterOptions($key, fn () => collect($note()['regional'] ?? [])->map(fn ($r) => ['v' => $r['name'], 'l' => $r['name'], 'p' => ['region' => (string) ($r['regions'][0] ?? '')]])->all()),
                'city'     => $this->rememberFilterOptions($key, fn () => collect($note()['city'] ?? [])->map(fn ($c) => ['v' => $c['id'], 'l' => (string) $c['name'], 'p' => ['region' => $c['regiao'], 'regional' => $c['regional']]])->all()),
                default    => [],
            };
        }

        return $options;
    }

    /** Empresas que o usuário enxerga na Qualidade. */
    protected function qualityCompanies(): Collection
    {
        $roles = app(QualityRoles::class);
        $user  = auth()->user();

        return Company::query()->when(!$roles->seesAllCompanies($user), fn ($q) => $q->whereIn('id', $roles->companyIds($user)))->orderBy('name')->get(['id', 'name']);
    }

    /** Usuários para filtrar (sobrescreva nas listas que filtram por usuário). */
    protected function qualityDesigners(): Collection
    {
        return collect();
    }

    /** Escopo do cache: as opções de empresa/usuário dependem de quem vê. */
    protected function listFilterCacheScope(): string
    {
        return static::class;
    }

    /** Seleção no formato de entrada de QualityNoteFilters/QualityBoard (arrays por parâmetro). */
    public function qualityInput(): array
    {
        return array_filter([
            'q'           => trim($this->search),
            'company_id'  => $this->filterValues('company'),
            'designer_id' => $this->filterValues('designer'),
            'phase'       => $this->filterValues('phase'),
            'rubrica'     => $this->filterValues('rubrica'),
            'nstats'      => $this->filterValues('nstats'),
            'region'      => $this->filterValues('region'),
            'regional'    => $this->filterValues('regional'),
            'city'        => $this->filterValues('city'),
            'dt_from'     => $this->dtFrom ?: null,
            'dt_to'       => $this->dtTo ?: null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    public function hasCriteria(): bool
    {
        return $this->hasListFilters() || trim($this->search) !== '' || $this->dtFrom || $this->dtTo;
    }

    public function clearAllCriteria(): void
    {
        $this->reset(['search', 'dtFrom', 'dtTo']);
        $this->clearListFilters();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingDtFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDtTo(): void
    {
        $this->resetPage();
    }

    /** Parâmetros de URL comuns (alias curtos em português). */
    protected function qualityQueryString(): array
    {
        return [
            'search'  => ['except' => '', 'as' => 'busca'],
            'dtFrom'  => ['except' => null, 'as' => 'de'],
            'dtTo'    => ['except' => null, 'as' => 'ate'],
            'filters' => ['except' => [], 'as' => 'f'],
        ];
    }
}
