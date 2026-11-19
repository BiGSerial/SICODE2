@props(['messages', 'canReply' => true, 'lockedText' => 'Conversa encerrada para esta produção.'])

{{-- Conversa da análise com o desenhista. Envio por `addReply` (com `newReply`) do componente Livewire que usa o cartão. --}}
<details class="pr-card" open>
    <summary class="pr-card-head">
        <i class="ri-chat-3-line" aria-hidden="true"></i>
        <h6 class="pr-card-title">Conversa com o desenhista</h6>
        <span class="pr-card-aside"><x-ops.badge sm tone="muted" :label="$messages->count() . ($messages->count() === 1 ? ' mensagem' : ' mensagens')" hint="Mensagens de todas as rodadas" /></span>
    </summary>
    <div class="pr-card-body">
        <div class="pr-chat" aria-live="polite">
            @forelse ($messages as $msg)
                <div @class(['pr-bubble', 'is-mine' => (string) $msg->user_id === (string) auth()->id()]) wire:key="pr-msg-{{ $msg->id }}">
                    <span class="pr-bubble-meta">{{ $msg->User->name ?? 'Usuário' }} · {{ $msg->created_at?->format('d/m/Y H:i') }}</span>{{ $msg->message }}
                </div>
            @empty
                <span class="ops-sub">Nenhuma mensagem ainda.</span>
            @endforelse
        </div>
        @if ($canReply)
        <form class="pr-chat-form" wire:submit.prevent="addReply">
            <label class="visually-hidden" for="prNewReply">Mensagem</label>
            <textarea id="prNewReply" class="form-control form-control-sm" rows="2" wire:model.defer="newReply" placeholder="Escreva para o desenhista (ele é notificado)"></textarea>
            <button type="submit" class="btn btn-outline-primary btn-sm align-self-end" wire:loading.attr="disabled" wire:target="addReply">
                <i class="ri-send-plane-2-line" aria-hidden="true"></i> Enviar
            </button>
        </form>
        @else
            <p class="ops-sub mt-2 mb-0"><i class="ri-lock-line" aria-hidden="true"></i> {{ $lockedText }}</p>
        @endif
    </div>
</details>