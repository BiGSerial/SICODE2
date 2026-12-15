<div wire:poll.180s>
    @if ($count)
        <div class="d-flex align-items-center">
            <span @class(['badge', 'bg-danger' => $late, 'bg-primary' => !$late]) title="{{ $count }} {{ $count === 1 ? 'RI' : 'RIs' }}{{ $late ? ' · com prazo estourado' : '' }}">{{ $count }}</span>
            @if ($oldest)
                <span class="badge bg-warning text-dark" title="O mais antigo está parado desde {{ $since }}"><i class="ri-time-line" aria-hidden="true"></i> {{ $oldest }}</span>
            @endif
        </div>
    @endif
</div>
