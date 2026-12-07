{{-- Busca por várias notas ou ordens (cola direto do Excel), no padrão ops-modal. Variável: $modalId. --}}
<div wire:ignore.self class="modal fade ops-modal" id="{{ $modalId }}" tabindex="-1" aria-labelledby="{{ $modalId }}Title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content closure-dash ops-list">
            <div class="modal-header">
                <div>
                    <span class="modal-eyebrow">Busca em massa</span>
                    <h5 class="modal-title" id="{{ $modalId }}Title">Várias notas ou ordens</h5>
                </div>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <p class="ops-modal-note">Informe um valor por linha, ou separe por vírgula ou ponto e vírgula. Colar direto do Excel também funciona.</p>
                <label class="form-label fw-semibold text-uppercase small" for="{{ $modalId }}Text">Notas ou ordens</label>
                <textarea class="form-control" id="{{ $modalId }}Text" rows="10" wire:model.defer="advanceSearch"></textarea>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="buscarMultinotas"><i class="ri-search-line" aria-hidden="true"></i> Buscar</button>
            </div>
        </div>
    </div>
</div>
