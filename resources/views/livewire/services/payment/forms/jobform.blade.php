@php
    use App\Helpers\SelectOptions;
@endphp

<div>
    <x-show-loading />

    <div wire:ignore.self class="modal fade ops-modal payment-close-modal" id="formProductionModal" tabindex="-1" data-tour-modal="medicao-encerrar"
        aria-labelledby="formProductionModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            @if ($production)
                @php
                    // Helpers visuais iguais ao layout-base
                    $hasWorkForm = isset($production->Note->WorkForm);
                    $ordersWf = $hasWorkForm ? $production->Note->WorkForm->Orders : collect();
                    $hasPartial = $production->partial && optional($production->Note->Partials->last())->Orders;
                    $ordersPartial = $hasPartial ? $production->Note->Partials->last()->Orders : collect();
                    $orders = $ordersWf->count() ? $ordersWf : $ordersPartial;
                    $scopeBadge = collect($production->visibleWorkReportScopeBadges(\App\Models\WorkReportFlowProduction::STAGE_PAYMENT))->first() ?? ['label' => 'Geral', 'class' => 'text-bg-success'];
                    $scopeLabel = $scopeBadge['label'] ?? 'Geral';
                    $scopeClass = $scopeBadge['class'] ?? 'text-bg-success';
                @endphp

                <div class="modal-content h-100">
                    <div class="modal-header">
                        <h5 class="modal-title" id="formProductionModalLabel">
                            <span class="modal-eyebrow">Medição</span>
                            {{ mb_strtoupper($production->Service->service) }} • Nota/OV {{ $production->Note->note }}
                            <span class="badge {{ $scopeClass }}">ESCOPO: {{ $scopeLabel }}</span>
                            <span class="w-100 small fw-normal text-white-50">Município: {{ $production->Note->lexp }} • Rubrica: {{ $production->Note->rubrica }}</span>
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                            aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <div class="ops-finish-form">
                        <div class="container">

                            <div class="card note-summary-card">
                                <h4 class="card-header">Informações da Nota</h4>
                                <div class="card-body">
                                    <div class="ops-finish-facts">
                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label"><i class="ri-list-ordered"></i> Ordens</div>
                                            <div class="ops-finish-fact-value">
                                                @if ($orders->count())
                                                    {{ $orders->pluck('ordem')->join(', ') }}
                                                @else
                                                    —
                                                @endif
                                            </div>
                                        </div>

                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label"><i class="ri-calendar-check-line"></i> Data informada</div>
                                            <div class="ops-finish-fact-value">
                                                @if ($hasWorkForm)
                                                    {{ date('d/m/Y', strtotime($production->Note->WorkForm->date)) }}
                                                @elseif ($production->partial)
                                                    {{ date('d/m/Y', strtotime(optional($production->Note->Partials->last())->created_at ?? now())) }}
                                                @else
                                                    —
                                                @endif
                                            </div>
                                        </div>

                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label"><i class="ri-focus-3-line"></i> Escopo medido</div>
                                            <div class="ops-finish-fact-value">
                                                @if ($closingStamp = $this->closingStamp())
                                                    <x-ops.informe-tag :id="$closingStamp['id']" :partial="$closingStamp['partial']" :scopes="$closingStamp['scopes']" :codes="$closingStamp['codes']" />
                                                @else
                                                    —
                                                @endif
                                            </div>
                                        </div>

                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label"><i class="ri-calendar-event-line"></i> Data SICODE</div>
                                            <div class="ops-finish-fact-value">
                                                @if ($hasWorkForm)
                                                    {{ date('d/m/Y H:i:s', strtotime($production->Note->WorkForm->informed_at)) }}
                                                @elseif ($production->partial)
                                                    Não aplica
                                                @else
                                                    —
                                                @endif
                                            </div>
                                        </div>

                                        <div class="ops-finish-fact">
                                            <div class="ops-finish-fact-label"><i class="ri-user-settings-line"></i> Responsável Execução</div>
                                            <div class="ops-finish-fact-value">
                                                @if ($hasWorkForm)
                                                    {{ $production->Note->WorkForm->responsible }}
                                                @elseif ($production->partial)
                                                    {{ optional($production->Note->Partials->last())->responsible ?? '—' }}
                                                @else
                                                    —
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            @if ($five && !$five->is_supervisioned && !$creatingD5)
                                <div class="card">
                                    <div class="card-header">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="ri-file-text-line text-primary"></i> NOTA D5
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        <div class="alert alert-warning border-warning mb-3" role="alert">
                                            <div class="d-flex align-items-start gap-3">
                                                <i class="ri-alert-line text-warning fs-4 mt-1"></i>
                                                <div class="flex-grow-1">
                                                    <h6 class="alert-heading mb-2">
                                                        <i class="ri-information-line me-1"></i>
                                                        Atenção: Conferência Obrigatória das Informações D5
                                                    </h6>
                                                    <p class="mb-2">
                                                        <strong>Antes de encerrar este processo, verifique
                                                            cuidadosamente todas as informações da Nota D5.</strong>
                                                    </p>
                                                    <ul class="mb-2 ps-3">
                                                        <li>Confirme se o <strong>número da D5</strong> está correto
                                                        </li>
                                                        <li>Verifique se a <strong>empresa selecionada</strong>
                                                            corresponde à execução</li>
                                                        <li>Confira os dados de <strong>localização e conjunto</strong>
                                                        </li>
                                                        <li>Revise a <strong>descrição</strong> do apontamento</li>
                                                    </ul>
                                                    <div class="text-danger small fw-semibold">
                                                        <i class="ri-error-warning-line me-1"></i>
                                                        Após o encerramento, não será possível retornar ou alterar estas
                                                        informações.
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row">

                                            <div class="col-md-3">
                                                <label class="form-label">Número da D5 <span
                                                        class="text-danger">*</span></label>
                                                <input type="text" class="form-control border border-secondary"
                                                    wire:model.live.debounce.500ms="five.note_d5" placeholder="Insira o numero da D5"
                                                    @disabled($five->is_supervisioned)>
                                                @error('five.note_d5')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-3">
                                                <label class="form-label">Empresa <span
                                                        class="text-danger">*</span></label>
                                                <select class="form-select border border-secondary"
                                                    wire:model.live="five.company_id" @disabled($five->is_supervisioned)>
                                                    <option value="">Selecione...</option>
                                                    @foreach ($companies as $company)
                                                        <option value="{{ $company->id }}">{{ $company->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('five.company_id')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-3">
                                                <label class="form-label">Motivo D5 <span
                                                        class="text-danger">*</span></label>
                                                <select class="form-select border border-secondary"
                                                    wire:model="five.reason" @disabled(true)>
                                                    <option value="">Selecione...</option>
                                                    @foreach (SelectOptions::getD5Reasons() as $reasonD5)
                                                        <option value="{{ $reasonD5->value }}">{{ $reasonD5->reason }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('five.reason')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-3">
                                                <label class="form-label">Codificação <span
                                                        class="text-danger">*</span></label>
                                                <select class="form-select border border-secondary"
                                                    wire:model="five.codify" @disabled(true)>
                                                    <option value="">Selecione...</option>
                                                    @foreach (SelectOptions::getD5codify() as $codifyD5)
                                                        <option value="{{ $codifyD5->value }}">{{ $codifyD5->reason }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('five.codify')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-3">
                                                <label class="form-label">Local de Instalação <span
                                                        class="text-danger">*</span></label>
                                                <input type="text" class="form-control border border-secondary"
                                                    wire:model="five.loc_install" placeholder=""
                                                    @disabled(true)>
                                                @error('five.loc_install')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-2">
                                                <label class="form-label">Conjunto</label>
                                                <input type="text" class="form-control border border-secondary"
                                                    wire:model="five.conjunto" placeholder="Ex.: 12"
                                                    @disabled($five->is_supervisioned)>
                                                @error('five.conjunto')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-3">
                                                <label class="form-label">Elemento PEP</label>
                                                <input type="text" class="form-control border border-secondary"
                                                    wire:model="five.pep" placeholder="Ex.: PEP-123"
                                                    @disabled($five->is_supervisioned)>
                                                @error('five.pep')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            <div class="col-md-6">
                                                <label class="form-label">Descrição</label>
                                                <textarea rows="3" class="form-control border border-secondary" wire:model="five.description"
                                                    placeholder="Detalhe o apontamento e a correção esperada" @disabled(true)></textarea>
                                                @error('five.description')
                                                    <small class="text-danger">{{ $message }}</small>
                                                @enderror
                                            </div>

                                            @if ($five->is_supervisioned)
                                                <div class="col-md-2">
                                                    <label class="form-label">Despachado em</label>
                                                    <input type="datetime-local"
                                                        class="form-control border border-secondary"
                                                        wire:model.live="five.dispatch_at" disabled>
                                                    @error('five.dispatch_at')
                                                        <small class="text-danger">{{ $message }}</small>
                                                    @enderror
                                                </div>



                                                <div class="col-md-2">
                                                    <label class="form-label">Supervisionado em</label>
                                                    <input type="datetime-local"
                                                        class="form-control border border-secondary"
                                                        wire:model.live="five.supervisioned_at" disabled>
                                                    @error('five.supervisioned_at')
                                                        <small class="text-danger">{{ $message }}</small>
                                                    @enderror
                                                </div>

                                                <div class="col-md-2">
                                                    <label class="form-label">Pago em</label>
                                                    <input type="datetime-local"
                                                        class="form-control border border-secondary"
                                                        wire:model.live="five.payed_at" disabled>
                                                    @error('five.payed_at')
                                                        <small class="text-danger">{{ $message }}</small>
                                                    @enderror
                                                </div>
                                            @endif


                                        </div>
                                    </div>
                                </div>
                            @elseif ($five && $five->is_supervisioned)
                                {{-- BLOCO: Informações da D5 (quando já supervisionada) --}}
                                <div class="card five-info">
                                    <div class="card-header justify-content-between">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="ri-alert-line text-warning"></i> D5 • Informações
                                        </span>

                                        <div class="d-flex align-items-center gap-2">
                                            <span
                                                class="badge rounded-pill bg-success-subtle text-success d-inline-flex align-items-center gap-1">
                                                <i class="ri-check-double-line"></i> Processada
                                            </span>
                                            @if ($five?->note_d5)
                                                <span
                                                    class="badge rounded-pill bg-primary-subtle text-primary">#{{ $five->note_d5 }}</span>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="card-body">
                                        {{-- aviso compacto --}}
                                        <div class="alert alert-info d-flex align-items-start gap-3 mb-3">
                                            <i class="ri-information-line fs-4 mt-1"></i>
                                            <div class="flex-grow-1">
                                                <div class="fw-semibold">Esta nota já possui D5 registrada.</div>
                                                <small class="text-muted">Revise os detalhes e as observações
                                                    abaixo.</small>
                                            </div>
                                        </div>

                                        {{-- highlights em 3 colunas --}}
                                        <div class="row g-3 mb-3">

                                            <div class="col-md-3">
                                                <div class="hi d-flex align-items-start gap-2">
                                                    <div class="hi-ico text-primary"><i class="ri-file-text-line"></i>
                                                    </div>
                                                    <div class="hi-body">
                                                        <div class="hi-k">Nota D5</div>
                                                        <div class="hi-v">{{ $five->note_d5 ?? '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-md-3">
                                                <div class="hi d-flex align-items-start gap-2">
                                                    <div class="hi-ico text-primary"><i
                                                            class="ri-error-warning-line"></i>
                                                    </div>
                                                    <div class="hi-body">
                                                        <div class="hi-k">Motivo</div>
                                                        <div class="hi-v">{{ $five->reason ?? '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-md-3">
                                                <div class="hi d-flex align-items-start gap-2">
                                                    <div class="hi-ico text-primary"><i class="ri-hashtag"></i></div>
                                                    <div class="hi-body">
                                                        <div class="hi-k">Código</div>
                                                        <div class="hi-v">{{ $five->codify ?? '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-md-3">
                                                <div class="hi d-flex align-items-start gap-2">
                                                    <div class="hi-ico text-primary"><i class="ri-map-pin-line"></i>
                                                    </div>
                                                    <div class="hi-body">
                                                        <div class="hi-k">Local de Instalação</div>
                                                        <div class="hi-v text-truncate"
                                                            title="{{ $five?->loc_install }}">
                                                            {{ $five?->loc_install ?? '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-md-3">
                                                <div class="hi d-flex align-items-start gap-2">
                                                    <div class="hi-ico text-primary"><i class="ri-building-line"></i>
                                                    </div>
                                                    <div class="hi-body">
                                                        <div class="hi-k">Empresa</div>
                                                        <div class="hi-v">
                                                            {{ $five?->company?->name ?? '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>

                                            <div class="col-md-3">
                                                <div class="hi d-flex align-items-start gap-2">
                                                    <div class="hi-ico text-primary"><i class="ri-user-line"></i>
                                                    </div>
                                                    <div class="hi-body">
                                                        <div class="hi-k">Usuario</div>
                                                        <div class="hi-v">
                                                            {{ $five?->name ?? '—' }}</div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- datas/status em chips --}}
                                        <div class="d-flex flex-wrap gap-2 mb-3">
                                            <span class="chip">
                                                <i class="ri-calendar-line"></i>
                                                Criada:
                                                {{ $five->created_at ? $five->created_at?->format('d/m/Y H:i:s') : '—' }}
                                            </span>
                                            <span class="chip">
                                                <i class="ri-calendar-line"></i>
                                                Despachado em:
                                                {{ $five->dispatched_at ? $five->dispatched_at?->format('d/m/Y H:i:s') : '—' }}
                                            </span>
                                            <span class="chip">
                                                <i class="ri-time-line"></i>
                                                Concluído Em:
                                                {{ $five->completed_at ? $five->completed_at?->format('d/m/Y H:i:s') : '—' }}
                                            </span>
                                            <span class="chip chip-ok">
                                                <i class="ri-shield-check-line"></i> Status: Finalizado
                                            </span>
                                        </div>

                                        {{-- observações (se houver) --}}
                                        @if ($five->description)
                                            <div class="obs">
                                                <div class="d-flex align-items-center gap-2 mb-2">
                                                    <i class="ri-chat-3-line text-primary"></i>
                                                    <span class="fw-semibold">Observações</span>
                                                </div>
                                                <div class="obs-box">
                                                    {!! nl2br(e($five?->description)) !!}
                                                </div>
                                            </div>
                                        @endif


                                        @if ($files = $five->EvidenceFiles)
                                            <div class="obs">
                                                <div class="d-flex align-items-center gap-2 mb-2">
                                                    <i class="ri-file-3-line text-primary"></i>
                                                    <span class="fw-semibold">Arquivos Evidências</span>
                                                </div>
                                                <div class="obs-box">
                                                    <x-files.attachments :files="$files" :downloadAction="'downloadFile'"
                                                        :showHeader="false" :card="false" />
                                                </div>
                                            </div>
                                        @endif

                                        {{-- =======================
                                         HISTÓRICO DE PRODUÇÃO
                                         (somente quando $five)
                                    ======================== --}}
                                        @if ($five->productions && $five->productions->count())
                                            <div class="mt-4">
                                                <div class="d-flex align-items-center gap-2 mb-2">
                                                    <i class="ri-history-line text-primary"></i>
                                                    <h6 class="m-0">Histórico de Produção</h6>
                                                </div>

                                                <div class="five-timeline">
                                                    @foreach ($five->productions as $p)
                                                        @php
                                                            $userName = $p->User->name ?? 'Usuário';
                                                            $serviceName = $p->Service->service ?? 'Serviço';
                                                            $doneAt = $p->completed_at
                                                                ? $p->completed_at->format('d/m/Y H:i')
                                                                : '—';
                                                            $conclusion =
                                                                data_get($p->analise, 'conclusion') ??
                                                                'Conclusão não informada';
                                                            $info = trim((string) data_get($p->analise, 'info', ''));
                                                        @endphp

                                                        <div class="five-tl-item">
                                                            <div class="five-tl-dot"></div>
                                                            <div class="five-tl-card">
                                                                <div
                                                                    class="five-tl-head d-flex flex-wrap align-items-center justify-content-between">
                                                                    <div class="d-flex align-items-center gap-2">
                                                                        <span class="five-tl-badge">
                                                                            <i class="ri-user-3-line"></i>
                                                                            {{ $userName }}
                                                                        </span>
                                                                        <span class="five-tl-badge five-tl-badge-alt">
                                                                            <i class="ri-briefcase-line"></i>
                                                                            {{ $serviceName }}
                                                                        </span>
                                                                    </div>
                                                                    <div class="five-tl-date">
                                                                        <i class="ri-time-line"></i>
                                                                        {{ $doneAt }}
                                                                    </div>
                                                                </div>

                                                                <div class="five-tl-title">
                                                                    {{ $conclusion }}
                                                                </div>

                                                                @if ($info !== '')
                                                                    <div class="five-tl-text">
                                                                        {!! nl2br(e($info)) !!}
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                        {{-- ====== FIM HISTÓRICO ====== --}}

                                    </div>
                                </div>

                            {{-- Fica montado enquanto $creatingD5: o upload dos anexos precisa existir até o evidenceSaved fechar o modal. --}}
                            @elseif ($creatingD5 || $this->canCreateD5)
                                <div class="card" data-tour="medicaoencerrar.d5">
                                    <div class="card-header justify-content-between">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="ri-file-text-line text-primary"></i>
                                            Criar D5
                                        </span>
                                        @if ($creatingD5)
                                            <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="cancelCreateD5">
                                                <i class="ri-close-line me-1"></i> Cancelar criação
                                            </button>
                                        @endif
                                    </div>
                                    <div class="card-body">
                                        @if (!$creatingD5)
                                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                                                <div class="close-help m-0">
                                                    O fiscal encerrou esta atividade sem solicitar a D5? Crie a D5 por aqui: ela só é cadastrada
                                                    quando você <strong>encerrar</strong> e segue para a empreiteira como no 1º ciclo.
                                                </div>
                                                <button type="button" class="btn btn-primary" wire:click="startCreateD5">
                                                    <i class="ri-add-circle-line me-1"></i> Criar D5
                                                </button>
                                            </div>
                                        @else
                                            {{-- ETAPA 1: quem encerrou a atividade anterior --}}
                                            <div @class(['d-none' => $d5Stage !== 'fiscal'])>
                                                <div class="row g-3">
                                                    <div class="col-md-6">
                                                        <label class="form-label">Fiscal que encerrou a atividade <span class="close-required">*</span></label>
                                                        <select class="form-select border border-secondary @error('d5Fiscal') is-invalid @enderror"
                                                            wire:model.live="d5Fiscal">
                                                            <option value="">Selecione...</option>
                                                            <option value="{{ \App\Services\Payment\PaymentD5CreationService::NO_FISCAL }}">Nenhum (não houve fiscal na atividade anterior)</option>
                                                            @foreach ($this->d5FiscalOptions as $fiscalOption)
                                                                <option value="{{ $fiscalOption['id'] }}">
                                                                    {{ $fiscalOption['user'] }}@if ($fiscalOption['completed_at']) — encerrou em {{ $fiscalOption['completed_at'] }}@endif
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                        @error('d5Fiscal')
                                                            <small class="text-danger">{{ $message }}</small>
                                                        @enderror
                                                    </div>
                                                </div>
                                                <div class="d-flex justify-content-end mt-3">
                                                    <button type="button" class="btn btn-primary" wire:click="confirmD5Fiscal"
                                                        wire:loading.attr="disabled" wire:target="confirmD5Fiscal">
                                                        Próximo <i class="ri-arrow-right-line ms-1"></i>
                                                    </button>
                                                </div>
                                            </div>

                                            {{-- ETAPA 2: dados da D5 (mantida montada, só oculta, para não perder os anexos já selecionados) --}}
                                            <div @class(['d-none' => $d5Stage !== 'form'])>
                                                <div class="close-alert-inline mb-3">
                                                    <i class="ri-information-line fs-5"></i>
                                                    <div>
                                                        A D5 só será cadastrada ao <strong>ENCERRAR</strong>. Confira todos os dados: depois do encerramento
                                                        não será possível alterá-los.
                                                    </div>
                                                </div>
                                                <div class="row g-3">
                                                    <div class="col-md-3">
                                                        <label class="form-label">Número da D5 <span class="close-required">*</span></label>
                                                        <input type="text" class="form-control border border-secondary"
                                                            wire:model.live.debounce.500ms="newD5.note_d5" placeholder="Insira o número da D5">
                                                        @error('newD5.note_d5') <small class="text-danger">{{ $message }}</small> @enderror
                                                    </div>
                                                    <div class="col-md-3">
                                                        <label class="form-label">Empresa <span class="close-required">*</span></label>
                                                        <select class="form-select border border-secondary" wire:model.live="newD5.company_id">
                                                            <option value="">Selecione...</option>
                                                            @foreach ($companies as $company)
                                                                <option value="{{ $company->id }}">{{ $company->name }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('newD5.company_id') <small class="text-danger">{{ $message }}</small> @enderror
                                                    </div>
                                                    <div class="col-md-3">
                                                        <label class="form-label">Motivo <span class="close-required">*</span></label>
                                                        <select class="form-select border border-secondary" wire:model.live="newD5.reason">
                                                            <option value="">Selecione...</option>
                                                            @foreach (SelectOptions::getD5Reasons() as $reasonD5)
                                                                <option value="{{ $reasonD5->value }}">{{ $reasonD5->reason }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('newD5.reason') <small class="text-danger">{{ $message }}</small> @enderror
                                                    </div>
                                                    <div class="col-md-3">
                                                        <label class="form-label">Código <span class="close-required">*</span></label>
                                                        <select class="form-select border border-secondary" wire:model.live="newD5.codify">
                                                            <option value="">Selecione...</option>
                                                            @foreach (SelectOptions::getD5codify() as $codifyD5)
                                                                <option value="{{ $codifyD5->value }}">{{ $codifyD5->reason }}</option>
                                                            @endforeach
                                                        </select>
                                                        @error('newD5.codify') <small class="text-danger">{{ $message }}</small> @enderror
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Local de Instalação <span class="close-required">*</span></label>
                                                        <input type="text" class="form-control border border-secondary"
                                                            wire:model.live.debounce.500ms="newD5.loc_install" placeholder="Ex.: 708-EP-00459941">
                                                        @error('newD5.loc_install') <small class="text-danger">{{ $message }}</small> @enderror
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">Conjunto</label>
                                                        <input type="text" class="form-control border border-secondary"
                                                            wire:model="newD5.conjunto" placeholder="Ex.: 12">
                                                    </div>
                                                    <div class="col-md-4">
                                                        <label class="form-label">PEP</label>
                                                        <input type="text" class="form-control border border-secondary"
                                                            wire:model="newD5.pep" placeholder="Ex.: PEP-123">
                                                    </div>
                                                    <div class="col-md-12">
                                                        <label class="form-label">Observações da D5</label>
                                                        <textarea class="form-control border border-secondary" rows="4" wire:model="newD5.description"
                                                            placeholder="Descreva os apontamentos da D5"></textarea>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="card mb-0">
                                                            <div class="card-header justify-content-between">
                                                                <span class="d-inline-flex align-items-center gap-2">
                                                                    <i class="ri-upload-cloud-2-line text-primary"></i>
                                                                    Anexar Arquivos na D5
                                                                </span>
                                                            </div>
                                                            <div class="card-body p-0">
                                                                @livewire('files.evidence.upload-evidence', ['type' => 'PRE_OBRA', 'origin' => $origin])
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <div class="close-alert-inline h-100">
                                                            <i class="ri-information-line fs-5"></i>
                                                            <div>
                                                                <div class="fw-bold mb-1">Informação</div>
                                                                <p class="m-0">Os arquivos anexados aqui ficam visíveis internamente, apenas na D5 em questão.</p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="d-flex justify-content-start mt-3">
                                                    <button type="button" class="btn btn-outline-secondary" wire:click="backToD5Fiscal">
                                                        <i class="ri-arrow-left-line me-1"></i> Voltar
                                                    </button>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif


                            <div class="card">
                                <div class="card-header justify-content-between">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <i class="ri-checkbox-circle-line text-success"></i>
                                        Parâmetros de Encerramento
                                    </span>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-md-4" data-tour="medicaoencerrar.resultado">
                                            <label for="resultado" class="form-label">Resultado <span
                                                    class="close-required">*</span></label>
                                            <select id="resultado"
                                                class="form-select border border-secondary @error('analise.conclusion') is-invalid @enderror"
                                                wire:model.live="analise.conclusion">
                                                <option value="">Selecione...</option>
                                                <x-conclusion-options list="pagamento" :current="data_get($analise, 'conclusion')" />
                                            </select>
                                            @error('analise.conclusion')
                                                <small class="text-danger">{{ $message }}</small>
                                            @enderror
                                            @if (!data_get($analise, 'conclusion'))
                                                <div class="close-help text-danger">Selecione um resultado para encerrar.</div>
                                            @endif
                                        </div>

                                        @if ($this->hasMultipleCloseFinalScopes())
                                            <div class="col-md-8">
                                                <label class="form-label">Escopo a encerrar <span class="close-required">*</span></label>
                                                <div class="d-flex flex-wrap gap-3 rounded border bg-light p-3">
                                                    @foreach ($this->closeFinalScopeOptions() as $scopeOption)
                                                        <label class="form-check d-flex align-items-center gap-2 m-0">
                                                            <input class="form-check-input" type="checkbox"
                                                                wire:model.live="closeFinalScopeSelections.{{ $scopeOption['scope'] }}">
                                                            <span class="badge {{ $scopeOption['class'] }}">{{ $scopeOption['label'] }}</span>
                                                        </label>
                                                    @endforeach
                                                </div>
                                                @if (!$this->hasValidCloseFinalScopeSelection())
                                                    <div class="close-help text-danger">Selecione ao menos um escopo.</div>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            </div>

                            {{-- Carta de pagamento (docs/pagamento/CARTA_DE_PAGAMENTO.md): regra em PaymentLetterService. --}}
                            @php $letterPlan = $this->paymentLetterPlan; @endphp
                            @if ($letterPlan)
                                <div class="card" data-tour="medicao.carta">
                                    <div class="card-header justify-content-between">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="ri-mail-check-line text-primary" aria-hidden="true"></i>
                                            Carta de pagamento
                                            @if (\App\Services\Payment\Letters\PaymentLetterService::required())
                                                <span class="close-required">*</span>
                                            @else
                                                <span class="text-muted fw-normal small">(opcional por ora)</span>
                                            @endif
                                        </span>
                                        <span class="d-inline-flex flex-wrap gap-2">
                                        @if ($letterPlan['staged'] ?? null)
                                            <x-ops.badge tone="green" icon="ri-mail-check-line" label="Carta associada em lote" hint="A carta já foi associada pela pilha (Cartas em lote)" />
                                        @endif
                                        @if ($letterPlan['mode'] === 'attach_retain')
                                            <x-ops.badge tone="amber" label="Retida pela D5" hint="A parceira só vê a carta quando a Medição encerrar a D5" />
                                        @elseif ($letterPlan['mode'] === 'release_retained')
                                            <x-ops.badge tone="green" label="Será liberada agora" hint="A carta retida no 1º ciclo é liberada para a parceira neste encerramento" />
                                        @else
                                            <x-ops.badge tone="blue" label="Liberada ao encerrar" hint="A parceira pode baixar a carta logo após o encerramento" />
                                        @endif
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        @if ($staged = $letterPlan['staged'] ?? null)
                                            <div class="close-alert-inline mb-3" data-tour="medicao.carta-lote">
                                                <i class="ri-mail-check-line fs-5" aria-hidden="true"></i>
                                                <div>
                                                    <p class="m-0">Carta associada em lote: <strong>{{ $staged->original_name }}</strong>, em {{ $staged->attached_at->format('d/m/Y H:i') }} por {{ $staged->AttachedBy?->name ?? '—' }}.</p>
                                                    <p class="m-0 mt-1">
                                                        @if ($paymentLetterFile)
                                                            O arquivo anexado abaixo substitui esta carta ao encerrar.
                                                        @elseif ($noPaymentLetter)
                                                            Com "Não há carta" marcado, esta carta é descartada ao encerrar.
                                                        @else
                                                            Ao encerrar, é esta a carta usada{{ $letterPlan['mode'] === 'attach_retain' ? ' (retida até o encerramento da D5)' : ' e liberada para a parceira' }}. Para trocar, anexe outra abaixo.
                                                        @endif
                                                    </p>
                                                </div>
                                            </div>
                                        @endif
                                        @if ($letterPlan['mode'] === 'release_retained')
                                            <div class="close-alert-inline">
                                                <i class="ri-lock-unlock-line fs-5" aria-hidden="true"></i>
                                                <div>
                                                    @foreach ($letterPlan['retained'] as $retained)
                                                        <p class="m-0">Carta <strong>{{ $retained->original_name }}</strong>, anexada em {{ $retained->attached_at->format('d/m/Y H:i') }} por {{ $retained->AttachedBy?->name ?? '—' }}.</p>
                                                    @endforeach
                                                    <p class="m-0 mt-1">Ao encerrar, ela fica disponível para a parceira com a data de hoje.</p>
                                                </div>
                                            </div>
                                        @else
                                            <p class="close-help mt-0 mb-3">
                                                @if ($letterPlan['mode'] === 'attach_retain')
                                                    Esta medição despacha uma D5: a carta fica guardada e só é liberada para a parceira quando a Medição encerrar a D5.
                                                @else
                                                    A carta fica disponível para a parceira dona do {{ $production->partial ? 'informe parcial' : 'informe' }} assim que você encerrar.
                                                @endif
                                                O arquivo é assinado (SHA-256) ao anexar.
                                            </p>
                                            <div class="row g-3">
                                                <div class="col-md-6" data-tour="medicao.carta-arquivo">
                                                    <span class="form-label d-block">Arquivo da carta</span>
                                                    <x-ops.dropzone model="paymentLetterFile" :files="$paymentLetterFile" accept=".pdf,.jpg,.jpeg,.png"
                                                        hint="PDF, JPG ou PNG, até 20 MB" :disabled="$noPaymentLetter" />
                                                </div>
                                                <div class="col-md-6" data-tour="medicao.carta-sem">
                                                    <div class="form-check mb-2">
                                                        <input class="form-check-input" type="checkbox" id="noPaymentLetter" wire:model.live="noPaymentLetter">
                                                        <label class="form-check-label" for="noPaymentLetter">Não há carta de pagamento</label>
                                                    </div>
                                                    @if ($noPaymentLetter)
                                                        <label class="form-label" for="noPaymentLetterReason">Motivo <span class="close-required">*</span></label>
                                                        <textarea id="noPaymentLetterReason" rows="3" class="form-control border border-secondary" maxlength="2000"
                                                            wire:model.live.debounce.500ms="noPaymentLetterReason" placeholder="Explique por que esta medição não tem carta (fica registrado para auditoria)."></textarea>
                                                        <div class="close-help">Mínimo de {{ \App\Services\Payment\Letters\PaymentLetterService::MIN_REASON }} caracteres ({{ mb_strlen(trim($noPaymentLetterReason)) }} até agora).</div>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif

                            <div class="card">
                                <div class="card-header justify-content-between">
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <i class="ri-message-3-line text-primary"></i>
                                        Observações
                                    </span>
                                </div>
                                <div class="card-body">
                                    <div class="row g-3">
                                        <div class="col-12">
                                            <label for="info" class="form-label">
                                                Observação
                                                <span class="fw-bold">
                                                    <i class="ri-file-copy-line copyButton" data-id="infoTextArea2"
                                                        style="cursor:pointer;"></i>
                                                </span>
                                            </label>
                                            <textarea id="infoTextArea2" rows="5" class="form-control border border-secondary"
                                                wire:model="analise.info" placeholder="{{ $production?->partial ? 'Contextualize a medição da parcial ou demais observações.' : 'Contextualize a medição, liberação de D5 ou demais observações.' }}"></textarea>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <x-ops.finish-steps :steps="$this->finishSteps" />

                            @php $canFinish = $this->canCloseFinish; @endphp
                            <x-ops.finish-bar :steps="$this->finishSteps">
                                <button type="button" class="btn btn-secondary" wire:click.prevent="saveForm()">
                                    <i class="ri-save-3-line me-1"></i> SALVAR
                                </button>

                                <button type="button" class="btn btn-info" wire:click.prevent="waitingForm()">
                                    <i class="ri-time-line me-1"></i> ESPERAR
                                </button>

                                <button type="button" class="btn btn-warning"
                                    wire:click="$dispatchTo('components.pausenote.pausenote2', 'stop_note', [{{ $production }}])">
                                    <i class="ri-pause-line me-1"></i> PAUSAR
                                </button>

                                <button type="button" class="btn btn-success" wire:click.prevent="to_finish()"
                                    @disabled(!$canFinish) wire:loading.attr="disabled" wire:target="to_finish">
                                    <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="to_finish"></span>
                                    <i class="ri-checkbox-circle-line me-1"></i> ENCERRAR
                                </button>
                            </x-ops.finish-bar>
                        </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Livewire Components --}}
    @livewire('components.pausenote.pausenote2', key('PauseNotes2'))
</div>
