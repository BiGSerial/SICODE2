<x-tour.demo>
    <x-tour.scene title="Empresa Exemplo" sub="Contratos e atividades" intro='Este é o cadastro da empresa, aberto na parte dos contratos. Aqui você cria, renova e remove contratos.'>
        <div class="mp-panel-body">
            <div data-tour="demo.emp-contrato">
                <div class="row g-3">
                    <div class="col-md-5"><label class="form-label" for="tour-emp-numero">Número do contrato</label><input id="tour-emp-numero" type="text" class="form-control" value="EXEMPLO-0000" autocomplete="off"></div>
                    <div class="col-md-3"><label class="form-label" for="tour-emp-validade">Validade</label><input id="tour-emp-validade" type="text" class="form-control" value="01/01/2030" autocomplete="off"></div>
                    <div class="col-md-4"><span class="form-label d-block">Tipo</span><div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="tour-emp-tipo" checked><label class="form-check-label" for="tour-emp-tipo">Serviços</label></div></div>
                </div>
                <div class="fw-semibold mt-3 mb-2">Atividades liberadas</div>
                <div class="d-flex flex-wrap gap-4">
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="tour-emp-a1" checked><label class="form-check-label" for="tour-emp-a1">Atividade Exemplo A</label></div>
                    <div class="form-check"><input class="form-check-input" type="checkbox" id="tour-emp-a2"><label class="form-check-label" for="tour-emp-a2">Atividade Exemplo B</label></div>
                </div>
            </div>
            <div class="text-end mt-3"><button type="button" class="btn btn-primary btn-sm btn-dash" data-tour-next><i class="ri-save-line" aria-hidden="true"></i> Salvar contrato</button></div>
        </div>
    </x-tour.scene>
</x-tour.demo>
