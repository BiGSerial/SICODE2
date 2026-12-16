<x-tour.demo>
    <x-tour.scene title="Consulta de notas/OV" sub="1 obra de exemplo" intro='Esta é a consulta das obras em contratação, com uma de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th class="is-left">Nota/OV</th><th>Situação</th><th data-tour="cons.localizacao">Localização</th><th>Histórico</th></tr></thead>
                <tbody>
                    <tr>
                        <td class="is-left"><span class="ops-note">0000000000</span><span class="ops-sub d-block">Obra de exemplo</span></td>
                        <td><x-ops.badge tone="amber" icon="ri-arrow-go-back-line" label="Em RI" /></td>
                        <td><x-ops.badge tone="amber" icon="ri-arrow-go-back-line" label="RI Desenho" /></td>
                        <td><button type="button" class="btn btn-outline-primary btn-sm btn-dash" data-tour="cons.historico"><i class="ri-history-line" aria-hidden="true"></i> Histórico</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </x-tour.scene>
</x-tour.demo>
