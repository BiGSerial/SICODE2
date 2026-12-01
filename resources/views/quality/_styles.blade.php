{{-- Reaproveita o CSS `.closure-dash` do Encerramento. Estilos da Qualidade: resources/sass/quality/_quality.scss; JS: resources/js/quality. --}}
@include('livewire.closure._styles')
<div class="modal fade" id="quality-lightbox" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-dark text-white">
            <div class="modal-header border-0"><h6 class="modal-title" id="quality-lightbox-title"></h6><button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"></button></div>
            <div class="modal-body text-center p-2" id="quality-lightbox-body"></div>
        </div>
    </div>
</div>
