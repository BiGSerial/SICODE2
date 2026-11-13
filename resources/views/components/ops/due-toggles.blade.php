@props([
    'prazos' => [],
])

{{-- Atalhos de prazo da medição (No prazo · Vencendo · Vencidos): cada um liga e desliga sozinho (`togglePrazo`); dá para combinar.
     Regra no banco: App\Services\Ops\DueWindow. --}}
@foreach (\App\Services\Ops\DueWindow::PRAZOS as $key => $def)
    <x-ops.toggle :label="$def['label']" :icon="$def['icon']" :on="in_array($key, (array) $prazos, true)" wire:click.prevent="togglePrazo('{{ $key }}')" :title="$def['hint']" wire:key="due-toggle-{{ $key }}" />
@endforeach
