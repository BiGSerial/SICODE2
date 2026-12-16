<x-tour.demo>
    <x-tour.scene title="Ordens em acompanhamento" sub="1 Ordem de exemplo" intro='Esta é a lista das Ordens do Encerramento que dependem da sua atividade, com uma de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Ordem</th><th class="is-left">Município</th><th>Situação no Encerramento</th><th>Ações</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><span class="ops-note">000000000000</span></td>
                        <td class="is-left">Cidade Exemplo</td>
                        <td><x-ops.badge tone="muted" label="Não despachada" /></td>
                        <td><button type="button" class="btn btn-primary btn-sm ops-action" data-tour="enc.antecipar" data-tour-next><i class="ri-send-plane-line" aria-hidden="true"></i> Despachar</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Despachar para antecipar" sub="Ordem 000000000000" intro='Esta é a janela do despacho. Nela você diz quem vai resolver e o que precisa ser feito.'>
        <div class="mp-panel-body">
            <div class="row g-3" data-tour="demo.antecipar-form">
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="tour-ahead-company">Empresa</label>
                    <select id="tour-ahead-company" class="form-select"><option>Empresa Exemplo</option></select>
                </div>
                <div class="col-md-6">
                    <label class="form-label text-uppercase small fw-bold" for="tour-ahead-user">Quem vai resolver</label>
                    <select id="tour-ahead-user" class="form-select"><option>Bruno Exemplo</option><option>Carla Exemplo</option></select>
                </div>
                <div class="col-12">
                    <label class="form-label text-uppercase small fw-bold" for="tour-ahead-text">O que precisa ser resolvido</label>
                    <textarea id="tour-ahead-text" rows="3" class="form-control">Conferir a medição antes do encerramento.</textarea>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next><i class="ri-send-plane-line" aria-hidden="true"></i> Despachar</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Obra despachada" sub="Ordem 000000000000">
        <x-tour.done data-tour="demo.antecipar-fim" title="RI aberto para Bruno Exemplo" text="Aparece em Meus RIs, com o selo Antecipado para o Encerramento." />
    </x-tour.scene>
</x-tour.demo>
