{{-- Grupo de ações da linha dos acompanhamentos de Serviços (padrão do Acompanhamento de Levantamento): botões `<x-ops.action>` em linha,
     centralizados, que quebram para a linha de baixo se faltar espaço. --}}
<div {{ $attributes->class(['d-inline-flex', 'flex-wrap', 'gap-1', 'justify-content-center', 'ops-actions']) }}>{{ $slot }}</div>
