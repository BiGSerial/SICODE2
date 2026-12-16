<x-tour.demo>
    <x-tour.scene title="Sua lista" sub="1 obra de exemplo" intro='Esta é a sua lista de obras, com uma de exemplo. O RI é aberto a partir da linha da obra.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota</th><th class="is-left">Município</th><th>Situação</th><th>Ações</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><span class="ops-note">0000000000</span></td>
                        <td class="is-left">Cidade Exemplo</td>
                        <td><x-ops.badge tone="blue" label="Em andamento" /></td>
                        <td><div class="ops-actions"><x-ops.act primary class="btn-outline-warning" icon="ri-arrow-go-back-line" label="Abrir RI" data-tour="ri.abrir" data-tour-next /></div></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Abrir RI" sub="Nota 0000000000" intro='Esta é a janela do pedido. Nela você diz para quem vai o RI e o que precisa ser corrigido.'>
        <div class="mp-panel-body">
            <div data-tour="demo.abrir-form">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label text-uppercase small fw-bold" for="tour-open-service">Devolver para</label>
                        <select id="tour-open-service" class="form-select"><option>Desenho</option><option>Levantamento</option></select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-uppercase small fw-bold" for="tour-open-category">Categoria</label>
                        <select id="tour-open-category" class="form-select"><option>Categoria de exemplo</option><option>Outra categoria</option></select>
                    </div>
                    <div class="col-12">
                        <label class="form-label text-uppercase small fw-bold" for="tour-open-text">O que precisa ser corrigido</label>
                        <textarea id="tour-open-text" rows="3" class="form-control">O croqui não mostra o poste novo.</textarea>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next><i class="ri-send-plane-line" aria-hidden="true"></i> Abrir RI</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="RI aberto" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.abrir-fim" title="RI enviado" text="A sua atividade fica pausada até a entrega." />
    </x-tour.scene>
</x-tour.demo>
