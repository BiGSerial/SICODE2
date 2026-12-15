<span wire:poll.300s>
    @if ($count)
        <span class="badge bg-primary" title="Ordens em acompanhamento">{{ number_format($count, 0, ',', '.') }}</span>
    @endif
</span>
