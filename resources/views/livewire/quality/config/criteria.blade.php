@php
    $fmt = fn (?int $n) => number_format((int) $n, 0, ',', '.');
    $isExclusion = ($form['exclusion'] ?? '0') === '1';
@endphp

{{-- CRITÉRIOS E ATIVIDADES (Qualidade → Configuração). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md. Regra do Pool: QualityEligibilityService. --}}
<div class="closure-dash my-panel ops-list quality-config">

    <x-ops.hero eyebrow="Qualidade · Configuração" title="Critérios e atividades"
        subtitle="Quais Notas chegam ao Pool para a Gestão despachar ao N1, e qual atividade cada ciclo abre na pilha do usuário.">
        <a class="btn btn-light btn-sm btn-dash" href="{{ route('quality.pool') }}"><i class="ri-stack-line" aria-hidden="true"></i> Abrir o Pool</a>
    </x-ops.hero>

    <section class="ops-stats" aria-label="Resumo">
        <x-ops.stat tone="teal" icon="ri-stack-line" label="Notas no Pool agora" :value="$fmt($poolCount)" title="Notas que atendem às regras fixas e aos critérios abaixo" />
        <x-ops.stat tone="green" icon="ri-login-box-line" label="Critérios de entrada" :value="$fmt($include->count())" />
        <x-ops.stat tone="red" icon="ri-logout-box-r-line" label="Critérios de saída" :value="$fmt($exclude->count())" />
        <x-ops.stat :tone="$activitiesMissing ? 'amber' : 'blue'" icon="ri-todo-line" label="Atividades dos ciclos" :value="(2 - count($activitiesMissing)) . ' de 2'"
            :title="$activitiesMissing ? 'Falta definir: ' . implode(', ', $activitiesMissing) : 'As duas atividades estão definidas'" />
    </section>

    <div class="row g-3">
        <div class="col-xl-8">
            <section class="mp-panel h-100" aria-label="Critérios do Pool">
                <div class="mp-panel-head">
                    <div>
                        <h2 class="mp-panel-title">Como uma Nota chega ao Pool</h2>
                        <div class="mp-panel-sub">Ela precisa passar pelas regras fixas, atender a pelo menos um critério de entrada e não cair em nenhum critério de saída.</div>
                    </div>
                    <span class="mp-pill" wire:loading.delay>Atualizando…</span>
                </div>

                <div class="mp-panel-body quality-flow">
                    {{-- 1. Regras fixas --}}
                    <div class="quality-flow-step">
                        <div class="quality-flow-head">
                            <span class="quality-flow-num">1</span>
                            <div>
                                <div class="quality-flow-title">Regras fixas <x-ops.badge sm tone="muted" icon="ri-lock-line" label="sempre valem" /></div>
                                <div class="quality-hint">Definidas pelo sistema; não dá para mudar aqui.</div>
                            </div>
                        </div>
                        <ul class="quality-flow-fixed">
                            @foreach ($fixedRules as $rule)
                                <li><i class="ri-checkbox-circle-line" aria-hidden="true"></i> {{ $rule }}</li>
                            @endforeach
                        </ul>
                    </div>

                    {{-- 2 e 3. Entrada e saída --}}
                    @foreach ([['rules' => $include, 'exclusion' => false, 'num' => 2, 'title' => 'Entra se atender a qualquer um destes', 'lead' => 'Entra no Pool se', 'join' => 'e', 'tone' => 'green', 'add' => 'Critério de entrada',
                                'empty' => 'Sem critério de entrada o Pool fica vazio (de propósito, para não despachar todas as Notas por engano).'],
                               ['rules' => $exclude, 'exclusion' => true, 'num' => 3, 'title' => 'Sai se cair em qualquer um destes', 'lead' => 'Sai do Pool se', 'join' => 'ou se', 'tone' => 'red', 'add' => 'Critério de saída',
                                'empty' => 'Nenhum critério de saída: toda Nota que entrou fica no Pool.']] as $group)
                        <div class="quality-flow-step">
                            <div class="quality-flow-head">
                                <span class="quality-flow-num">{{ $group['num'] }}</span>
                                <div class="flex-grow-1">
                                    <div class="quality-flow-title">{{ $group['title'] }}</div>
                                </div>
                                <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="create({{ $group['exclusion'] ? 'true' : 'false' }})"><i class="ri-add-line" aria-hidden="true"></i> {{ $group['add'] }}</button>
                            </div>

                            @forelse ($group['rules'] as $rule)
                                @php
                                    $first  = $this->clause($rule->column_search, $rule->condition, $rule->value);
                                    $second = $this->clause($rule->column_search2, $rule->condition2, $rule->value2, $rule->column_search2 && (bool) $rule->exclusion2 !== (bool) $rule->exclusion);
                                @endphp
                                <div class="quality-rule tone-{{ $group['tone'] }}" wire:key="rule-{{ $rule->id }}">
                                    <div class="quality-rule-text">
                                        <span class="quality-rule-lead">{{ $group['lead'] }}</span>
                                        @foreach (array_filter([$first, $second]) as $clause)
                                            @if (!$loop->first)<span class="quality-rule-join">{{ $clause['negated'] ? $group['join'] . ' não' : $group['join'] }}</span>@endif
                                            <strong>{{ $clause['field'] }}</strong> {{ $clause['condition'] }}
                                            @foreach ($clause['values'] as $value)<x-ops.badge sm mono tone="muted" :label="$value" />@endforeach
                                        @endforeach
                                    </div>
                                    <div class="d-flex gap-1 flex-shrink-0">
                                        <button type="button" class="btn btn-outline-primary btn-sm ops-action" wire:click="edit({{ $rule->id }})"><i class="ri-edit-2-line" aria-hidden="true"></i> Editar</button>
                                        <button type="button" class="btn btn-outline-danger btn-sm ops-action" wire:click="remove({{ $rule->id }})" aria-label="Remover critério"
                                            data-confirm="Remover este critério? O Pool é recalculado na hora." data-confirm-title="Remover critério" data-confirm-ok="Remover" data-confirm-danger><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                                    </div>
                                </div>
                            @empty
                                <div @class(['ops-notice', 'ops-notice--warn' => !$group['exclusion']])><i class="ri-information-line" aria-hidden="true"></i> {{ $group['empty'] }}</div>
                            @endforelse
                        </div>
                    @endforeach
                </div>
            </section>
        </div>

        <div class="col-xl-4">
            <section class="mp-panel h-100" aria-label="Atividade de cada ciclo">
                <div class="mp-panel-head">
                    <div>
                        <h2 class="mp-panel-title">Atividade de cada ciclo</h2>
                        <div class="mp-panel-sub">O que é aberto na pilha do usuário em cada ciclo da Qualidade.</div>
                    </div>
                </div>
                <div class="mp-panel-body quality-flow">
                    <div class="quality-flow-step">
                        <div class="quality-flow-head">
                            <span class="quality-flow-num">1º</span>
                            <div>
                                <div class="quality-flow-title">1º ciclo</div>
                                <div class="quality-hint">Aberta quando o N1 despacha a obra ao usuário.</div>
                            </div>
                        </div>
                        <select class="form-select @error('activityProject') is-invalid @enderror" wire:model.live="activityProject" aria-label="Atividade do 1º ciclo">
                            <option value="">Selecione a atividade</option>
                            @foreach ($services as $service)<option value="{{ $service->uuid }}">{{ $service->service }}</option>@endforeach
                        </select>
                        @error('activityProject')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="quality-flow-arrow"><i class="ri-arrow-down-line" aria-hidden="true"></i> o N2 aprova o 1º ciclo: ela é encerrada e a do 2º ciclo abre para o mesmo usuário e empresa</div>

                    <div class="quality-flow-step">
                        <div class="quality-flow-head">
                            <span class="quality-flow-num">2º</span>
                            <div>
                                <div class="quality-flow-title">2º ciclo</div>
                                <div class="quality-hint">Ao aprovar o 2º ciclo, a atividade e a Qualidade são encerradas.</div>
                            </div>
                        </div>
                        <select class="form-select @error('activityBudget') is-invalid @enderror" wire:model.live="activityBudget" aria-label="Atividade do 2º ciclo">
                            <option value="">Selecione a atividade</option>
                            @foreach ($services as $service)<option value="{{ $service->uuid }}">{{ $service->service }}</option>@endforeach
                        </select>
                        @error('activityBudget')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="d-flex align-items-center justify-content-end gap-2">
                        @if ($activitiesDirty)<span class="quality-hint">Alterações não salvas</span>@endif
                        <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="saveActivities" @disabled(!$activitiesDirty) wire:loading.attr="disabled" wire:target="saveActivities"><i class="ri-save-line" aria-hidden="true"></i> Salvar atividades</button>
                    </div>
                </div>
            </section>
        </div>
    </div>

    @if ($editing)
        <x-ops.modal eyebrow="Critérios do Pool" :title="$editId ? 'Editar critério' : 'Novo critério'" close="close" size="modal-lg">
            <label class="form-label text-uppercase small fw-bold d-block">Tipo</label>
            <x-ops.segmented name="ruleType" label="Tipo do critério" wire:model.live="form.exclusion" :options="['0' => 'Entrada: a Nota entra no Pool', '1' => 'Saída: a Nota sai do Pool']" />

            @php $isList = fn ($c) => in_array($c, $listConditions, true); @endphp
            @foreach (array_filter([['', $isExclusion ? 'Sai do Pool se' : 'Entra no Pool se'], $second ? ['2', $isExclusion ? 'ou se' : 'e também'] : null]) as [$suffix, $label])
                <div class="quality-rule-form mt-3" wire:key="cond{{ $suffix }}">
                    <div class="d-flex align-items-center justify-content-between">
                        <span class="quality-rule-lead">{{ $label }}</span>
                        @if ($suffix === '2')
                            <button type="button" class="ops-chips-clear" wire:click="removeSecond"><i class="ri-close-line" aria-hidden="true"></i> Tirar 2ª condição</button>
                        @endif
                    </div>
                    <div class="row g-2 mt-1">
                        <div class="col-md-4">
                            <label class="form-label small mb-1" for="rule-col{{ $suffix }}">Campo da Nota</label>
                            <select id="rule-col{{ $suffix }}" class="form-select @error('form.column_search' . $suffix) is-invalid @enderror" wire:model.live="form.column_search{{ $suffix }}">
                                <option value="">Selecione</option>
                                @foreach ($columns as $column => $columnLabel)<option value="{{ $column }}">{{ $columnLabel }}</option>@endforeach
                            </select>
                            @error('form.column_search' . $suffix)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-1" for="rule-cond{{ $suffix }}">Condição</label>
                            <select id="rule-cond{{ $suffix }}" class="form-select @error('form.condition' . $suffix) is-invalid @enderror" wire:model.live="form.condition{{ $suffix }}">
                                <option value="">Selecione</option>
                                @foreach ($conditions as $key => $conditionLabel)<option value="{{ $key }}">{{ $conditionLabel }}</option>@endforeach
                            </select>
                            @error('form.condition' . $suffix)<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-md-5">
                            @php $listMode = $isList($form['condition' . $suffix] ?? ''); @endphp
                            <label class="form-label small mb-1" for="rule-val{{ $suffix }}">{{ $listMode ? 'Valores (separe por vírgula)' : 'Valor' }}</label>
                            <input id="rule-val{{ $suffix }}" type="text" maxlength="500" class="form-control @error('form.value' . $suffix) is-invalid @enderror" wire:model.live.debounce.600ms="form.value{{ $suffix }}"
                                placeholder="{{ $listMode ? 'Ex.: 21, 27' : 'Ex.: 1' }}">
                            @error('form.value' . $suffix)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @if ($listMode && trim((string) ($form['value' . $suffix] ?? '')) !== '')
                                <div class="d-flex flex-wrap gap-1 mt-1">
                                    @foreach (\App\Services\Quality\QualityEligibilityService::listValues($form['value' . $suffix]) as $value)<x-ops.badge sm mono tone="muted" :label="$value" />@endforeach
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endforeach

            @unless ($second)
                <button type="button" class="ops-chips-clear mt-2" wire:click="$set('second', true)"><i class="ri-add-line" aria-hidden="true"></i> {{ $isExclusion ? 'Adicionar outra condição (“ou se”)' : 'Adicionar 2ª condição (“e também”)' }}</button>
            @endunless

            <div class="ops-notice mt-3 quality-preview">
                <i class="ri-stack-line" aria-hidden="true"></i>
                @if ($preview === null)
                    Preencha o campo, a condição e o valor para ver quantas Notas o Pool passa a ter.
                @else
                    @php $delta = $preview - $poolCount; @endphp
                    <span>O Pool tem hoje <strong>{{ $fmt($poolCount) }}</strong> Notas. Com este critério, passa a ter <strong>{{ $fmt($preview) }}</strong>
                        @if ($delta !== 0)<x-ops.badge sm :tone="$delta > 0 ? 'green' : 'red'" :label="($delta > 0 ? '+' : '') . $fmt($delta)" />@else<x-ops.badge sm tone="muted" label="sem mudança" />@endif
                    </span>
                    <span wire:loading.delay class="quality-hint">recalculando…</span>
                @endif
            </div>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="close">Fechar</button>
                <button type="button" class="btn btn-primary btn-dash" wire:click="save" wire:loading.attr="disabled" wire:target="save"><i class="ri-save-line" aria-hidden="true"></i> {{ $editId ? 'Salvar critério' : 'Adicionar critério' }}</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
