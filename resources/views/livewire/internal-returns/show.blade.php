{{-- DETALHE DO RI num modal grande e global (docs/ri/PLANO_RI.md §3.9): abre pelo selo do RI em qualquer tela, sem trocar de página.
     Resumo em uma faixa → Pedido (o que foi pedido e por quem) à esquerda → Conversa/Histórico à direita. Ações conforme o papel
     (validar, devolver…) no rodapé; a ação escolhida abre no próprio modal. A regra final é do módulo. Estilo em ops/_ri-detail.scss. --}}
<div>
    @if ($ri)
        @php
            $S       = \App\Enum\InternalReturnStatus::class;
            $titles  = ['validate' => 'Validar e encerrar', 'return' => 'Devolver para correção', 'complement' => 'Complementar o pedido', 'cancel' => 'Cancelar o RI', 'route' => 'Encaminhar o retorno sem ação'];
            $kinds   = ['request' => 'Pedido', 'complement' => 'Complemento', 'delivery' => 'Entrega', 'return' => 'Devolução', 'legacy' => 'Comentário', 'message' => 'Mensagem'];
            $hasActs = $can['validate'] || $can['return'] || $can['complement'] || $can['route'] || $can['cancel'];
            $tone    = $ri->breached ? 'red' : ($ri->effectiveStatus->isFinal() ? 'muted' : ($ri->effectiveStatus === $S::DELIVERED ? 'green' : 'blue'));
            $holder  = $ri->stageHolderName ?? ($ri->effectiveStatus === $S::REQUESTED ? 'Fila do despacho' : '—');
        @endphp

        <x-ops.modal tour="ri-detalhe" close="closeRi" size="modal-xl modal-dialog-scrollable"
            :eyebrow="'Retorno interno · ' . $ri->originLabel . ' → ' . ($ri->destinationName ?? '—')"
            :title="'RI #' . $ri->ref->id . ' · Nota/OV ' . $ri->noteNumber . ($acting ? ' · ' . $titles[$acting] : '')">

            <div class="rid">
                @if ($acting)
                    {{-- Ação escolhida: no próprio modal; "Voltar ao RI" no rodapé. --}}
                    <div class="ops-modal-note">
                        @switch($acting)
                            @case('validate') A entrega atendeu o pedido: o RI é encerrado e a origem segue. @break
                            @case('return') O RI volta ao executor (se ativo) num novo ciclo, com novo prazo. Diga o que ainda falta. @break
                            @case('complement') O acréscimo fica registrado no RI. Se o executor já iniciou, o prazo recomeça a partir de agora. @break
                            @case('cancel') O RI sai da fila e da pilha do executor; todos são avisados com o motivo. @break
                            @case('route') O solicitante não está mais ativo: escolha quem da origem assume a continuação. @break
                        @endswitch
                    </div>

                    @if ($acting === 'route')
                        <label class="form-label" for="ri-route">Encaminhar para</label>
                        <select id="ri-route" class="form-select" wire:model.defer="routeTo">
                            <option value="">Selecione…</option>
                            @foreach ($routeOptions as $u)
                                <option value="{{ $u->id }}">{{ $u->name }}</option>
                            @endforeach
                        </select>
                    @elseif ($acting !== 'validate')
                        <label class="form-label" for="ri-reason">{{ in_array($acting, ['cancel', 'return'], true) ? 'Motivo' : 'Texto' }}</label>
                        <textarea id="ri-reason" rows="4" maxlength="5000" class="form-control" wire:model.defer="reason"></textarea>
                        @if (in_array($acting, ['return', 'complement'], true))
                            <label class="form-label mt-3" for="ri-act-files">Anexos</label>
                            <input id="ri-act-files" type="file" multiple class="form-control form-control-sm" wire:model="attachments">
                        @endif
                    @endif
                @else
                    {{-- Resumo: situação, com quem, prazo, ciclo e abertura numa faixa só. --}}
                    <div class="rid-summary" data-tour="rid.resumo" aria-label="Situação do RI">
                        <div class="rid-fact">
                            <span class="rid-label">Situação</span>
                            <x-ops.badge :tone="$tone" :label="$ri->effectiveStatus->label()" :hint="$ri->isLegacy() ? 'RI anterior ao módulo' : 'Situação do RI'" />
                        </div>
                        <div class="rid-fact">
                            <span class="rid-label">Com quem</span>
                            <strong>{{ $holder }}</strong>
                        </div>
                        <div class="rid-fact">
                            <span class="rid-label">{{ $ri->effectiveStatus === $S::DELIVERED ? 'Validar até' : 'Prazo' }}</span>
                            @if ($ri->effectiveStatus === $S::DELIVERED && $ri->validationDueAt)
                                <x-ops.date :date="$ri->validationDueAt" due hint="Vencido, vale o aceite tácito" />
                            @elseif ($ri->dueAt)
                                <x-ops.date :date="$ri->dueAt" due :tone="$ri->breached ? 'red' : 'muted'" hint="Prazo de execução" />
                            @else
                                <strong>—</strong>
                            @endif
                        </div>
                        <div class="rid-fact">
                            <span class="rid-label">Ciclo</span>
                            <strong>{{ $ri->cycle }}º</strong>
                        </div>
                        <div class="rid-fact">
                            <span class="rid-label">Aberto em</span>
                            <strong>{{ $ri->createdAt->format('d/m/Y H:i') }}</strong>
                        </div>
                    </div>

                    <div class="row g-3">
                        {{-- Pedido: o que foi pedido, de quem para quem. --}}
                        <div class="col-12 col-lg-5">
                            <section class="rid-card h-100" aria-label="Pedido" data-tour="rid.pedido">
                                <header class="rid-card-head"><i class="ri-file-list-3-line" aria-hidden="true"></i> Pedido</header>
                                <div class="rid-card-body">
                                    <div class="rid-tags">
                                        <x-ops.badge tone="blue" icon="ri-price-tag-3-line" :label="$ri->category ?: 'Sem categoria'" hint="Categoria" />
                                        @if ($ri->subcategory)
                                            <x-ops.badge tone="muted" :label="$ri->subcategory" hint="Subcategoria" />
                                        @endif
                                        @if ($ri->requestTypeName)
                                            <x-ops.badge tone="muted" :label="$ri->requestTypeName" hint="Tipo de pedido" />
                                        @endif
                                    </div>

                                    <p class="rid-request">{{ $ri->requestMessage ?: 'Sem texto no pedido.' }}</p>

                                    <dl class="rid-people">
                                        <div><dt>Pediu</dt><dd>{{ $ri->requesterName ?? '—' }}<span>{{ $ri->originLabel }}</span></dd></div>
                                        <div><dt>Executa</dt><dd>{{ $ri->executorName ?? 'Sem executor' }}<span>{{ $ri->destinationName ?? '—' }}</span></dd></div>
                                    </dl>

                                    @if ($ri->complementCount || $ri->conflictWithId || $ri->cancelReason)
                                        <div class="rid-tags">
                                            @if ($ri->complementCount)
                                                <x-ops.badge sm tone="amber" icon="ri-add-circle-line" :label="$ri->complementCount . ' complemento(s)'" />
                                            @endif
                                            @if ($ri->conflictWithId)
                                                <x-ops.badge sm tone="red" icon="ri-error-warning-line" :label="'Possível conflito com RI #' . $ri->conflictWithId" />
                                            @endif
                                            @if ($ri->cancelReason)
                                                <span class="ops-sub">Cancelado: {{ $ri->cancelReason }}</span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </section>
                        </div>

                        {{-- Conversa entre quem pediu e quem executa, e o histórico do RI. --}}
                        <div class="col-12 col-lg-7">
                            <section class="rid-card h-100" aria-label="Conversa e histórico" data-tour="rid.conversa">
                                <header class="rid-card-head">
                                    <div class="ops-segmented" role="tablist" aria-label="Conversa ou histórico">
                                        <button type="button" role="tab" @class(['ops-segmented-item', 'is-active' => $tab === 'conversa']) wire:click="$set('tab', 'conversa')">
                                            Conversa <span class="ops-segmented-count">{{ $conversation->count() }}</span>
                                        </button>
                                        <button type="button" role="tab" @class(['ops-segmented-item', 'is-active' => $tab === 'historico']) wire:click="$set('tab', 'historico')">
                                            Histórico <span class="ops-segmented-count">{{ $timeline->count() }}</span>
                                        </button>
                                    </div>
                                </header>

                                @if ($tab === 'conversa')
                                    <div class="rid-thread">
                                        @forelse ($conversation as $m)
                                            <article class="rid-msg" wire:key="ri-msg-{{ $m->id }}">
                                                <div class="rid-msg-head">
                                                    <strong>{{ $m->authorName ?? 'Sistema' }}</strong>
                                                    <x-ops.badge sm tone="muted" :label="$kinds[$m->kind] ?? 'Mensagem'" />
                                                    <span class="ops-sub ms-auto">{{ $m->createdAt->format('d/m/Y H:i') }}{{ $m->fromThisReturn ? '' : ' · RI anterior #' . $m->ref->id }}{{ $m->cycle > 1 ? ' · ' . $m->cycle . 'º ciclo' : '' }}</span>
                                                </div>
                                                <div class="rid-msg-text">{!! nl2br(e(trim((string) $m->message) ?: '—')) !!}</div>
                                                @if ($m->files)
                                                    <div class="rid-tags">
                                                        @foreach ($m->files as $f)
                                                            <button type="button" class="btn btn-outline-secondary btn-sm" wire:click="download({{ $f['id'] }})"><i class="ri-attachment-2" aria-hidden="true"></i> {{ $f['name'] }}</button>
                                                        @endforeach
                                                    </div>
                                                @endif
                                            </article>
                                        @empty
                                            <x-closure.empty-state icon="ri-chat-3-line" title="Sem mensagens" text="Use a conversa para tirar dúvidas entre quem pediu e quem executa." />
                                        @endforelse
                                    </div>

                                    @if ($can['message'])
                                        <div class="rid-composer">
                                            <label class="visually-hidden" for="ri-msg">Mensagem</label>
                                            <textarea id="ri-msg" rows="2" maxlength="5000" class="form-control" wire:model.defer="message" placeholder="Escreva uma mensagem sobre este RI…"></textarea>
                                            <div class="rid-composer-bar">
                                                <input type="file" multiple class="form-control form-control-sm" wire:model="attachments" aria-label="Anexos da mensagem">
                                                <button type="button" class="btn btn-primary btn-sm" wire:click="send" wire:loading.attr="disabled"><i class="ri-send-plane-2-line" aria-hidden="true"></i> Enviar</button>
                                            </div>
                                        </div>
                                    @endif
                                @else
                                    <div class="rid-thread">
                                        <table class="table ops-table align-middle mb-0">
                                            <colgroup><col style="width: 140px"><col><col style="width: 180px"><col style="width: 70px"></colgroup>
                                            <thead><tr><th class="is-left">Quando</th><th class="is-left">O quê</th><th class="is-left">Quem</th><th>Ciclo</th></tr></thead>
                                            <tbody>
                                                @foreach ($timeline as $e)
                                                    <tr wire:key="ri-ev-{{ $e->id }}">
                                                        <td class="is-left">{{ $e->createdAt->format('d/m/Y H:i') }}</td>
                                                        <td class="is-left">
                                                            {{ $e->event->label() }}
                                                            @if ($e->legacy) <x-ops.badge sm tone="muted" label="Legado" /> @endif
                                                            @if (($e->payload['effect'] ?? null) === 'anticipated') <span class="ops-sub d-block">Antecipado pelo despacho da atividade{{ !empty($e->payload['ordem']) ? ' · Ordem ' . $e->payload['ordem'] : '' }}</span> @endif
                                                            @if (!empty($e->payload['reason'])) <span class="ops-sub d-block">{{ $e->payload['reason'] }}</span> @endif
                                                        </td>
                                                        <td class="is-left">{{ $e->actorId ? ($names[$e->actorId] ?? '—') : 'Sistema' }}</td>
                                                        <td>{{ $e->cycle }}º</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </section>
                        </div>
                    </div>
                @endif
            </div>

            <x-slot name="footer">
                @if ($acting)
                    <button type="button" class="btn btn-outline-secondary" wire:click="closeAction"><i class="ri-arrow-left-line" aria-hidden="true"></i> Voltar ao RI</button>
                    <button type="button" @class(['btn', 'btn-danger' => $acting === 'cancel', 'btn-primary' => $acting !== 'cancel']) wire:click="confirm" wire:loading.attr="disabled">Confirmar</button>
                @else
                    @if ($hasActs)
                        <div class="ops-actions me-auto" role="group" aria-label="Ações do RI" data-tour="rid.acoes">
                            @if ($can['validate'])
                                <x-ops.act primary class="btn-success" icon="ri-checkbox-circle-line" label="Validar" wire:click="open('validate')" />
                            @endif
                            @if ($can['return'])
                                <x-ops.act class="btn-outline-warning" icon="ri-arrow-go-back-line" label="Devolver para correção" wire:click="open('return')" />
                            @endif
                            @if ($can['complement'])
                                <x-ops.act :primary="!$can['validate']" class="btn-outline-primary" icon="ri-add-circle-line" label="Complementar" wire:click="open('complement')" />
                            @endif
                            @if ($can['route'])
                                <x-ops.act class="btn-outline-primary" icon="ri-share-forward-line" label="Encaminhar" wire:click="open('route')" />
                            @endif
                            @if ($can['cancel'])
                                <x-ops.act class="btn-outline-danger" icon="ri-close-circle-line" label="Cancelar o RI" wire:click="open('cancel')" />
                            @endif
                        </div>
                    @endif
                    <button type="button" class="btn btn-outline-secondary" wire:click="closeRi">Fechar</button>
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>
