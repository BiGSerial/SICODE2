<div class="qc qc-issues">
    @if (!$process)
        <x-closure.empty-state icon="ri-list-check-2" title="Abra pela lista de atividades" text="Escolha uma atividade da Qualidade e clique em Ver apontamentos." />
    @elseif ($entries->isEmpty())
        <x-closure.empty-state icon="ri-checkbox-circle-line" title="Nenhum apontamento do checklist" text="O N1 não registrou apontamentos de checklist para esta rodada." />
    @else
        @php $total = $entries->count(); @endphp

        {{-- Resumo: quanto falta antes de reenviar ao N1 --}}
        <div class="qc-issues-head">
            <div>
                <div class="qc-issues-note">Nota {{ $process->Note?->note }} · {{ $process->phase->label() }} · rodada {{ $process->round_number }}</div>
                <div class="qc-issues-title">
                    @if ($open > 0)
                        Faltam <b>{{ $open }}</b> de {{ $total }} {{ $total === 1 ? 'apontamento' : 'apontamentos' }} para responder
                    @else
                        <i class="ri-checkbox-circle-fill text-success"></i> Todos os {{ $total }} apontamentos foram respondidos
                    @endif
                </div>
                <div class="qc-sec-bar qc-issues-bar"><span style="--pct: {{ round($answered / $total * 100) }}"></span></div>
            </div>
            <div class="qc-seg" role="group" aria-label="Filtrar apontamentos">
                @foreach (\App\Http\Livewire\Quality\DesignerIssues::FILTERS as $key => $label)
                    <button type="button" class="qc-choice {{ $filter === $key ? 'is-on' : '' }}" wire:click="setFilter('{{ $key }}')" aria-pressed="{{ $filter === $key ? 'true' : 'false' }}">
                        {{ $label }} <b>{{ ['open' => $open, 'answered' => $answered, 'all' => $total][$key] }}</b>
                    </button>
                @endforeach
            </div>
        </div>

        @unless ($canAnswer)
            <div class="qc-issues-readonly"><i class="ri-lock-line"></i> Somente leitura: a atividade não está com você nesta rodada (ou já foi enviada ao N1).</div>
        @endunless

        @if ($canAnswer && $open === 0)
            {{-- Tudo respondido: próximo passo é enviar ao N1 pelo formulário da atividade (o mesmo do "Iniciar") --}}
            <div class="qc-issues-next">
                <div class="qc-issues-next-text">
                    <div><i class="ri-checkbox-circle-fill"></i> <b>Pronto para reenviar ao N1.</b></div>
                    <div class="small">
                        @if ($canResend)
                            Vai com o mesmo {{ $process->phase === \App\Enum\QualityStageType::PROJECT ? 'informe do Levantamento' : 'conjunto de ordens do orçamento' }} do envio anterior e os arquivos anexados nesta rodada.
                            Precisa alterar algo ou anexar arquivo? Use <a href="#" data-bs-dismiss="modal" wire:click.prevent="proceedToSubmit">revisar o formulário antes</a>.
                        @else
                            Finalize pelo formulário da atividade para preencher e enviar.
                        @endif
                    </div>
                </div>
                @if ($canResend)
                    @if ($askNe)
                        <div class="qc-issues-ne" role="group" aria-labelledby="issues-ne-label">
                            <span id="issues-ne-label" class="small fw-bold">Este Levantamento foi Não executado (NE)?</span>
                            <label class="small"><input type="radio" class="form-check-input" name="issues-ne" value="NAO" wire:model="neAnswer"> Não</label>
                            <label class="small"><input type="radio" class="form-check-input" name="issues-ne" value="SIM" wire:model="neAnswer"> Sim (informar motivo e causa no formulário)</label>
                        </div>
                    @endif
                    <div class="qc-issues-send">
                        <label class="visually-hidden" for="issues-obs">Observação ao N1</label>
                        <textarea id="issues-obs" rows="2" maxlength="10000" class="form-control form-control-sm" wire:model.defer="observation" placeholder="Observação para o N1 (opcional)"></textarea>
                        <button type="button" class="btn btn-success btn-dash" wire:click="submitToN1" wire:loading.attr="disabled" wire:target="submitToN1"
                            data-confirm="Enviar a rodada ao N1 agora?">
                            <i class="ri-send-plane-fill"></i> Enviar ao N1
                        </button>
                    </div>
                @else
                    <button type="button" class="btn btn-primary btn-dash" data-bs-dismiss="modal" wire:click="proceedToSubmit"><i class="ri-file-edit-line"></i> Abrir o formulário de envio</button>
                @endif
                @error('submit')<div class="invalid-feedback d-block w-100">{{ $message }}</div>@enderror
            </div>
        @elseif ($canAnswer)
            <div class="qc-issues-hint"><i class="ri-information-line"></i> Dê baixa em todos os apontamentos; ao terminar, o botão de envio ao N1 aparece aqui.</div>
        @endif

        <div class="qc-issues-list" wire:loading.class="is-loading-soft">
            @forelse ($visible as $entry)
                <div class="qc-item is-compact" data-status="{{ $entry->status }}" wire:key="issue-{{ $entry->id }}">
                    <div class="qc-code">{{ $entry->code }}</div>
                    <div class="qc-main">
                        <div class="qc-q">{{ $entry->question }}</div>
                        <div class="qc-meta">
                            <span class="badge text-bg-{{ $entry->severity === 'Grave' ? 'danger' : 'warning' }}">{{ $entry->severity }}</span>
                            <span class="badge text-bg-{{ ['ISSUE' => 'danger', 'RESOLVED' => 'warning', 'VALIDATED' => 'success'][$entry->status] ?? 'secondary' }}">{{ ['ISSUE' => 'A responder', 'RESOLVED' => 'Respondido · aguardando o N1', 'VALIDATED' => 'Aceito pelo N1'][$entry->status] ?? $entry->status }}</span>
                        </div>

                        <div class="qc-msgs">
                            @if ($entry->observation)
                                <div class="qc-msg n1"><i class="ri-error-warning-line"></i><div><span class="who">O que o N1 pediu</span>{{ $entry->observation }}</div></div>
                            @endif
                            @if ($entry->resolution && $entry->status !== 'ISSUE')
                                <div class="qc-msg user"><i class="ri-reply-line"></i><div><span class="who">Seu retorno{{ $entry->resolved_at ? ' · ' . $entry->resolved_at->format('d/m/Y H:i') : '' }}</span>{{ $entry->resolution }}</div></div>
                            @endif
                        </div>

                        @if ($entry->status === 'ISSUE' && $canAnswer)
                            <div class="qc-reply">
                                <label class="qc-reply-label" for="issue-reply-{{ $entry->id }}"><i class="ri-edit-2-line"></i> Seu retorno sobre este apontamento</label>
                                <textarea id="issue-reply-{{ $entry->id }}" rows="2" class="form-control @error('answers.' . $entry->id) is-invalid @enderror" wire:model.defer="answers.{{ $entry->id }}"
                                    placeholder="Descreva o que foi corrigido (ex.: medidas do vão A-B ajustadas no croqui, folha 2)."></textarea>
                                @error('answers.' . $entry->id)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                <div class="qc-reply-foot">
                                    <span class="small text-muted">O N1 lê este retorno e aceita ou devolve o item.</span>
                                    <button type="button" class="btn btn-success btn-sm" wire:click="answerEntry({{ $entry->id }})" wire:loading.attr="disabled" wire:target="answerEntry({{ $entry->id }})">
                                        <i class="ri-checkbox-circle-line"></i> Dar baixa
                                    </button>
                                </div>
                            </div>
                        @elseif ($entry->status === 'RESOLVED' && $canAnswer)
                            <button type="button" class="btn btn-link btn-sm px-0" wire:click="reopenEntry({{ $entry->id }})"><i class="ri-edit-line"></i> Editar meu retorno</button>
                        @endif
                    </div>
                </div>
            @empty
                <x-closure.empty-state icon="ri-checkbox-circle-line" :title="$filter === 'open' ? 'Nada a responder' : 'Nenhum item neste filtro'" :text="$filter === 'open' ? 'Você já deu baixa em todos os apontamentos. Agora é só reenviar ao N1 pelo formulário da Qualidade.' : ''" />
            @endforelse
        </div>
    @endif
</div>
