{{-- DETALHE DO RI (docs/ri/PLANO_RI.md §3.9). Ações conforme o papel; a regra final é do módulo de Retorno Interno. --}}
<div class="closure-dash my-panel ops-list">
    @php($S = \App\Enum\InternalReturnStatus::class)

    <x-ops.hero :eyebrow="'Retorno interno · ' . $ri->originLabel . ' → ' . ($ri->destinationName ?? '—')"
        :title="'RI #' . $ri->ref->id . ' · Nota/OV ' . $ri->noteNumber"
        :subtitle="$ri->requestTypeName ?? $ri->category ?? 'Pedido de correção'">
        <div class="d-flex flex-wrap gap-2 justify-content-end">
            <a class="btn btn-light btn-sm btn-dash" href="{{ route('internal_returns.mine') }}"><i class="ri-arrow-left-line" aria-hidden="true"></i> Meus RIs</a>
        </div>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Situação do RI">
        <x-ops.stat :tone="$ri->breached ? 'red' : ($ri->effectiveStatus->isFinal() ? 'muted' : 'blue')" icon="ri-flag-line" label="Situação"
            :value="$ri->effectiveStatus->label()" :title="$ri->isLegacy() ? 'RI anterior ao módulo' : null" />
        <x-ops.stat tone="amber" icon="ri-loop-left-line" label="Ciclo" :value="$ri->cycle . 'º'" title="Cada devolução para correção abre um novo ciclo" />
        <x-ops.stat tone="teal" icon="ri-user-line" label="Com quem" :value="$ri->stageHolderName ?? ($ri->effectiveStatus === $S::REQUESTED ? 'Fila do despacho' : '—')" />
        @if ($ri->dueAt)
            <x-ops.stat :tone="$ri->breached ? 'red' : 'green'" icon="ri-timer-line" label="Prazo de execução" :value="$ri->dueAt->format('d/m/Y')" />
        @endif
        @if ($ri->validationDueAt && $ri->effectiveStatus === $S::DELIVERED)
            <x-ops.stat tone="amber" icon="ri-time-line" label="Validar até" :value="$ri->validationDueAt->format('d/m/Y')" title="Vencido, vale o aceite tácito" />
        @endif
    </section>

    <div class="row g-3">
        <div class="col-12 col-xl-4">
            <section class="mp-panel h-100" aria-label="Pedido">
                <div class="mp-panel-head"><h2 class="mp-panel-title">Pedido</h2></div>
                <div class="mp-panel-body">
                    <dl class="row mb-2 small">
                        <dt class="col-5">Origem</dt><dd class="col-7">{{ $ri->originLabel }}</dd>
                        <dt class="col-5">Solicitante</dt><dd class="col-7">{{ $ri->requesterName ?? '—' }}</dd>
                        <dt class="col-5">Destino</dt><dd class="col-7">{{ $ri->destinationName ?? '—' }}</dd>
                        <dt class="col-5">Executor</dt><dd class="col-7">{{ $ri->executorName ?? '—' }}</dd>
                        <dt class="col-5">Aberto em</dt><dd class="col-7">{{ $ri->createdAt->format('d/m/Y H:i') }}</dd>
                        @if ($ri->complementCount)
                            <dt class="col-5">Complementos</dt><dd class="col-7">{{ $ri->complementCount }}</dd>
                        @endif
                        @if ($ri->conflictWithId)
                            <dt class="col-5">Atenção</dt><dd class="col-7"><x-ops.badge sm tone="red" :label="'Possível conflito com RI #' . $ri->conflictWithId" /></dd>
                        @endif
                        @if ($ri->cancelReason)
                            <dt class="col-5">Cancelamento</dt><dd class="col-7">{{ $ri->cancelReason }}</dd>
                        @endif
                    </dl>
                    <div class="ops-modal-note mb-3">{{ $ri->requestMessage ?: 'Sem texto no pedido.' }}</div>

                    <div class="d-flex flex-wrap gap-2">
                        @if ($can['start'])
                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="start"><i class="ri-play-circle-line" aria-hidden="true"></i> Iniciar</button>
                        @endif
                        @if ($can['deliver'])
                            <button type="button" class="btn btn-primary btn-sm" wire:click="open('deliver')"><i class="ri-send-plane-line" aria-hidden="true"></i> Entregar</button>
                        @endif
                        @if ($can['validate'])
                            <button type="button" class="btn btn-success btn-sm" wire:click="open('validate')"><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Validar</button>
                        @endif
                        @if ($can['return'])
                            <button type="button" class="btn btn-outline-warning btn-sm" wire:click="open('return')"><i class="ri-arrow-go-back-line" aria-hidden="true"></i> Devolver para correção</button>
                        @endif
                        @if ($can['complement'])
                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="open('complement')"><i class="ri-add-circle-line" aria-hidden="true"></i> Complementar</button>
                        @endif
                        @if ($can['route'])
                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="open('route')"><i class="ri-share-forward-line" aria-hidden="true"></i> Encaminhar</button>
                        @endif
                        @if ($can['cancel'])
                            <button type="button" class="btn btn-outline-danger btn-sm" wire:click="open('cancel')"><i class="ri-close-circle-line" aria-hidden="true"></i> Cancelar</button>
                        @endif
                    </div>
                </div>
            </section>
        </div>

        <div class="col-12 col-xl-8">
            <section class="mp-panel h-100" aria-label="Conversa e histórico">
                <div class="mp-panel-head">
                    <div class="btn-group" role="tablist">
                        <button type="button" @class(['btn btn-sm', 'btn-primary' => $tab === 'conversa', 'btn-outline-primary' => $tab !== 'conversa']) wire:click="$set('tab', 'conversa')">Conversa</button>
                        <button type="button" @class(['btn btn-sm', 'btn-primary' => $tab === 'historico', 'btn-outline-primary' => $tab !== 'historico']) wire:click="$set('tab', 'historico')">Histórico</button>
                    </div>
                </div>
                <div class="mp-panel-body">
                    @if ($tab === 'conversa')
                        @forelse ($conversation as $m)
                            <div class="ops-modal-card mb-2" wire:key="ri-msg-{{ $m->id }}">
                                <div class="ops-modal-card-head">
                                    <strong>{{ $m->authorName ?? 'Sistema' }}</strong>
                                    <span class="ops-sub">
                                        {{ ['request' => 'Pedido', 'complement' => 'Complemento', 'delivery' => 'Entrega', 'return' => 'Devolução', 'legacy' => 'Comentário', 'message' => 'Mensagem'][$m->kind] ?? 'Mensagem' }}
                                        · {{ $m->createdAt->format('d/m/Y H:i') }}
                                        @if (!$m->fromThisReturn) · RI anterior #{{ $m->ref->id }} @endif
                                        @if ($m->cycle > 1) · {{ $m->cycle }}º ciclo @endif
                                    </span>
                                </div>
                                <div class="ops-modal-card-body">
                                    <div class="text-break">{!! nl2br(e($m->message ?: '—')) !!}</div>
                                    @foreach ($m->files as $f)
                                        <button type="button" class="btn btn-link btn-sm p-0 me-2" wire:click="download({{ $f['id'] }})"><i class="ri-attachment-2" aria-hidden="true"></i> {{ $f['name'] }}</button>
                                    @endforeach
                                </div>
                            </div>
                        @empty
                            <x-closure.empty-state icon="ri-chat-3-line" title="Sem mensagens" text="Use a conversa para tirar dúvidas entre quem pediu e quem executa." />
                        @endforelse

                        @if ($can['message'])
                            <div class="mt-3">
                                <label class="form-label text-uppercase small fw-bold" for="ri-msg">Mensagem</label>
                                <textarea id="ri-msg" rows="3" maxlength="5000" class="form-control" wire:model.defer="message" placeholder="Pergunte ou responda sobre este RI…"></textarea>
                                <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
                                    <input type="file" multiple class="form-control form-control-sm w-auto" wire:model="attachments" aria-label="Anexos">
                                    <button type="button" class="btn btn-primary btn-sm ms-auto" wire:click="send" wire:loading.attr="disabled"><i class="ri-send-plane-2-line" aria-hidden="true"></i> Enviar</button>
                                </div>
                            </div>
                        @endif
                    @else
                        <table class="table mp-table align-middle mb-0">
                            <colgroup><col style="width: 150px"><col><col style="width: 180px"><col style="width: 90px"></colgroup>
                            <thead><tr><th class="is-left">Quando</th><th class="is-left">O quê</th><th class="is-left">Quem</th><th>Ciclo</th></tr></thead>
                            <tbody>
                                @foreach ($timeline as $e)
                                    <tr wire:key="ri-ev-{{ $e->id }}">
                                        <td class="is-left">{{ $e->createdAt->format('d/m/Y H:i') }}</td>
                                        <td class="is-left">
                                            {{ $e->event->label() }}
                                            @if ($e->legacy) <x-ops.badge sm tone="muted" label="Legado" /> @endif
                                            @if (!empty($e->payload['reason'])) <span class="ops-sub">{{ $e->payload['reason'] }}</span> @endif
                                        </td>
                                        <td class="is-left">{{ $e->actorId ? ($names[$e->actorId] ?? '—') : 'Sistema' }}</td>
                                        <td>{{ $e->cycle }}º</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @if ($acting)
        <x-ops.modal close="closeAction" eyebrow="RI #{{ $ri->ref->id }}" :title="['validate' => 'Validar e encerrar', 'return' => 'Devolver para correção', 'complement' => 'Complementar o pedido', 'cancel' => 'Cancelar o RI', 'deliver' => 'Entregar à origem', 'route' => 'Encaminhar o retorno sem ação'][$acting]">
            <div class="ops-modal-note">
                @switch($acting)
                    @case('validate') A entrega atendeu o pedido: o RI é encerrado e a origem segue. @break
                    @case('return') O RI volta ao executor (se ativo) num novo ciclo, com novo prazo. Diga o que ainda falta. @break
                    @case('complement') O acréscimo fica registrado no RI. Se o executor já iniciou, o prazo recomeça a partir de agora. @break
                    @case('cancel') O RI sai da fila e da pilha do executor; todos são avisados com o motivo. @break
                    @case('deliver') A origem é avisada para conferir e validar. Normalmente a entrega acontece ao concluir a atividade no formulário do serviço. @break
                    @case('route') O solicitante não está mais ativo: escolha quem da origem assume a continuação. @break
                @endswitch
            </div>

            @if ($acting === 'route')
                <label class="form-label text-uppercase small fw-bold" for="ri-route">Encaminhar para</label>
                <select id="ri-route" class="form-select" wire:model.defer="routeTo">
                    <option value="">Selecione…</option>
                    @foreach ($routeOptions as $u)
                        <option value="{{ $u->id }}">{{ $u->name }}</option>
                    @endforeach
                </select>
            @elseif ($acting !== 'validate')
                <label class="form-label text-uppercase small fw-bold" for="ri-reason">{{ in_array($acting, ['cancel', 'return'], true) ? 'Motivo' : 'Texto' }}</label>
                <textarea id="ri-reason" rows="4" maxlength="5000" class="form-control" wire:model.defer="reason"></textarea>
                @if (in_array($acting, ['return', 'complement', 'deliver'], true))
                    <input type="file" multiple class="form-control form-control-sm mt-2" wire:model="attachments" aria-label="Anexos">
                @endif
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeAction">Fechar</button>
                <button type="button" @class(['btn', 'btn-danger' => $acting === 'cancel', 'btn-primary' => $acting !== 'cancel']) wire:click="confirm" wire:loading.attr="disabled">Confirmar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
