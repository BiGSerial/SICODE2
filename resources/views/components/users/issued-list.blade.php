@props(['issued', 'copyAll' => false])

{{-- Tabela de senhas temporárias geradas: nome, e-mail, senha e "Copiar" do carimbo de cada pessoa. `copyAll` = botão
     "Copiar todos" logo abaixo (quando a lista não está num modal com rodapé). Itens de AccessMessage::issued(). --}}
<div class="mp-panel">
    <table class="table mp-table align-middle mb-0">
        <colgroup><col><col><col style="width: 9rem"><col style="width: 7rem"></colgroup>
        <thead><tr><th>Nome</th><th>E-mail</th><th>Senha</th><th class="text-end">Acesso</th></tr></thead>
        <tbody>
            @foreach ($issued as $item)
                <tr wire:key="issued-{{ $item['id'] }}">
                    <td>{{ $item['name'] }}</td>
                    <td class="ops-sub">{{ $item['email'] }}</td>
                    <td><code>{{ $item['password'] ?? '—' }}</code></td>
                    <td class="text-end">
                        <button type="button" class="btn btn-outline-primary btn-sm" data-ops-copy="{{ $item['access'] }}" data-ops-copy-message="Acesso de {{ $item['name'] }} copiado. Cole no Teams.">
                            <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar
                        </button>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>

@if ($copyAll)
    <div class="d-flex justify-content-end mt-2">
        <button type="button" class="btn btn-outline-primary btn-sm btn-dash" data-ops-copy="{{ collect($issued)->pluck('access')->implode("\n\n") }}" data-ops-copy-message="{{ count($issued) }} acessos copiados.">
            <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar todos
        </button>
    </div>
@endif
