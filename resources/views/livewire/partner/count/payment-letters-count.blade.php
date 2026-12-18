<div wire:poll.60s class="d-inline">
    @if ($count > 0)
        <span class="badge bg-danger ms-2" title="{{ $count }} carta(s) de pagamento liberada(s) aguardando download" aria-label="{{ $count }} carta(s) de pagamento aguardando download">{{ $count }}</span>
    @endif
</div>
