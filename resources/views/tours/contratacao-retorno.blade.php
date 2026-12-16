<x-tour.demo>
    <x-tour.scene title="Aguardando retorno interno" sub="1 retorno de exemplo" intro='Esta é a lista das obras que a Contratação mandou para retorno interno, com uma de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota</th><th>Serviço</th><th>Situação</th><th>Ações</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><x-tour.demo-note /></td>
                        <td>Desenho</td>
                        <td><x-ops.badge tone="blue" label="Com o responsável" /></td>
                        <td>
                            <div class="ops-actions" data-tour="cri.acoes">
                                <x-ops.act primary class="btn-outline-primary" icon="ri-edit-2-line" label="Atualizar pedido" data-tour-next />
                                <x-ops.act class="btn-outline-danger" icon="ri-close-circle-line" label="Cancelar" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Complementar o pedido" sub="Nota 0000000000" intro='Esta é a janela de atualização. O que você escrever aqui se soma ao pedido original.'>
        <div class="mp-panel-body">
            <div data-tour="demo.cri-atualizar-form">
                <label class="form-label text-uppercase small fw-bold" for="tour-cri-texto">Texto</label>
                <textarea id="tour-cri-texto" class="form-control" rows="3">Incluir também o transformador novo.</textarea>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next>Confirmar</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Enviar para viabilidade" sub="Nota 0000000000 · retorno resolvido" intro='Esta é a janela de envio. Ela abre quando o retorno já foi resolvido e você marca a linha.'>
        <div class="mp-panel-body">
            <div class="row g-3" data-tour="demo.cri-viab-form">
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="tour-cri-emp">Empreiteira</label>
                    <select id="tour-cri-emp" class="form-select"><option>Empreiteira Exemplo</option></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="tour-cri-resp">Responsável</label>
                    <select id="tour-cri-resp" class="form-select"><option>Ana Exemplo</option><option>Bruno Exemplo</option></select>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para viabilidade</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Obra em viabilidade" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.cri-fim" title="Enviada para a viabilidade" text="A obra saiu da lista de espera." />
    </x-tour.scene>
</x-tour.demo>
