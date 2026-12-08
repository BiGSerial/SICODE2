{{-- Atalho "Sem atribuição" (só no perfil que vê as obras já assumidas na fila). --}}
<x-ops.toggle :on="$noAttribution" label="Sem atribuição" icon="ri-user-unfollow-line" wire:click="toggleNoAttribution" title="Mostrar só as obras que ninguém assumiu" />
