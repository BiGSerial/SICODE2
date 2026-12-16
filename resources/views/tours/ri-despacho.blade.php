<x-tour.demo>
    <x-tour.scene title="RIs recebidos" sub="1 RI de exemplo" intro='Esta é a lista dos RIs que chegaram à sua atividade, com um de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota</th><th class="is-left">Pedido</th><th>Situação</th><th>Ações</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><x-tour.demo-note /></td>
                        <td class="is-left">Corrigir o croqui<span class="ops-sub d-block">Pedido por Ana Exemplo</span></td>
                        <td><x-ops.badge tone="amber" label="Aguardando despacho" /></td>
                        <td>
                            <div class="ops-actions" data-tour="ri.atribuir">
                                <x-ops.act primary class="btn-primary" icon="ri-user-add-line" label="Atribuir" data-tour-next />
                                <x-ops.act class="btn-outline-danger" icon="ri-close-circle-line" label="Cancelar" />
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Atribuir RI" sub="Nota 0000000000" intro='Esta é a janela de atribuição. Nela você escolhe quem vai resolver o RI.'>
        <div class="mp-panel-body">
            <div data-tour="demo.atribuir-form">
                <label class="form-label text-uppercase small fw-bold" for="tour-assign-user">Quem vai resolver</label>
                <select id="tour-assign-user" class="form-select"><option>Bruno Exemplo</option><option>Carla Exemplo</option></select>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next><i class="ri-user-add-line" aria-hidden="true"></i> Atribuir</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="RI atribuído" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.atribuir-fim" title="Na pilha do usuário" text="A pessoa escolhida foi avisada." />
    </x-tour.scene>
</x-tour.demo>
