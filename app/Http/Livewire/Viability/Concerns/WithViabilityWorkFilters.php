<?php

namespace App\Http\Livewire\Viability\Concerns;

use App\Http\Livewire\Concerns\{WithListFilters, WithLocationFilterOptions};
use App\Models\{Company, Note, User, Viability};

/**
 * Filtros das telas internas de viabilidade (Responsável e Engenharia) sobre o `WithListFilters` (na URL, uma chamada só).
 * Quais filtros cada tela/perfil mostra vem de `viabilityFilterKeys()` (decidido por `ViabilityWorkProfile`): um filtro
 * fora da lista nem aparece nem é aceito (`normalizeFilters` descarta a chave desconhecida).
 */
trait WithViabilityWorkFilters
{
    use WithListFilters;
    use WithLocationFilterOptions;

    /** @return array<int, string> */
    abstract protected function viabilityFilterKeys(): array;

    protected function listFilterDefinitions(): array
    {
        $all = [
            'company'     => ['label' => 'Empreiteira'],
            'responsible' => ['label' => 'Responsável'],
            'rubrica'     => ['label' => 'Rubrica'],
            'region'      => ['label' => 'Região'],
            'regional'    => ['label' => 'Regional', 'depends' => ['region']],
            'city'        => ['label' => 'Município', 'depends' => ['region', 'regional']],
        ];

        $defs = [];

        foreach ($all as $key => $def) {
            if (in_array($key, $this->viabilityFilterKeys(), true)) {
                $defs[$key] = $def;
            }
        }

        return $defs;
    }

    protected function listFilterOptions(): array
    {
        $keys    = array_keys($this->listFilterDefinitions());
        $options = [];

        if (in_array('company', $keys, true)) {
            $options['company'] = $this->rememberFilterOptions('company', fn () => Company::query()
                ->whereIn('id', Viability::query()->select('company_id')->whereNotNull('company_id')->distinct())
                ->orderBy('name')->get(['id', 'name'])
                ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])->all());
        }

        if (in_array('responsible', $keys, true)) {
            // Mesma lista do filtro antigo: usuários marcados como Responsável.
            $options['responsible'] = $this->rememberFilterOptions('responsible', fn () => User::query()
                ->where('responsible', true)->orderBy('name')->get(['id', 'name'])
                ->map(fn ($u) => ['v' => (string) $u->id, 'l' => (string) $u->name])->all());
        }

        if (in_array('rubrica', $keys, true)) {
            $options['rubrica'] = $this->rememberFilterOptions('rubrica', fn () => Note::query()
                ->whereNotNull('rubrica')->where('rubrica', '!=', '')
                ->distinct()->orderBy('rubrica')->pluck('rubrica')
                ->map(fn ($r) => ['v' => (string) $r, 'l' => (string) $r])->all());
        }

        if (array_intersect(['region', 'regional', 'city'], $keys)) {
            $options += array_intersect_key($this->locationFilterOptions(), array_flip($keys));
        }

        return $options;
    }
}
