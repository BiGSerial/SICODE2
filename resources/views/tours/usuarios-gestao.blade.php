<x-tour.demo>
    <x-tour.scene title="Novo usuário" sub="Passo 1: Quem é" intro='Este é o passo a passo do cadastro. Ele começa por quem é a pessoa.'>
        <div class="mp-panel-body">
            <div class="row g-3" data-tour="demo.usu-quem-form">
                <div class="col-md-7">
                    <label class="form-label text-uppercase small fw-bold" for="tour-usu-nome">Nome completo</label>
                    <input id="tour-usu-nome" type="text" class="form-control mb-2" value="Ana Exemplo" autocomplete="off">
                    <label class="form-label text-uppercase small fw-bold" for="tour-usu-mail">E-mail</label>
                    <input id="tour-usu-mail" type="text" class="form-control" value="ana@empresa.exemplo" autocomplete="off">
                </div>
                <div class="col-md-5">
                    <div class="ops-modal-card">
                        <div class="fw-semibold mb-2"><i class="ri-user-search-line" aria-hidden="true"></i> Cadastros parecidos</div>
                        <x-ops.badge sm tone="red" label="Provavelmente a mesma pessoa" />
                        <div class="mt-1">Ana Maria Exemplo</div>
                        <span class="ops-sub">Empresa Exemplo · removida em 01/01/2020</span>
                    </div>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-3"><button type="button" class="btn btn-primary btn-dash" data-tour-next>Continuar</button></div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Novo usuário" sub="Passo 2: Conferir parecidos" intro='Aqui o sistema mostra quem já tem cadastro parecido, para você não criar outro da mesma pessoa.'>
        <div class="mp-panel-body">
            <div class="ops-modal-card" data-tour="demo.usu-conferir">
                <div class="d-flex flex-wrap justify-content-between gap-2">
                    <div><strong>Ana Maria Exemplo</strong><span class="ops-sub d-block">Primeiro e último nome iguais</span></div>
                    <x-ops.badge tone="red" label="Provavelmente a mesma pessoa" />
                </div>
                <div class="text-end mt-3"><button type="button" class="btn btn-success btn-sm btn-dash" data-tour-next><i class="ri-user-follow-line" aria-hidden="true"></i> É esta pessoa: reativar</button></div>
            </div>
        </div>
    </x-tour.scene>
    <x-tour.scene title="Cadastro reativado" sub="Ana Exemplo">
        <x-tour.done data-tour="demo.usu-acesso" title="Pronto para mandar" text="O botão Copiar acesso leva nome, e-mail, a senha temporária gerada só para esta pessoa e o endereço do sistema." />
    </x-tour.scene>
</x-tour.demo>
