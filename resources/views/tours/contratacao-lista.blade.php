<x-tour.demo>
    <x-tour.scene title="Lista de contratação" sub="1 obra de exemplo" intro='Esta é a lista das obras liberadas para contratar, com uma de exemplo já marcada.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th data-tour="contr.marcar"><input class="form-check-input" type="checkbox" checked aria-label="Marcar todas (exemplo)"></th><th class="is-left">Nota/OV</th><th class="is-left">Município</th><th>Prazo restante</th></tr></thead>
                <tbody>
                    <tr>
                        <td><input class="form-check-input" type="checkbox" checked aria-label="Marcar a obra (exemplo)"></td>
                        <td class="is-left"><span class="ops-note">0000000000</span><span class="ops-sub d-block">Obra de exemplo</span></td>
                        <td class="is-left">Cidade Exemplo</td>
                        <td><x-ops.badge tone="green" label="20 dias" /></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mp-panel-body d-flex flex-wrap gap-2 justify-content-end" data-tour="demo.contr-barra">
            <button type="button" class="btn btn-outline-primary btn-sm btn-dash"><i class="ri-send-plane-line" aria-hidden="true"></i> Enviar para viabilidade</button>
            <button type="button" class="btn btn-primary btn-sm btn-dash" data-tour-next><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Retorno interno</button>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Retorno interno" sub="Nota 0000000000" intro='Esta é a janela do retorno interno. Nela você diz quem resolve e o que precisa ser corrigido.'>
        <div class="mp-panel-body">
            <div class="row g-3" data-tour="demo.contr-ri-form">
                <div class="col-md-4">
                    <label class="form-label text-uppercase small fw-bold" for="tour-contr-serv">Serviço que resolve</label>
                    <select id="tour-contr-serv" class="form-select"><option>Desenho</option><option>Levantamento</option></select>
                </div>
                <div class="col-md-8">
                    <label class="form-label text-uppercase small fw-bold" for="tour-contr-cat">Categoria</label>
                    <select id="tour-contr-cat" class="form-select"><option>Projeto incompleto</option><option>Material divergente</option></select>
                </div>
                <div class="col-12">
                    <label class="form-label text-uppercase small fw-bold" for="tour-contr-msg">Mensagem</label>
                    <textarea id="tour-contr-msg" class="form-control" rows="3">Falta o croqui da rede no projeto.</textarea>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Enviar para retorno interno</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Retorno interno aberto" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.contr-fim" title="Com quem resolve" text="O pedido vai para quem fez a última atividade da obra ou, se não houver, para a fila do despacho." />
    </x-tour.scene>
</x-tour.demo>
