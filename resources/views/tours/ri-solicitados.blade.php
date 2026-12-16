<x-tour.demo>
    <x-tour.scene title="RIs solicitados" sub="1 RI de exemplo" intro='Esta é a lista dos RIs que você pediu, com um de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota</th><th class="is-left">Destino</th><th>Situação</th><th class="is-left">Com quem</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><x-tour.demo-note /></td>
                        <td class="is-left">Desenho<span class="d-block"><x-ops.badge sm tone="teal" icon="ri-speed-line" label="Antecipado" data-tour="ri.antecipado" /></span></td>
                        <td><x-ops.badge tone="green" label="Entregue" /></td>
                        <td class="is-left" data-tour="ri.com-quem">Você<span class="ops-sub d-block">hoje</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="RI de exemplo" sub="Nota 0000000000 · Entregue por Bruno Exemplo" intro='Este é o RI que voltou para você. Nele você confere a entrega e decide se ela está certa.'>
        <div class="mp-panel-body">
            <div data-tour="demo.validar-entrega">
                <p class="mb-2"><strong>Você pediu:</strong> o croqui não mostra o poste novo.</p>
                <p class="mb-0"><strong>Bruno Exemplo entregou:</strong> croqui refeito com o poste novo.</p>
            </div>
            <div class="d-flex justify-content-end mt-3">
                <div class="d-flex flex-wrap gap-2" data-tour="demo.validar-acoes">
                    <button type="button" class="btn btn-outline-warning btn-dash"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver para correção</button>
                    <button type="button" class="btn btn-success btn-dash" data-tour-next><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Validar</button>
                </div>
            </div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="RI encerrado" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.validar-fim" title="RI validado e encerrado" text="Bruno Exemplo foi avisado." />
    </x-tour.scene>
</x-tour.demo>
