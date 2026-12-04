{{-- Ações em massa dos controles com WithControlSelection (Fiscalização, Levantamento, Comissionamento): no painel e na barra de seleção.
     `$drop`: direção do menu (dropdown|dropup); `$btn`: classe do botão. --}}
<div class="{{ $drop ?? 'dropdown' }} ops-mass">
    <button class="btn btn-sm {{ $btn ?? 'btn-primary' }} btn-dash dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="ri-list-settings-line" aria-hidden="true"></i> Ações em massa
    </button>
    <ul class="dropdown-menu dropdown-menu-end ops-mass-menu">
        <li>
            <a class="dropdown-item" href="#" wire:click.prevent="massAssign">
                <i class="ri-user-add-line text-primary" aria-hidden="true"></i>
                <span><strong>Atribuir em massa</strong><small>Escolha empresa e responsável; o modal mostra antes as que ficam de fora (finalizadas, em pausa, sem permissão).</small></span>
            </a>
        </li>
        <li><hr class="dropdown-divider"></li>
        <li>
            <a class="dropdown-item" href="#" wire:click.prevent="massPriority">
                <i class="ri-alert-fill text-danger" aria-hidden="true"></i>
                <span><strong>Priorizar em massa</strong><small>Um único motivo vale para todas as selecionadas.</small></span>
            </a>
        </li>
        <li>
            <a class="dropdown-item" href="#" wire:click.prevent="massUnpriority">
                <i class="ri-alert-line text-success" aria-hidden="true"></i>
                <span><strong>Despriorizar em massa</strong><small>Remove a prioridade das selecionadas.</small></span>
            </a>
        </li>
    </ul>
</div>
