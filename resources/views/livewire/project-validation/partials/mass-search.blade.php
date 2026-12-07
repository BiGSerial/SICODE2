{{-- Busca em massa (ops-modal, §11). Variáveis: $massId, $eyebrow. --}}
<div wire:ignore.self class="modal fade ops-modal" id="{{ $massId }}" tabindex="-1" aria-labelledby="{{ $massId }}Label" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <span class="modal-eyebrow">{{ $eyebrow }}</span>
                    <h5 class="modal-title" id="{{ $massId }}Label">Buscar em massa</h5>
                </div>
                <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="{{ $massId }}Text">Notas ou ordens</label>
                <textarea class="form-control" id="{{ $massId }}Text" rows="8" wire:model.defer="massText" placeholder="Cole um código por linha ou separe por espaço, vírgula ou ponto e vírgula."></textarea>
                <p class="ops-modal-note mt-2 mb-0">A busca compara o código inteiro (nota ou ordem).</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="applyMassSearch"><i class="ri-search-line" aria-hidden="true"></i> Aplicar busca</button>
            </div>
        </div>
    </div>
</div>
