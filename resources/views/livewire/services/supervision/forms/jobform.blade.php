@php
    use App\Helpers\SelectOptions;
@endphp

<div>

<div wire:ignore.self class="modal fade ops-modal supervision-close-modal" id="formProductionModal" tabindex="-1" data-tour-modal="fiscalizacao-encerrar" aria-labelledby="formProductionModalLabel"
    aria-hidden="true">
    <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
        @if ($production)
            @php
                $closeNote = $closeNoteDetails;
                $hasD5Reason = !empty($return['reason'] ?? null);
                $requiresD5Fields = (string) ($d5 ?? '') === '1'
                    && !($production->partial ?? false)
                    && !($production->dfive ?? false);
                $isRequestingD5OnFirstClose = !$production->partial
                    && !$production->dfive
                    && (string) ($d5 ?? '') === '1';
                $hasConclusion = !empty($analise['conclusion'] ?? null);
                $showCloseForm = $production->partial || $isRi || $production->dfive || $five || $closeStage === 'close';
                $isInRevision = (bool) ($production->Note->WorkForm?->rejected);
                $scopeBadge = collect($closeNote['scopeBadges'] ?? [])->first() ?? ['label' => 'Geral', 'class' => 'text-bg-success'];
                $scopeLabel = $scopeBadge['label'] ?? 'Geral';
                $scopeClass = $scopeBadge['class'] ?? 'text-bg-success';
            @endphp

            <div class="modal-content h-100">
                <div class="modal-header">
                    <h5 class="modal-title" id="formProductionModalLabel">
                        <span class="modal-eyebrow">Fiscalização</span>
                        {{ mb_strtoupper($production->Service->service) }} • Nota/OV {{ $closeNote['note'] ?? $production->Note->note }}
                        <span class="badge {{ $closeNote['typeClass'] ?? 'text-bg-secondary' }}">{{ $closeNote['type'] ?? '---' }}</span>
                        <span class="badge {{ $scopeClass }}">ESCOPO: {{ $scopeLabel }}</span>
                        <span class="w-100 small fw-normal text-white-50">Município: {{ $closeNote['municipio'] ?? '---' }} • Rubrica: {{ $closeNote['rubrica'] ?? '---' }}</span>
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
                                <div class="ops-finish-lead">
                                    <div>
                                        <div class="ops-finish-fact-label">Nota/OV</div>
                                        <div class="ops-finish-lead-number">{{ $closeNote['note'] ?? '---' }}</div>
                                        <div class="ops-finish-lead-text">{{ $closeNote['description'] ?? '---' }}</div>
                                    </div>
                                    <span class="badge {{ $closeNote['typeClass'] ?? 'text-bg-secondary' }} fs-6">
                                        {{ $closeNote['type'] ?? '---' }}
                                    </span>
                                </div>

                                <div class="ops-finish-facts">
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-list-ordered"></i> Ordens</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['orders'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-map-pin-line"></i> Município</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['municipio'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-price-tag-3-line"></i> Rubrica</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['rubrica'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-archive-line"></i> Material</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['material'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-calendar-check-line"></i> Data informada</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['date'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-calendar-event-line"></i> Data SICODE</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['sicodeDate'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-user-settings-line"></i> Responsável execução</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['responsible'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-building-line"></i> Empresa</div>
                                        <div class="ops-finish-fact-value">{{ $closeNote['company'] ?? '---' }}</div>
                                    </div>
                                    <div class="ops-finish-fact">
                                        <div class="ops-finish-fact-label"><i class="ri-focus-3-line"></i> Escopo fiscalizado</div>
                                        <div class="ops-finish-fact-value">
                                            @foreach (($closeNote['scopeBadges'] ?? []) as $scopeBadge)
                                                <span class="badge {{ $scopeBadge['class'] ?? 'text-bg-secondary' }} mb-1">{{ $scopeBadge['label'] ?? 'Geral' }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        @if ($production->partial)
                            <div class="close-alert-inline mb-3">
                                <i class="ri-information-line fs-5"></i>
                                <div>
                                    <div class="fw-bold mb-1">Encerramento parcial</div>
                                    <p class="m-0">Informe parcial não tem D5. A conclusão é <strong>Fiscalizado de Acordo</strong> (segue para medição) ou <strong>Rejeitar Informe</strong>.</p>
                                </div>
                            </div>
                        @endif

                        {{-- BLOCO: Decisão D5 --}}
                        @if ($isRi && !$five && !$production->partial)
                            <div class="close-alert-inline mb-3" data-tour="encerrar.pedido">
                                <i class="ri-arrow-go-back-line fs-5"></i>
                                <div>
                                    <div class="fw-bold mb-1">Resolução de retorno interno</div>
                                    <p class="m-0">Esta fiscalização corrige um RI: não tem D5. Ao encerrar, o RI segue para a validação de quem pediu.</p>
                                </div>
                            </div>
                        @endif

                        {{-- Resolução de RI não tem D5 (só o fluxo normal pergunta). --}}
                        @if (!$five && !$production->partial && !$isRi)
                            {{-- ETAPA 1: Este informe precisa de D5? --}}
                            @if ($closeStage === 'question')
                                <div class="card" data-tour="fiscalizacaoencerrar.d5">
                                    <div class="card-header justify-content-between">
                                        <span class="d-inline-flex align-items-center gap-2">
                                            <i class="ri-alert-line text-warning"></i>
                                            Este informe precisa de Nota D5?
                                        </span>
                                    </div>
                                    <div class="card-body">
                                        <p class="text-muted mb-3">Responda para continuar. Os demais campos da fiscalização aparecem depois desta resposta.</p>
                                        <div class="d-flex gap-2 flex-wrap">
                                            <button type="button" class="btn btn-warning px-4" wire:click="answerD5('1')"
                                                wire:loading.attr="disabled" wire:target="answerD5">
                                                <i class="ri-error-warning-line me-1"></i> SIM, precisa de D5
                                            </button>
                                            <button type="button" class="btn btn-success px-4" wire:click="answerD5('0')"
                                                wire:loading.attr="disabled" wire:target="answerD5">
                                                <i class="ri-checkbox-circle-line me-1"></i> NÃO, sem D5
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            @else
                                <div class="close-alert-inline mb-3 d-flex align-items-center justify-content-between gap-3">
                                    <div>
                                        <span class="fw-bold">Necessidade de D5:</span>
                                        @if ((string) $d5 === '1')
                                            <span class="badge text-bg-warning">SIM</span>
                                        @else
                                            <span class="badge text-bg-success">NÃO</span>
                                        @endif
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" wire:click="backToD5Question"
                                        wire:loading.attr="disabled" wire:target="backToD5Question">
                                        <i class="ri-arrow-go-back-line me-1"></i> Alterar decisão
                                    </button>
                                </div>
                            @endif

                            {{-- ETAPA 2: dados da D5 (mantido montado, só oculto, para não perder os anexos já selecionados) --}}
                            @if ((string) $d5 === '1')
                                <div @class(['d-none' => $closeStage !== 'd5'])>
                                    <div class="card">
                                        <div class="card-header justify-content-between">
                                            <span class="d-inline-flex align-items-center gap-2">
                                                <i class="ri-alert-line text-warning"></i>
                                                Dados da D5
                                            </span>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-3">
                                            <div class="col-md-4">
                                                <label class="form-label">Motivo @if ($requiresD5Fields)<span class="close-required">*</span>@endif</label>
                                                <select class="form-select border border-secondary"
                                                    wire:model.live="return.reason">
                                                    <option value="" selected>Selecione</option>
                                                    @foreach (SelectOptions::getD5Reasons() as $reasonD5)
                                                        <option value="{{ $reasonD5->value }}">{{ $reasonD5->reason }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if ($requiresD5Fields && !$hasD5Reason)
                                                    <div class="close-help text-danger">Obrigatório para criar D5 com pendência.</div>
                                                @endif
                                            </div>

                                            <div class="col-md-4">
                                                <label class="form-label">Codigo @if ($requiresD5Fields)<span class="close-required">*</span>@endif</label>
                                                <select class="form-select border border-secondary"
                                                    wire:model.live="return.codify">
                                                    <option value="" selected>Selecione</option>
                                                    @foreach (SelectOptions::getD5codify() as $codifyD5)
                                                        <option value="{{ $codifyD5->value }}">{{ $codifyD5->reason }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @if ($requiresD5Fields && empty($return['codify'] ?? null))
                                                    <div class="close-help text-danger">Obrigatório para criar D5 com pendência.</div>
                                                @endif
                                            </div>
                                            <div class="col-md-4">
                                                <label class="form-label">Local Instalação @if ($requiresD5Fields)<span class="close-required">*</span>@endif</label>
                                                <input type="text" class="form-control border border-secondary"
                                                    wire:model.live.debounce.500ms="return.loc_install"
                                                    placeholder="Ex.: 708-EP-00459941" @disabled($return['loc_install'] ?? false)>

                                            </div>

                                            <div class="col-md-12">
                                                <label class="form-label">Observações da D5</label>
                                                <textarea class="form-control border border-secondary" rows="4" wire:model.live.debounce.500ms="return.description"
                                                    placeholder="Descreva os apontamentos da D5"></textarea>
                                            </div>

                                            <div class="row my-3">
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
                                                            <p class="m-0">Os Arquivos Anexados aqui, somente estará
                                                                visível internamente para na D5 em questão.</p>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            </div>
                                            @if ($closeStage === 'd5')
                                                <div class="d-flex justify-content-between mt-3">
                                                    <button type="button" class="btn btn-outline-secondary" wire:click="backToD5Question">
                                                        <i class="ri-arrow-left-line me-1"></i> Voltar
                                                    </button>
                                                    <button type="button" class="btn btn-primary" wire:click="nextFromD5"
                                                        wire:loading.attr="disabled" wire:target="nextFromD5">
                                                        Próximo <i class="ri-arrow-right-line ms-1"></i>
                                                    </button>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @elseif ($five)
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
                                            <div class="hi-ico text-primary"><i class="ri-focus-3-line"></i></div>
                                            <div class="hi-body">
                                                <div class="hi-k">Escopos da D5</div>
                                                <div class="hi-v">
                                                    @foreach (($closeNote['scopeBadges'] ?? []) as $scopeBadge)
                                                        <span class="badge {{ $scopeBadge['class'] ?? 'text-bg-secondary' }} me-1 mb-1">{{ $scopeBadge['label'] ?? 'Geral' }}</span>
                                                    @endforeach
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                        <div class="col-md-3">
                                            <div class="hi d-flex align-items-start gap-2">
                                                <div class="hi-ico text-primary"><i class="ri-error-warning-line"></i>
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
                                                <div class="hi-ico text-primary"><i class="ri-map-pin-line"></i></div>
                                                <div class="hi-body">
                                                    <div class="hi-k">Local de Instalação</div>
                                                    <div class="hi-v text-truncate" title="{{ $five->loc_install }}">
                                                        {{ $five->loc_install ?? '—' }}</div>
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
                                                        {{ $five->company->name ?? '—' }}</div>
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
                                                        {{ $five->name ?? '—' }}</div>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="hi d-flex align-items-start gap-2">
                                                <div class="hi-ico text-primary"><i class="ri-message-3-line"></i>
                                                </div>
                                                <div class="hi-body">
                                                    <div class="hi-k">Observação</div>
                                                    <div class="hi-v">

                                                        {!! nl2br(e($five->description)) !!}
                                                    </div>
                                                </div>
                                            </div>

                                        </div>
                                    </div>

                                    {{-- datas/status em chips --}}
                                    <div class="d-flex flex-wrap gap-2 mb-3">
                                        <span class="chip">
                                            <i class="ri-calendar-line"></i>
                                            Criada:
                                            {{ $five->created_at ? $five->created_at->format('d/m/Y H:i:s') : '—' }}
                                        </span>
                                        <span class="chip">
                                            <i class="ri-calendar-line"></i>
                                            Despachado em:
                                            {{ $five->dispatched_at ? $five->dispatched_at->format('d/m/Y H:i:s') : '—' }}
                                        </span>
                                        <span class="chip">
                                            <i class="ri-time-line"></i>
                                            Concluído Em:
                                            {{ $five->completed_at ? $five->completed_at->format('d/m/Y H:i:s') : '—' }}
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
                                                <span class="fw-semibold">Observações Empreiteira </span>
                                            </div>
                                            <div class="obs-box">
                                                {{ $five?->Comments?->last()?->message ?? 'Nenhuma Observação' }}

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
                                                        $scopeBadges = $this->timelineScopeBadgesForProduction($p);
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
                                                                    @foreach ($scopeBadges as $scopeBadge)
                                                                        <span class="badge {{ $scopeBadge['class'] }}"
                                                                            title="{{ $scopeBadge['title'] }}">
                                                                            {{ $scopeBadge['label'] }}
                                                                        </span>
                                                                    @endforeach
                                                                </div>
                                                                <div class="five-tl-date">
                                                                    <i class="ri-time-line"></i> {{ $doneAt }}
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


                        @endif

                        @if ($isInRevision)
                            <div class="alert alert-warning shadow-sm border-0 rounded-3 mb-3">
                                <div class="d-flex align-items-start gap-2">
                                    <i class="ri-error-warning-line fs-5 mt-1"></i>
                                    <div class="w-100">
                                        <h6 class="mb-2">Informe em revisão</h6>
                                        <p class="mb-2">Este informe foi retornado e está em revisão. A finalização permanece liberada.</p>

                                        <div class="small">
                                            <div><strong>Por quê:</strong> {{ $lastReturnwork->category ?? 'Não informado' }}</div>
                                            <div class="mt-1"><strong>Motivo:</strong></div>
                                            <div class="p-2 bg-light rounded border mt-1">
                                                {!! nl2br(e($lastReturnwork->text_obs ?? 'Não informado')) !!}
                                            </div>
                                            <div class="mt-2 text-muted">
                                                Último retorno:
                                                {{ $lastReturnwork?->created_at?->format('d/m/Y H:i') ?? '-' }}
                                                por {{ $lastReturnwork->User->name ?? 'Sistema' }}
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        @endif

                        @if ($showCloseForm)
                        {{-- BLOCO: Encerramento / Métricas --}}
                        <div class="card">
                            <div class="card-header justify-content-between">
                                <span class="d-inline-flex align-items-center gap-2">
                                    <i class="ri-checkbox-circle-line text-success"></i>
                                    Parâmetros de Encerramento
                                </span>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-md-3">
                                        <label class="form-label">Postes</label>
                                        <input type="number" min="0"
                                            class="form-control border border-secondary"
                                            wire:model.live.debounce.500ms="analise.postes" placeholder="0">
                                    </div>

                                    <div class="col-md-4" data-tour="fiscalizacaoencerrar.conclusao">
                                        <label class="form-label">Conclusão <span class="close-required">*</span></label>
                                        <select class="form-select border border-secondary"
                                            wire:model.live="analise.conclusion" @disabled($isRequestingD5OnFirstClose)>
                                            <option value="" selected>Selecione</option>
                                            @if ($production->partial)
                                                <x-conclusion-options list="fiscalizacao_parcial" />
                                            @else
                                                @foreach (($production->dfive ? SelectOptions::getD5ReturnSupervisionEnd() : SelectOptions::getSupervisionEnd()) as $supEnd)
                                                    @continue($isRequestingD5OnFirstClose && $supEnd->value !== 'FISCALIZADO COM PENDENCIAS')
                                                    @continue(!$production->dfive && !$isRequestingD5OnFirstClose && $supEnd->value === 'FISCALIZADO COM PENDENCIAS')
                                                    <option value="{{ $supEnd->value }}">{{ $supEnd->reason }}</option>
                                                @endforeach
                                            @endif
                                        </select>
                                        @if ($production->partial)
                                            <div class="close-help text-warning fw-bold">
                                                Informe parcial: Fiscalizado de Acordo segue para medição; Rejeitar Informe devolve o informe. Não há D5.
                                            </div>
                                        @elseif ($isRequestingD5OnFirstClose)
                                            <div class="close-help text-warning fw-bold">
                                                D5 solicitada: a conclusão fica travada em Fiscalizado Com Pendências. Para mudar, use Alterar decisão no topo.
                                            </div>
                                        @elseif ($production->dfive)
                                            <div class="close-help text-warning fw-bold">
                                                Retorno D5: Resolvido encerra a D5; Não Resolvido devolve a D5 para a empreiteira.
                                            </div>
                                        @else
                                            <div class="close-help text-muted">
                                                Sem D5: Fiscalizado Com Pendências não fica disponível.
                                            </div>
                                        @endif
                                        @if (!$hasConclusion)
                                            <div class="close-help text-danger">Selecione uma conclusão.</div>
                                        @endif
                                    </div>

                                    <div class="col-md-5">
                                        <label class="form-label">Fiscalização por fotos da parceira? <span class="close-required">*</span></label>
                                        <select class="form-select border border-secondary"
                                            wire:model.live="supervisionByPartnerPhotos">
                                            <option value="" selected>Selecione</option>
                                            <option value="1">SIM</option>
                                            <option value="0">NÃO</option>
                                        </select>
                                    </div>

                                    @if ($production->dfive)
                                        <div class="col-md-5">
                                            <div class="close-alert-inline">
                                                <i class="ri-error-warning-line fs-5"></i>
                                                <div>
                                                    <div class="fw-bold mb-1">Informação para encerramento D5</div>
                                                    <p>Ao selecionar <strong>NÃO RESOLVIDO</strong>, a D5 retornará automáticamente para a
                                                        empreiteira.</p>
                                                    <p>Nesse caso, pedimos para que <strong>detalhe o motivo</strong> de não ter sido resolvida no
                                                        campo Observações no final deste formulário. E assim será gerado
                                                        histórico das tratativas desta D5. Conforme exibido no histórico
                                                        de produção.</p>
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>

                        @if ($this->adsDeliveryRequired())
                            @livewire('services.supervision.forms.ads-delivery', ['productionId' => $production->id, 'workReportId' => $this->adsWorkReport()->id], key('ads-delivery-' . $production->id . '-' . $this->adsWorkReport()->id))
                        @endif

                        {{-- BLOCO: Anexos & Observações --}}
                        <div class="card">
                            <div class="card-header justify-content-between">
                                <span class="d-inline-flex align-items-center gap-2">
                                    <i class="ri-attachment-2 text-primary"></i>
                                    Anexos & Observações
                                </span>
                            </div>
                            <div class="card-body">
                                <div class="row g-3">
                                    <div class="col-12">
                                        <div class="supervision-files-panel">
                                            <div class="supervision-files-panel__head">
                                                <h6 class="supervision-files-panel__title">
                                                    <i class="ri-folder-open-line"></i>
                                                    Arquivos da Nota
                                                </h6>
                                                <span class="supervision-files-panel__count">
                                                    {{ $productionFilesCount }} arquivo{{ $productionFilesCount === 1 ? '' : 's' }}
                                                </span>
                                            </div>

                                            @if ($productionFilesCount > 0)
                                                <div class="supervision-files-panel__body">
                                                    <div class="supervision-files-panel__grid">
                                                        @foreach ($productionFileGroups as $group)
                                                            <div class="supervision-files-panel__activity">
                                                                <div class="supervision-files-panel__activity-head">
                                                                    <span>
                                                                        <i class="ri-briefcase-4-line align-middle"></i>
                                                                        {{ $group['service'] }}
                                                                    </span>
                                                                    <span class="supervision-files-panel__activity-count">
                                                                        {{ $group['count'] }}
                                                                    </span>
                                                                </div>
                                                                <div class="supervision-files-panel__activity-list">
                                                                    {{-- Arquivos no padrão (<x-ops.files>, docs/PADRAO_TELAS.md §9); ADS tácita: cadeado para quem não é SUPERADM. --}}
                                                                    <x-ops.files gallery="supervision-note-files" download-action="downloadProductionFile"
                                                                        :files="collect($group['files'])->map(fn ($file) => \App\Support\Files\FileItem::of([
                                                                            'key'          => 'file-' . $file['id'],
                                                                            'name'         => $file['name'],
                                                                            'ext'          => strtolower((string) $file['ext']),
                                                                            'preview'      => $file['isBlocked'] ? null : route('files.preview', ['file' => $file['id']]),
                                                                            'thumb'        => $file['thumb'],
                                                                            'locked'       => $file['isBlocked'],
                                                                            'lockedReason' => 'ADS tácita: download bloqueado',
                                                                            'id'           => $file['id'],
                                                                        ])->with(tag: $file['isTacitAds'] && !$file['isBlocked'] ? 'ADS TÁCITA' : null))" />
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </div>
                                            @else
                                                <div class="supervision-files-panel__empty">
                                                    Nenhum arquivo vinculado a esta nota.
                                                </div>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="col-12">
                                        @livewire('files.manager.create-prod-files', ['production' => $production, 'needFiles' => false], key('FilesSupervision-' . $production->id))
                                    </div>

                                    <div class="col-12">
                                        <label class="form-label">
                                            Observações
                                            <span class="fw-bold">
                                                <i class="ri-file-copy-line copyButton" data-id="infoTextArea2"
                                                    style="cursor:pointer;"></i>
                                            </span>
                                        </label>
                                        <textarea id="infoTextArea2" class="form-control border border-secondary @error('analise.info') is-invalid @enderror" rows="6"
                                            wire:model="analise.info" placeholder="Contextualize a fiscalização, apontamentos e demais observações."></textarea>
                                        @error('analise.info')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        @endif

                        {{-- Escopo a encerrar: antes ficava no rodapé, ao lado dos botões (mesmo campo e mesma condição). --}}
                        @if ($this->hasMultipleCloseFinalScopes())
                            <div class="card">
                                <h4 class="card-header">Escopo a encerrar</h4>
                                <div class="card-body">
                                    <div class="d-flex flex-wrap gap-3">
                                        @foreach ($this->closeFinalScopeOptions() as $scopeOption)
                                            <label class="form-check d-flex align-items-center gap-2 m-0">
                                                <input class="form-check-input" type="checkbox"
                                                    wire:model.live="closeFinalScopeSelections.{{ $scopeOption['scope'] }}">
                                                <span class="badge {{ $scopeOption['class'] }}">{{ $scopeOption['label'] }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif

                        <x-ops.finish-steps :steps="$this->finishSteps" />

                        @php $canFinish = $this->canCloseFinish; @endphp
                        <x-ops.finish-bar :steps="$this->finishSteps">
                            <button type="button" class="btn btn-secondary" wire:click.prevent="saveForm()" wire:loading.attr="disabled" wire:target="saveForm">
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="saveForm"></span>
                                <i class="ri-save-3-line me-1" wire:loading.remove wire:target="saveForm"></i> SALVAR
                            </button>

                            <button type="button" class="btn btn-info" wire:click.prevent="waitingForm()" wire:loading.attr="disabled" wire:target="waitingForm">
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="waitingForm"></span>
                                <i class="ri-time-line me-1" wire:loading.remove wire:target="waitingForm"></i> ESPERAR
                            </button>

                            <button type="button" class="btn btn-warning"
                                wire:click="$dispatchTo('components.pausenote.pausenote2', 'stop_note', [{{ $production }}])"
                                wire:loading.attr="disabled">
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"
                                    wire:loading></span>
                                <i class="ri-pause-line me-1" wire:loading.remove></i> PAUSAR
                            </button>

                            <button type="button" class="btn btn-success" wire:click.prevent="to_finish()"
                                @disabled(!$canFinish) wire:loading.attr="disabled" wire:target="to_finish">
                                <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="to_finish"></span>
                                <i class="ri-checkbox-circle-line me-1" wire:loading.remove wire:target="to_finish"></i> ENCERRAR
                            </button>
                        </x-ops.finish-bar>
                    </div>
                    </div>
                </div>
            </div>
        @endif
    </div>
    {{-- Livewire Components --}}
    @livewire('components.pausenote.pausenote2', key('PauseNotes2'))
</div>

@once
    <script>
        (function() {
            let pendingSupervisionCloseModal = null;
            let hookRegistered = false;

            function openSupervisionCloseModal() {
                if (!pendingSupervisionCloseModal) {
                    return;
                }

                const modalEl = document.getElementById(pendingSupervisionCloseModal);

                if (!modalEl || !modalEl.querySelector('#formProductionModalLabel')) {
                    return;
                }

                pendingSupervisionCloseModal = null;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }

            function registerLivewireHook() {
                if (hookRegistered || !window.Livewire || !window.Livewire.hook) {
                    return;
                }

                hookRegistered = true;
                window.Livewire.hook('message.processed', openSupervisionCloseModal);
            }

            window.addEventListener('supervisionCloseModalReady', function(e) {
                pendingSupervisionCloseModal = e.detail.id;
                window.requestAnimationFrame(openSupervisionCloseModal);
                window.setTimeout(openSupervisionCloseModal, 75);
                window.setTimeout(openSupervisionCloseModal, 200);
            });

            registerLivewireHook();
            document.addEventListener('livewire:initialized', registerLivewireHook);
        })();
    </script>
@endonce
</div>
