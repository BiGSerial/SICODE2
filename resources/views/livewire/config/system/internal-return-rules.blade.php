{{-- RETORNO INTERNO: configuração numa lista só (docs/ri/PLANO_RI.md §3.6). Atividade → para quem devolve; tudo grava no clique.
     Escolher um destino já liga o RI nele (Meus RIs no serviço e fila no despacho). Os prazos são opcionais, no relógio da linha. --}}
<div class="closure-dash my-panel ops-list ops-control">

    <x-ops.hero class="ops-hero--control" eyebrow="Configurações · Atividades" title="Retorno interno"
        subtitle="Escolha a atividade e para quem ela devolve. Cada mudança já fica salva e os menus de RI aparecem sozinhos para os usuários." />

    <section class="mp-panel" aria-label="Atividades com retorno interno">
        <div class="mp-panel-head">
            <div>
                <h2 class="mp-panel-title">Atividades com RI</h2>
                <div class="mp-panel-sub">Quem recebe ganha a lista "Meus RIs". O despacho sempre controla; ligue "Serviço" para cada usuário também acompanhar o que pediu.</div>
            </div>
            @if ($available->isNotEmpty())
                <div class="ms-auto">
                    <select class="form-select form-select-sm" aria-label="Adicionar atividade" wire:key="ir-add-{{ $available->count() }}-{{ $adding }}" wire:change="addOrigin($event.target.value)">
                        <option value="">+ Adicionar atividade</option>
                        @foreach ($available as $key => $label)
                            <option value="{{ $key }}">{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>

        @if ($rows->isEmpty())
            <x-closure.empty-state icon="ri-arrow-go-back-line" title="Nenhuma atividade com RI" text="Use “Adicionar atividade” para começar." />
        @else
            <div class="ops-table-wrap">
                <table class="table mp-table ops-table align-middle mb-0">
                    <colgroup><col style="width: 210px"><col><col style="width: 130px"><col style="width: 130px"></colgroup>
                    <thead>
                        <tr>
                            <th class="is-left">Atividade</th>
                            <th class="is-left">Devolve para</th>
                            <th>Serviço</th>
                            <th><span class="visually-hidden">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="ir-row-{{ $row['key'] }}">
                                <td class="is-left"><span class="fw-semibold">{{ $row['label'] }}</span></td>
                                <td class="is-left">
                                    <div class="ops-chip-list">
                                        @foreach ($row['targets'] as $target)
                                            <span class="ops-chip" wire:key="ir-chip-{{ $row['key'] }}-{{ $target->uuid }}">
                                                {{ $target->service }}
                                                @if ($row['targets']->count() > 1)
                                                    <button type="button" class="btn-close" aria-label="Tirar {{ $target->service }}" title="Tirar {{ $target->service }}"
                                                        wire:click="removeTarget('{{ $row['key'] }}', '{{ $target->uuid }}')"></button>
                                                @else
                                                    <button type="button" class="btn-close" aria-label="Tirar {{ $target->service }}" title="Tirar {{ $target->service }}" wire:click="removeOrigin('{{ $row['key'] }}')"
                                                        data-confirm="{{ $target->service }} é o único destino: sem ele, {{ $row['label'] }} sai do RI. Os RIs em aberto seguem até o fim." data-confirm-title="Tirar {{ $target->service }}?" data-confirm-ok="Tirar" data-confirm-danger></button>
                                                @endif
                                            </span>
                                        @endforeach
                                        @if ($row['options']->isNotEmpty())
                                            <select class="form-select form-select-sm w-auto" aria-label="Adicionar destino para {{ $row['label'] }}"
                                                wire:key="ir-opt-{{ $row['key'] }}-{{ $row['options']->count() }}" wire:change="addTarget('{{ $row['key'] }}', $event.target.value)">
                                                <option value="">{{ $row['targets']->isEmpty() ? 'Devolve para quem?' : '+ Adicionar' }}</option>
                                                @foreach ($row['options'] as $option)
                                                    <option value="{{ $option->uuid }}">{{ $option->service }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if ($row['targets']->isEmpty())
                                        <span class="ops-empty">—</span>
                                    @elseif ($row['inService'])
                                        <div class="form-check form-switch d-inline-block mb-0">
                                            <input class="form-check-input" type="checkbox" role="switch" wire:key="ir-sw-{{ $row['key'] }}-{{ $row['service'] ? 1 : 0 }}"
                                                @checked($row['service']) wire:click="toggleService('{{ $row['key'] }}')" wire:loading.attr="disabled"
                                                aria-label="Controle no serviço de {{ $row['label'] }}" title="Ligado: cada usuário vê no Serviço os RIs que pediu (RIs solicitados)">
                                        </div>
                                    @else
                                        <span class="ops-empty" title="Esta área não tem menu de Serviço; quem pediu acompanha pela página Retorno interno">—</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($row['targets']->isEmpty())
                                        <button type="button" class="btn btn-outline-secondary btn-sm ops-row-menu" wire:click="removeOrigin('{{ $row['key'] }}')" title="Cancelar" aria-label="Cancelar {{ $row['label'] }}"><i class="ri-close-line" aria-hidden="true"></i></button>
                                    @else
                                        <div class="ops-buttons">
                                            <div class="dropdown ops-row-actions">
                                                <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" title="Prazos" aria-label="Prazos de {{ $row['label'] }}"><i class="ri-time-line" aria-hidden="true"></i></button>
                                                <ul class="dropdown-menu dropdown-menu-end">
                                                    <li><button type="button" class="dropdown-item" wire:click="openOrigin('{{ $row['key'] }}')"><i class="ri-check-double-line align-middle" aria-hidden="true"></i> Prazo de validação</button></li>
                                                    @foreach ($row['targets'] as $target)
                                                        <li><button type="button" class="dropdown-item" wire:click="openDestination('{{ $target->uuid }}')"><i class="ri-time-line align-middle" aria-hidden="true"></i> Prazo de {{ $target->service }}</button></li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                            <button type="button" class="btn btn-outline-danger btn-sm ops-row-menu" wire:click="removeOrigin('{{ $row['key'] }}')" title="Tirar do RI" aria-label="Tirar {{ $row['label'] }} do RI"
                                                data-confirm="{{ $row['label'] }} deixa de pedir RI. Os RIs em aberto seguem até o fim." data-confirm-title="Tirar do RI?" data-confirm-ok="Tirar" data-confirm-danger><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    @if ($destination)
        <x-ops.modal close="closeDestination" eyebrow="Prazo de quem corrige" :title="$destinationName" size="modal-lg modal-dialog-scrollable">
            <div class="ops-modal-note">O prazo é copiado para o RI no despacho: mudar aqui não altera os RIs em curso.</div>

            <div class="row g-3">
                <div class="col-sm-4">
                    <label class="form-label text-uppercase small fw-bold" for="ir-dest-days">Prazo de execução (dias)</label>
                    <input id="ir-dest-days" type="number" min="1" max="60" class="form-control" wire:model.defer="destinationForm.deadline_days">
                </div>
                <div class="col-sm-4">
                    <label class="form-label text-uppercase small fw-bold" for="ir-dest-business">Contagem</label>
                    <select id="ir-dest-business" class="form-select" wire:model.defer="destinationForm.business_days">
                        <option value="1">Dias úteis</option>
                        <option value="0">Dias corridos</option>
                    </select>
                </div>
                <div class="col-sm-4">
                    <label class="form-label text-uppercase small fw-bold" for="ir-dest-window">Executor ativo (dias)</label>
                    <input id="ir-dest-window" type="number" min="1" max="365" class="form-control" wire:model.defer="destinationForm.active_window_days"
                        title="Movimento na atividade dentro destes dias para receber o RI direto na pilha">
                </div>
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeDestination">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="saveDestination"><i class="ri-save-line" aria-hidden="true"></i> Salvar</button>
            </x-slot>
        </x-ops.modal>
    @endif

    @if ($origin)
        <x-ops.modal close="closeOrigin" eyebrow="Prazo de validação de quem pede" :title="$originLabel" size="modal-lg modal-dialog-scrollable">
            <div class="ops-modal-note">Sem prazo de validação, o RI entregue espera o parecer da origem (sem aceite tácito), como na Contratação.</div>

            <div class="row g-3">
                <div class="col-sm-4">
                    <div class="form-check mt-4">
                        <input class="form-check-input" type="checkbox" id="ir-origin-nodeadline" wire:model="originForm.no_deadline">
                        <label class="form-check-label" for="ir-origin-nodeadline">Sem prazo de validação</label>
                    </div>
                </div>
                @if (empty($originForm['no_deadline']))
                    <div class="col-sm-4">
                        <label class="form-label text-uppercase small fw-bold" for="ir-origin-days">Prazo de validação (dias)</label>
                        <input id="ir-origin-days" type="number" min="1" max="60" class="form-control" wire:model.defer="originForm.validation_days">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label text-uppercase small fw-bold" for="ir-origin-business">Contagem</label>
                        <select id="ir-origin-business" class="form-select" wire:model.defer="originForm.validation_business_days">
                            <option value="1">Dias úteis</option>
                            <option value="0">Dias corridos</option>
                        </select>
                    </div>
                @endif
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeOrigin">Fechar</button>
                <button type="button" class="btn btn-primary" wire:click="saveOrigin"><i class="ri-save-line" aria-hidden="true"></i> Salvar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
