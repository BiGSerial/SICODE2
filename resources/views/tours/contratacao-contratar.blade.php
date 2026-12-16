<x-tour.demo>
    <x-tour.scene title="Obras à contratar" sub="1 obra de exemplo" intro='Esta é a lista das obras com viabilidade e ainda não contratadas, com uma apta de exemplo.'>
        <div class="ops-table-wrap">
            <table class="table ops-table">
                <thead><tr><th></th><th class="is-left">Nota/OV</th><th class="is-left">Empreiteira</th><th>Status</th><th>Ação</th></tr></thead>
                <tbody>
                    <tr>
                        <td><input class="form-check-input" type="checkbox" checked aria-label="Marcar a obra (exemplo)"></td>
                        <td class="is-left"><span class="ops-note">0000000000</span><span class="ops-sub d-block">Obra de exemplo</span></td>
                        <td class="is-left">Empreiteira Exemplo</td>
                        <td><x-ops.badge tone="green" label="Aprovada" /></td>
                        <td><button type="button" class="btn btn-primary btn-sm ops-action" data-tour="acontr.editar"><i class="ri-pencil-line" aria-hidden="true"></i> Editar</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <div class="mp-panel-body d-flex flex-wrap gap-2 justify-content-end" data-tour="demo.acontr-barra">
            <button type="button" class="btn btn-outline-primary btn-sm btn-dash"><i class="ri-file-copy-line" aria-hidden="true"></i> Copiar para Excel</button>
            <button type="button" class="btn btn-primary btn-sm btn-dash" data-tour-next><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Contratar selecionadas</button>
        </div>
    </x-tour.scene>
</x-tour.demo>
