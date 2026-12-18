<x-tour.demo>
    <x-tour.scene title="Carta de pagamento" sub="1 carta de exemplo" intro='Esta é a lista das cartas de pagamento liberadas para a sua empresa, com uma de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota/OV</th><th class="is-left">Empreiteira</th><th>Liberada em</th><th class="is-left">Recebimento</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                <tbody>
                    <tr data-tour="carta.linha">
                        <td class="is-left"><span class="ops-note">0000000000</span><span class="ops-sub d-block">Obra de exemplo</span></td>
                        <td class="is-left">Empresa Exemplo</td>
                        <td>01/01/2030</td>
                        <td class="is-left"><x-ops.badge tone="amber" label="Aguardando download" /></td>
                        <td class="text-end"><button type="button" class="btn btn-outline-primary btn-sm ops-action" data-tour="carta.baixar" data-tour-next><i class="ri-download-2-line" aria-hidden="true"></i> Baixar carta</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Recebimento da carta de pagamento" sub="Nota 0000000000" intro='Esta é a janela do recebimento. O arquivo só baixa depois do aceite assinado.'>
        <div class="mp-panel-body" data-tour="demo.carta-aceite">
            <p>{{ \App\Services\Payment\Letters\PaymentLetterService::STATEMENT_INTRO }}</p>
            <p class="ops-sub">Nota/OV 0000000000 · Informe final nº 0000 · Liberada pela EDP em 01/01/2030 08:00</p>
            <div class="row g-3">
                <div class="col-md-7"><label class="form-label" for="tour-carta-nome">Nome completo de quem recebe</label><input id="tour-carta-nome" type="text" class="form-control" value="Ana Exemplo da Silva" autocomplete="off"></div>
                <div class="col-md-5 d-flex align-items-end"><div class="form-check"><input class="form-check-input" type="checkbox" id="tour-carta-aceite" checked><label class="form-check-label" for="tour-carta-aceite">Li e aceito a declaração de recebimento</label></div></div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next><i class="ri-download-2-line" aria-hidden="true"></i> Assinar e baixar</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Carta recebida" sub="Nota 0000000000">
        <x-tour.done data-tour="demo.carta-fim" title="Recebimento registrado" text="O arquivo foi baixado e o aceite ficou registrado com o seu nome, usuário e horário." />
    </x-tour.scene>
</x-tour.demo>
