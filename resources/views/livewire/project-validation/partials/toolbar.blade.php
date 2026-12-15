{{-- Ferramentas comuns das telas da Validação de projetos: busca (simples e em massa), tipo Nota/OV, atalhos da tela (slot),
     "Limpar filtros", filtros na URL e chips. Variáveis: $hasCriteria, $multiSearch, $massId; `$extraView` (opcional) = atalhos/período da tela. --}}
<section class="ops-toolbar" aria-label="Filtros da lista">
    <div class="ops-toolbar-row">
        <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota ou ordem" label="Buscar nota ou ordem">
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#{{ $massId }}" title="Buscar várias notas ou ordens de uma vez" aria-label="Buscar várias notas de uma vez">
                <i class="ri-list-check-2" aria-hidden="true"></i>
            </button>
        </x-ops.search>

        <x-ops.segmented :name="$massId . 'Type'" label="Tipo de nota" wire:model.live="type" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

        @isset($extraView)
            @include($extraView)
        @endisset

        <span class="ops-toolbar-spacer"></span>

        @if ($hasCriteria)
            <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
        @endif
    </div>

    <div class="ops-toolbar-row">
        <span class="ops-toolbar-label">Filtros</span>
        <x-ops.filters :payload="$this->listFilterPayload()" />
    </div>

    @if ($this->hasListFilters() || $multiSearch)
        <div class="ops-toolbar-row">
            @if ($multiSearch)
                <div class="ops-chips" aria-label="Busca em massa">
                    <span class="ops-chip">
                        <span title="{{ implode(', ', $multiSearch) }}"><strong>Busca em massa:</strong> {{ count($multiSearch) }} {{ count($multiSearch) === 1 ? 'código' : 'códigos' }}</span>
                        <button type="button" class="btn-close" aria-label="Remover busca em massa" wire:click="clearMultiSearch"></button>
                    </span>
                </div>
            @endif
            <x-ops.chips :chips="$this->listFilterChips()" />
        </div>
    @endif
</section>
