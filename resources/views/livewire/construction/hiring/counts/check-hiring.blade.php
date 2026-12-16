{{-- Obras contratadas com a 0010 ainda pendente no SAP (HiringHistoryQuery::pendingCount, o cartão "0010 pendente no SAP"). --}}
<div wire:poll.10s>
    @if ($count)
        <span class="badge text-bg-warning ms-2" title="Obras contratadas com a operação 0010 ainda não confirmada no SAP">{{ $count }}</span>
    @endif
</div>
