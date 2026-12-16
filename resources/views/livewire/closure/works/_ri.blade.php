{{-- Aba "Retorno Interno": situação do RI desta obra e o histórico de retornos, inclusive as antecipações das atividades. --}}
<div class="chart-card mb-3">
    <div class="od-section-head border-bottom">
        <div>
            <h3><i class="ri-draft-line text-muted"></i> Retorno Interno</h3>
            <div class="small text-muted mt-1">O RI que o Encerramento abre vale para a obra inteira: as Ordens ficam travadas até ele ser encerrado. A antecipação pela atividade não trava.</div>
        </div>
        @if ($activeRi)
            @can('closure.manage')
                <button type="button" class="btn btn-outline-warning btn-sm" wire:click="$dispatch('closureRiCancelOpen', [{{ $activeRi->id }}])"><i class="ri-lock-unlock-line"></i> Cancelar RI…</button>
            @endcan
        @elseif ($canSendRi)
            <button type="button" class="btn btn-danger btn-sm fw-semibold" wire:click="$dispatch('closureRiOpen', [{{ $noteId }}])"><i class="ri-draft-line"></i> Abrir RI</button>
        @endif
    </div>

    @php $ahead = app(\App\Services\Closure\ClosureInternalReturnService::class)->anticipatedForNotes([$noteId], false)->flatten(1); @endphp
    @foreach ($ahead as $view)
        <div class="p-3 border-bottom d-flex flex-wrap align-items-center gap-2" wire:key="ri-ahead-{{ $view->ref->id }}">
            <strong>Antecipação · {{ $view->destinationName }}</strong>
            <x-closure.status-badge :label="$view->effectiveStatus->label()" :tone="$view->closedAt ? 'green' : 'blue'" />
            <span class="small text-muted">{{ collect([$view->executorName, $view->categoryLabel(), $view->createdAt->format('d/m/Y H:i')])->filter()->implode(' · ') }}</span>
            <button type="button" class="btn btn-outline-primary btn-sm ms-auto" wire:click="$dispatchTo('internal-returns.show', 'openRi', [{{ $view->ref->id }}])"><i class="ri-eye-line"></i> Ver RI</button>
        </div>
    @endforeach

    @forelse ($returns as $item)
        @php
            $ri    = $item['ri'];
            $stage = $item['stage'];
            $who   = $ri->destinationName();
            $steps = [
                ['label' => 'RI enviado para ' . $who, 'at' => $ri->sent_at, 'by' => $ri->SentBy?->name, 'tone' => 'red', 'note' => $ri->message],
            ];
            if ($item['responsible']) {
                $steps[] = ['label' => $who . ' assumiu o retorno', 'by' => $item['responsible'] . ($item['company'] ? ' · ' . $item['company'] : ''), 'tone' => 'blue', 'note' => $item['desenho_step'] ? 'Situação em ' . $who . ': ' . $item['desenho_step'] : null];
            }
            foreach (array_slice($item['comments'], 1) as $comment) {
                $steps[] = ['label' => 'Comentário no retorno', 'at' => $comment['at'], 'by' => $comment['author'], 'tone' => 'muted', 'note' => $comment['message']];
            }
            if ($ri->status === 'RETURNED') {
                $steps[] = ['label' => 'RI encerrado: Ordens destravadas', 'at' => $ri->returned_at, 'tone' => 'green', 'duration' => $ri->sent_at && $ri->returned_at ? $ri->sent_at->diffForHumans($ri->returned_at, true) : null];
            } elseif ($ri->status === 'CANCELLED') {
                $steps[] = ['label' => 'RI cancelado pela gestão', 'at' => $ri->cancelled_at, 'by' => $ri->CancelledBy?->name, 'tone' => 'amber', 'note' => $ri->cancel_reason];
            }
        @endphp
        <div class="p-3 border-bottom" wire:key="ri-{{ $ri->id }}">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <strong>RI {{ $ri->cycle }}º · {{ $who }}</strong>
                <x-closure.status-badge :label="$stage['label']" :tone="$stage['tone']" />
                @if ($item['category'])
                    <span class="od-chip">{{ $item['category'] }}@if ($item['subcategory']) · {{ $item['subcategory'] }}@endif</span>
                @endif
                <span class="small text-muted ms-auto">{{ $stage['hint'] }}</span>
            </div>
            <x-closure.timeline :items="$steps" />
        </div>
    @empty
        @if ($ahead->isEmpty())
        <x-closure.empty-state class="py-5" icon="ri-draft-line" title="Nenhum RI nesta obra" text="Quando um RI for aberto para outra atividade, a situação e o retorno aparecem aqui." />
        @endif
    @endforelse
</div>
