{{-- Ferramentas das listas "Avaliação de justificativas" e "Retorno interno" (Responsável e Engenharia): busca com debounce,
     busca em massa (modal ops-modal), filtros do WithListFilters na URL e chips. Variáveis: $hasCriteria, $modalId. --}}
<section class="ops-toolbar" aria-label="Filtros da lista">
    <div class="ops-toolbar-row">
        <x-ops.search wire:model.debounce.500ms="search" placeholder="Nota/OV ou ordem…" label="Buscar por nota ou ordem">
            <button class="btn btn-outline-secondary btn-sm" type="button" data-bs-toggle="modal" data-bs-target="#{{ $modalId }}"
                title="Buscar vários registros de uma vez" aria-label="Buscar vários registros">
                <i class="ri-file-copy-line" aria-hidden="true"></i>
            </button>
        </x-ops.search>

        <span class="ops-toolbar-spacer"></span>

        @if ($hasCriteria)
            <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar filtros</button>
        @endif
    </div>

    <div class="ops-toolbar-row">
        <span class="ops-toolbar-label">Filtros</span>
        <x-ops.filters :payload="$this->listFilterPayload()" />
    </div>

    @if ($this->hasListFilters())
        <div class="ops-toolbar-row">
            <x-ops.chips :chips="$this->listFilterChips()" />
        </div>
    @endif
</section>

<div class="modal fade ops-modal" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Title" aria-hidden="true" wire:ignore.self>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content closure-dash ops-list">
            <div class="modal-header">
                <div>
                    <span class="modal-eyebrow">Busca em massa</span>
                    <h5 class="modal-title" id="{{ $modalId }}Title">Buscar vários registros</h5>
                </div>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="ops-modal-note">Cole uma Nota/OV ou ordem por linha, ou separe por vírgula, ponto e vírgula ou espaço. Com vários números, a busca é pelo número exato.</p>
                <label for="{{ $modalId }}Text" class="form-label text-uppercase">Notas/OVs ou ordens</label>
                <textarea id="{{ $modalId }}Text" class="form-control" rows="8" wire:model.defer="multiSearch"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click.prevent="applyMultiSearch" data-bs-dismiss="modal"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
            </div>
        </div>
    </div>
</div>
