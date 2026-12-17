@props(['issued', 'close', 'download' => null])

{{-- Senhas temporárias geradas em massa (Administração → Usuários e Administração da parceira). Uma linha por pessoa, com
     "Copiar" do carimbo dela e "Copiar todos" (carimbos um embaixo do outro). Itens de AccessMessage::issued(). --}}
<x-ops.modal title="Senhas geradas" eyebrow="Usuários" :close="$close" size="modal-lg modal-dialog-scrollable">
    <p class="ops-modal-note">
        Cada pessoa recebeu uma senha temporária só dela e vai trocá-la no primeiro acesso. Mande para cada uma o próprio acesso
        (Teams ou e-mail). Depois de fechar, o acesso continua no menu “⋮” de cada usuário até ela trocar a senha.
    </p>

    <x-users.issued-list :issued="$issued" />

    <x-slot name="footer">
        <button type="button" class="btn btn-outline-primary btn-dash me-auto" data-ops-copy="{{ collect($issued)->pluck('access')->implode("\n\n") }}" data-ops-copy-message="{{ count($issued) }} acessos copiados.">
            <i class="ri-file-copy-line" aria-hidden="true"></i> Copiar todos
        </button>
        @if ($download)
            <button type="button" class="btn btn-outline-primary btn-dash" wire:click="{{ $download }}" wire:loading.attr="disabled" wire:target="{{ $download }}">
                <i class="ri-file-excel-2-line" aria-hidden="true"></i> Baixar Excel
            </button>
        @endif
        <button type="button" class="btn btn-primary btn-dash" wire:click="{{ $close }}">Fechar</button>
    </x-slot>
</x-ops.modal>
