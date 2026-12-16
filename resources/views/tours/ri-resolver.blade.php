<x-tour.demo>
    <x-tour.scene title="Meus RIs" sub="1 RI de exemplo" intro='Esta é a lista dos RIs que estão com você, com um de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota</th><th class="is-left">Pedido</th><th>Prazo</th><th>Ações</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><x-tour.demo-note /></td>
                        <td class="is-left">Corrigir o croqui<span class="ops-sub d-block">Pedido por Ana Exemplo</span></td>
                        <td><x-ops.date :date="today()->addDays(2)" due /></td>
                        <td><div class="ops-actions" data-tour="ri.acoes"><x-ops.act primary class="btn-primary" icon="ri-play-line" label="Iniciar" data-tour-next /></div></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Resolução" sub="Nota 0000000000 · Corrigir o croqui" intro='Esta é a tela de resolução. Nela você registra o que foi feito e entrega o RI.'>
        <div class="mp-panel-body">
            <div class="row g-3" data-tour="demo.resolver-form">
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="tour-solve-conclusion">Conclusão</label>
                    <select id="tour-solve-conclusion" class="form-select"><x-conclusion-options list="retorno_interno" /></select>
                </div>
                <div class="col-12">
                    <label class="form-label text-uppercase small fw-bold" for="tour-solve-text">O que foi feito</label>
                    <textarea id="tour-solve-text" rows="3" class="form-control">Croqui refeito com o poste novo.</textarea>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour="demo.resolver-encerrar" data-tour-next><i class="ri-check-double-line" aria-hidden="true"></i> Encerrar e entregar</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="RI entregue" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.resolver-fim" title="Entregue para validação" text="Ana Exemplo foi avisada para conferir." />
    </x-tour.scene>
</x-tour.demo>
