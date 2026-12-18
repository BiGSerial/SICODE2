<x-tour.demo>
    <x-tour.scene title="Cartas de pagamento" sub="2 cartas de exemplo" intro='Esta é a lista das cartas de pagamento das parceiras, com duas de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th data-tour="engcarta.marcar"><input class="form-check-input" type="checkbox" aria-label="Marcar todas (exemplo)"></th><th class="is-left">Nota/OV</th><th class="is-left">Empreiteira</th><th class="is-left">Situação</th><th><span class="visually-hidden">Ações</span></th></tr></thead>
                <tbody>
                    <tr data-tour="engcarta.linha">
                        <td><input class="form-check-input" type="checkbox" checked aria-label="Marcar a carta (exemplo)"></td>
                        <td class="is-left"><span class="ops-note">0000000000</span><span class="ops-sub d-block">Obra de exemplo</span></td>
                        <td class="is-left">Empresa Exemplo</td>
                        <td class="is-left"><x-ops.badge tone="green" icon="ri-checkbox-circle-line" label="Assinada pela parceira" /><span class="ops-sub d-block">Ana Exemplo · 01/01/2030 10:00</span></td>
                        <td class="text-end"><span class="d-inline-flex gap-1" data-tour="engcarta.acoes"><button type="button" class="btn btn-outline-primary btn-sm ops-action"><i class="ri-download-2-line" aria-hidden="true"></i> Baixar</button><button type="button" class="btn btn-outline-secondary btn-sm ops-action"><i class="ri-file-shield-2-line" aria-hidden="true"></i> Ver termo</button></span></td>
                    </tr>
                    <tr>
                        <td><input class="form-check-input" type="checkbox" disabled aria-label="Carta retida (exemplo)"></td>
                        <td class="is-left"><span class="ops-note">0000000001</span><span class="ops-sub d-block">Obra de exemplo</span></td>
                        <td class="is-left">Empresa Exemplo</td>
                        <td class="is-left"><x-ops.badge tone="amber" icon="ri-lock-line" label="Retida: aguardando D5" /><span class="ops-sub d-block">Liberada quando a Medição encerrar a D5</span></td>
                        <td class="text-end"><span class="ops-empty">Sem download</span></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
</x-tour.demo>
