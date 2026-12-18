{{-- Status da atividade de quem segura a D5: com atividade, clicável (abre o histórico de status). --}}
@if ($assignee['productionId'] ?? null)
    <x-ops.state :tone="$assignee['tone']" :label="$assignee['status']"
        hint="Clique para ver o histórico de status (quando mudou, quem registrou e o motivo, ex.: da pausa)"
        wire:click="$dispatchTo('components.status.show-status', 'showStatus', [{{ $assignee['productionId'] }}, {{ $assignee['productionStatus'] }}])" />
@else
    <x-ops.state :tone="$assignee['tone']" :label="$assignee['status']" hint="Situação da atividade de quem segura a D5 nesta etapa" />
@endif
