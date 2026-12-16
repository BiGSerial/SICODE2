@props(['ri', 'note', 'sub' => null])

{{-- Célula da Nota na lista de RI de QUALQUER atividade (Serviço → Retorno interno → Meus RIs; docs/ri/PLANO_RI.md): o número no selo
     RI (azul = 1º ciclo, verde = devolvido para correção), que abre o modal do RI na própria tela — a única chamada de informação do
     RI na linha —, e embaixo há quanto tempo está parado. O slot recebe os selos extras da atividade (prioridade, demandas…).
     `ri` = InternalReturnView. Usar dentro de componente Livewire (o modal global escuta `openRi`). --}}
<x-ops.note data-tour="ri.nota" :note="$note" :sub="$sub" kind="ri" :tone="$ri->cycle > 1 ? 'green' : 'blue'"
    :hint="'RI #' . $ri->ref->id . ($ri->cycle > 1 ? ' · ' . $ri->cycle . 'º ciclo' : '') . ' – clique para ver o pedido, a conversa e o histórico'"
    wire:click.prevent="$dispatchTo('internal-returns.show', 'openRi', [{{ $ri->ref->id }}])">
    <x-ops.ri-stopped :ri="$ri" :open="false" />
    {{ $slot }}
</x-ops.note>
