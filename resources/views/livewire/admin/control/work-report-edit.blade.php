@php
    use App\Http\Livewire\Admin\Control\WorkReportEdit;
    use App\Services\WorkReports\WorkReportControlRowPresenter;
@endphp

{{-- Editor do informe de obra (Controle de dados). Modal ops-modal aberto por estado (`$workReport`), docs/PADRAO_LISTAS_OPERACIONAIS.md §11.
     Abas por servidor; faixa de conferência no topo com as regras de App\Services\WorkReports\WorkReportDataQuality. Estilo: resources/sass/ops/_data-control.scss. --}}
<div>
    @if ($workReport)
        @php
            $diagnostics = $this->diagnostics;
            $issuesByTab = collect($diagnostics)->groupBy('tab');
            $approvalTag = WorkReportControlRowPresenter::approval($workReport);
            $flow        = WorkReportControlRowPresenter::flow($workReport);
            $tabCounts   = [
                'orders'      => count($linkedOrders),
                'productions' => count($noteProductions),
                'ads'         => $adsFormId ? 1 : 0,
                'files'       => count($workReportFiles),
            ];
            $scopeOptions = $this->finalScopeOptions;
        @endphp

        <div class="modal ops-modal ops-editor d-block show" tabindex="-1" role="dialog" aria-modal="true" aria-labelledby="wrEditorTitle"
            x-data @keydown.escape.window="$wire.closeEditor()">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
                <div class="modal-content closure-dash ops-list">
                    <div class="modal-header">
                        <div class="ops-editor-head">
                            <span class="modal-eyebrow">Controle de dados · Informe de obra</span>
                            <h5 class="modal-title" id="wrEditorTitle">
                                <x-ops.informe-tag :id="$workReport->id" :scopes="$workReport->Note ? $workReport->finalScopeTags() : []" :canceled="(bool) $workReport->canceled" />
                                <span>Nota {{ $workReport->Note?->note ?? 'não encontrada' }}</span>
                                <x-ops.badge :tone="$approvalTag['tone']" :label="$approvalTag['label']" :hint="$approvalTag['hint']" />
                                @if ($flow)
                                    <x-ops.badge :tone="$flow['tone']" :label="$flow['label']" :hint="$flow['hint']" />
                                @endif
                            </h5>
                            <div class="ops-editor-meta">
                                {{ $workReport->Company?->name ?? 'Empresa não informada' }}
                                · Informado {{ $workReport->informed_at?->format('d/m/Y H:i') ?? 'sem data' }}
                                @if ($workReport->canceled)
                                    · Cancelado {{ $workReport->canceled_at?->format('d/m/Y') }}
                                @endif
                            </div>
                        </div>
                        <button type="button" class="btn-close btn-close-white ms-auto align-self-start" aria-label="Fechar" wire:click="closeEditor"></button>
                    </div>

                    @if (count($relatedWorkReportOptions) > 1)
                        <div class="ops-editor-related" aria-label="Informes da mesma nota">
                            <span class="ops-toolbar-label">Informes da nota</span>
                            @foreach ($relatedWorkReportOptions as $related)
                                <button type="button" @class(['ops-editor-related-item', 'is-active' => (int) $related['id'] === (int) $workReport->id])
                                    wire:click="switchRelatedWorkReport({{ $related['id'] }})" title="Abrir o informe #{{ $related['id'] }}">
                                    #{{ $related['id'] }} <span>{{ $related['label'] }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <div class="ops-editor-checks" aria-label="Conferência do informe">
                        @if ($workReport->canceled)
                            <x-ops.badge tone="muted" icon="ri-forbid-line" label="Informe cancelado: fora da conferência" hint="Informes cancelados não entram nas regras de conferência." />
                        @elseif (!$diagnostics)
                            <x-ops.badge tone="green" icon="ri-check-double-line" label="Sem pendências de dados" hint="Passou em todas as regras de conferência." />
                        @else
                            <span class="ops-toolbar-label"><i class="ri-stethoscope-line" aria-hidden="true"></i> Conferência</span>
                            @foreach ($diagnostics as $item)
                                <button type="button" class="ops-editor-check tone-{{ $item['tone'] }}" wire:click="setActiveTab('{{ $item['tab'] }}')" title="{{ $item['hint'] }}">
                                    <i class="{{ $item['icon'] }}" aria-hidden="true"></i> {{ $item['label'] }}
                                    <span class="ops-editor-check-go">{{ WorkReportEdit::TABS[$item['tab']]['label'] }} <i class="ri-arrow-right-s-line" aria-hidden="true"></i></span>
                                </button>
                            @endforeach
                        @endif
                    </div>

                    <nav class="ops-editor-tabs" role="tablist" aria-label="Seções do informe">
                        @foreach (WorkReportEdit::TABS as $key => $tab)
                            @php $tabTone = $issuesByTab->has($key) ? ($issuesByTab[$key]->contains('tone', 'red') ? 'red' : $issuesByTab[$key]->first()['tone']) : null; @endphp
                            <button type="button" role="tab" @class(['ops-editor-tab', 'is-active' => $activeTab === $key]) aria-selected="{{ $activeTab === $key ? 'true' : 'false' }}"
                                wire:click="setActiveTab('{{ $key }}')">
                                <i class="{{ $tab['icon'] }}" aria-hidden="true"></i> {{ $tab['label'] }}
                                @isset($tabCounts[$key])
                                    <span class="ops-editor-tab-count">{{ $tabCounts[$key] }}</span>
                                @endisset
                                @if ($tabTone)
                                    <span class="ops-editor-tab-dot tone-{{ $tabTone }}" title="Há pendência de conferência nesta aba"></span>
                                @endif
                            </button>
                        @endforeach
                    </nav>

                    <div class="modal-body">
                        @if ($errors->any())
                            <div class="ops-warning mb-3" role="alert">
                                <strong><i class="ri-error-warning-line" aria-hidden="true"></i> Não foi salvo:</strong>
                                {{ implode(' ', array_unique($errors->all())) }}
                            </div>
                        @endif
                        <form id="wrEditorForm" wire:submit.prevent="save" autocomplete="off">
                            @if ($activeTab === 'details')
                                <div class="ops-editor-grid">
                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">Identificação</h6>
                                        <div class="row g-3">
                                            <div class="col-sm-4">
                                                <label class="form-label" for="wrNoteId">ID da nota</label>
                                                <input id="wrNoteId" type="number" class="form-control" wire:model.lazy="workReport.note_id">
                                            </div>
                                            <div class="col-sm-8">
                                                <label class="form-label" for="wrNoteNumber">Número da nota</label>
                                                <input id="wrNoteNumber" type="text" class="form-control" value="{{ $workReport->Note?->note ?? 'Nota não encontrada' }}" readonly>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="wrCompany">Empresa</label>
                                                <select id="wrCompany" class="form-select" wire:model="workReport.company_id">
                                                    <option value="">Selecione…</option>
                                                    @foreach ($this->companyOptions as $company)
                                                        <option value="{{ $company->id }}">{{ $company->name }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="wrUser">Usuário</label>
                                                <select id="wrUser" class="form-select" wire:model.defer="workReport.user_id">
                                                    <option value="">Selecione…</option>
                                                    @foreach ($this->userOptions as $user)
                                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                                    @endforeach
                                                </select>
                                                <div class="form-text">Usuários da empresa escolhida.</div>
                                            </div>
                                            <div class="col-sm-4">
                                                <label class="form-label" for="wrDate">Data da obra</label>
                                                <input id="wrDate" type="date" class="form-control" wire:model.defer="workReport.date">
                                            </div>
                                            <div class="col-sm-4">
                                                <label class="form-label" for="wrDd">DD</label>
                                                <input id="wrDd" type="text" class="form-control" wire:model.defer="workReport.dd">
                                            </div>
                                            <div class="col-sm-4">
                                                <label class="form-label" for="wrTeam">Equipe</label>
                                                <input id="wrTeam" type="text" class="form-control" wire:model.defer="workReport.team">
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="wrInformer">Informante</label>
                                                <input id="wrInformer" type="text" class="form-control" wire:model.defer="workReport.informer">
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="wrResponsible">Responsável</label>
                                                <input id="wrResponsible" type="text" class="form-control" wire:model.defer="workReport.responsible">
                                            </div>
                                        </div>
                                    </section>

                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">Aprovação</h6>
                                        @if ($approval === '')
                                            <div class="ops-warning mb-2"><i class="ri-error-warning-line" aria-hidden="true"></i> O registro está aprovado e rejeitado ao mesmo tempo. Escolha a situação correta para salvar.</div>
                                        @endif
                                        <x-ops.segmented name="wrApproval" label="Aprovação do informe" wire:model.defer="approval" :options="WorkReportEdit::APPROVALS" />
                                        @error('approval') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
                                        <div class="ops-editor-flags mt-3">
                                            @foreach (['retry' => 'Reenvio (corrigido após rejeição)', 'equipment' => 'Teve equipamento', 'connection' => 'Teve ligação', 'changes' => 'Teve alterações', 'damage' => 'Teve danos'] as $field => $label)
                                                <div class="form-check form-switch">
                                                    <input class="form-check-input" type="checkbox" role="switch" id="wrFlag-{{ $field }}" wire:model.defer="workReport.{{ $field }}">
                                                    <label class="form-check-label" for="wrFlag-{{ $field }}">{{ $label }}</label>
                                                </div>
                                            @endforeach
                                        </div>

                                        <h6 class="ops-editor-section-title mt-4">Datas e aceite</h6>
                                        <div class="row g-3">
                                            <div class="col-sm-6">
                                                <label class="form-label" for="wrInformedAt">Informado em</label>
                                                <input id="wrInformedAt" type="datetime-local" class="form-control" wire:model.defer="informedAt">
                                            </div>
                                            <div class="col-sm-6">
                                                <label class="form-label" for="wrAcceptanceAt">Aceite em</label>
                                                <input id="wrAcceptanceAt" type="datetime-local" class="form-control" wire:model.defer="acceptanceAt">
                                            </div>
                                            <div class="col-sm-8">
                                                <label class="form-label" for="wrAcceptanceName">Nome do aceite</label>
                                                <input id="wrAcceptanceName" type="text" class="form-control" wire:model.defer="workReport.acceptance_name">
                                            </div>
                                            <div class="col-sm-4 d-flex align-items-end">
                                                <div class="form-check form-switch pb-2">
                                                    <input class="form-check-input" type="checkbox" role="switch" id="wrAcceptanceAccepted" wire:model.defer="workReport.acceptance_accepted">
                                                    <label class="form-check-label" for="wrAcceptanceAccepted">Aceite aprovado</label>
                                                </div>
                                            </div>
                                            <div class="col-12">
                                                <details class="ops-editor-details" @if ($errors->has('acceptanceMetaJson')) open @endif>
                                                    <summary>Dados técnicos do aceite (JSON)</summary>
                                                    <textarea class="form-control ops-editor-code mt-2" rows="5" wire:model.defer="acceptanceMetaJson" aria-label="Dados técnicos do aceite"></textarea>
                                                    <div class="form-text">Edite só quando necessário; JSON inválido não é salvo.</div>
                                                </details>
                                            </div>
                                        </div>
                                    </section>

                                    <section class="ops-editor-section is-wide">
                                        <h6 class="ops-editor-section-title">Observações</h6>
                                        <div class="row g-3">
                                            <div class="col-md-6">
                                                <label class="form-label" for="wrObservation">Observação</label>
                                                <textarea id="wrObservation" class="form-control" rows="4" wire:model.defer="workReport.observation"></textarea>
                                            </div>
                                            <div class="col-md-6">
                                                <label class="form-label" for="wrDescription">Descrição</label>
                                                <textarea id="wrDescription" class="form-control" rows="4" wire:model.defer="workReport.description"></textarea>
                                            </div>
                                        </div>
                                    </section>
                                </div>
                            @elseif ($activeTab === 'orders')
                                <div class="ops-modal-note">Vincular e desvincular ordens grava na hora. Uma ordem já vinculada a outro informe da nota não aparece entre as disponíveis.</div>
                                <div class="ops-editor-grid">
                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">Vinculadas a este informe <span class="ops-editor-tab-count">{{ count($linkedOrders) }}</span></h6>
                                        <div class="ops-editor-list">
                                            @forelse ($linkedOrders as $order)
                                                <div class="ops-editor-list-row" wire:key="linked-order-{{ $order['id'] }}">
                                                    <div>
                                                        <x-ops.copy :value="$order['ordem'] ?? ''" label="ordem" /><strong>{{ $order['ordem'] ?? '' }}</strong>
                                                        <span class="ops-sub d-block">{{ $order['statusSist'] ?? 'Status não informado' }}</span>
                                                    </div>
                                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="removeOrder({{ $order['id'] ?? 0 }})" wire:loading.attr="disabled">
                                                        <i class="ri-link-unlink-m" aria-hidden="true"></i> Desvincular
                                                    </button>
                                                </div>
                                            @empty
                                                <div class="ops-editor-empty"><i class="ri-error-warning-line" aria-hidden="true"></i> Nenhuma ordem vinculada: o escopo e o fluxo da nota não se resolvem.</div>
                                            @endforelse
                                        </div>
                                    </section>

                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">Disponíveis na nota <span class="ops-editor-tab-count">{{ count($availableOrders) }}</span></h6>
                                        <div class="ops-editor-list">
                                            @forelse ($availableOrders as $order)
                                                <div class="ops-editor-list-row" wire:key="free-order-{{ $order['id'] }}">
                                                    <div>
                                                        <x-ops.copy :value="$order['ordem'] ?? ''" label="ordem" /><strong>{{ $order['ordem'] ?? '' }}</strong>
                                                        <span class="ops-sub d-block">{{ $order['statusSist'] ?? 'Status não informado' }}</span>
                                                    </div>
                                                    <button type="button" class="btn btn-outline-primary btn-sm" wire:click="addOrder({{ $order['id'] ?? 0 }})" wire:loading.attr="disabled">
                                                        <i class="ri-links-line" aria-hidden="true"></i> Vincular
                                                    </button>
                                                </div>
                                            @empty
                                                <div class="ops-editor-empty">Todas as ordens da nota já estão em algum informe.</div>
                                            @endforelse
                                        </div>
                                    </section>

                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">Escopo do informe final</h6>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                                            <span class="ops-sub">Atual:</span>
                                            <x-ops.informe-tag :scopes="$workReport->Note ? $workReport->finalScopeTags() : []" :id="$workReport->id" />
                                        </div>
                                        @if ($scopeOptions['split'])
                                            @php
                                                $scopeChoices = [
                                                    'auto'       => ['label' => 'Automático (pelas ordens)', 'enabled' => true],
                                                    'network'    => ['label' => 'Rede', 'enabled' => $scopeOptions['network']],
                                                    'connection' => ['label' => 'Ligação', 'enabled' => $scopeOptions['connection']],
                                                    'both'       => ['label' => 'Rede + Ligação', 'enabled' => $scopeOptions['network'] && $scopeOptions['connection']],
                                                ];
                                            @endphp
                                            <div class="ops-editor-options mb-2">
                                                @foreach ($scopeChoices as $value => $choice)
                                                    <label @class(['ops-editor-option', 'is-off' => !$choice['enabled']]) title="{{ $choice['enabled'] ? '' : 'Este informe não tem ordens desse escopo' }}">
                                                        <input class="form-check-input" type="radio" name="wrScopeChoice" wire:model.defer="finalScopeChoice" value="{{ $value }}" @disabled(!$choice['enabled'])>
                                                        <span>{{ $choice['label'] }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <div class="form-text mb-2">Grava o escopo e recalcula o fluxo da nota. "Automático" volta à detecção pelas ordens (Rede: 150, 170, 190).</div>
                                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="saveFinalScope" wire:loading.attr="disabled" wire:target="saveFinalScope">
                                                <i class="ri-save-line" aria-hidden="true"></i> Salvar escopo
                                            </button>
                                        @else
                                            <div class="ops-editor-empty">Esta nota não separa o informe final por escopo (Rede/Ligação).</div>
                                        @endif
                                    </section>

                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">Separar escopo em outro informe</h6>
                                        @if (count($workReport->finalScopeBadges()) === 2)
                                            <div class="form-text mb-2">Marque o escopo que vai para um novo informe (as ordens dele vão junto).</div>
                                            <div class="ops-editor-options mb-2">
                                                @foreach ($availableFinalScopes as $scope)
                                                    <label class="ops-editor-option">
                                                        <input class="form-check-input" type="checkbox" wire:model.defer="splitScopeSelection" value="{{ $scope }}">
                                                        <span>{{ $scope === 'network' ? 'Rede' : 'Ligação' }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="splitWorkReportByScopes" wire:loading.attr="disabled">
                                                <i class="ri-git-branch-line" aria-hidden="true"></i> Separar escopo
                                            </button>
                                        @else
                                            <div class="ops-editor-empty">Só disponível quando o informe tem Rede e Ligação.</div>
                                        @endif
                                    </section>
                                </div>
                            @elseif ($activeTab === 'productions')
                                <div class="ops-modal-note d-flex flex-wrap align-items-center gap-2">
                                    <span class="flex-grow-1">Produções finais da nota e o informe a que cada uma está ligada em cada etapa. As ações gravam na hora e pedem confirmação.</span>
                                    <button type="button" class="btn btn-outline-primary btn-sm" wire:click="syncNoteNow" wire:loading.attr="disabled" wire:target="syncNoteNow">
                                        <i class="ri-refresh-line" aria-hidden="true"></i> Sincronizar a nota
                                    </button>
                                </div>
                                @if ($noteProductions)
                                    <div class="ops-editor-table">
                                        <table class="table ops-table">
                                            <colgroup>
                                                @foreach ([80, 120, 170, 120, 120, 230, 260] as $w)
                                                    <col style="width: {{ $w }}px">
                                                @endforeach
                                            </colgroup>
                                            <thead>
                                                <tr>
                                                    <th>Produção</th>
                                                    <th>Etapa</th>
                                                    <th class="is-left">Responsável</th>
                                                    <th>Data</th>
                                                    <th>Situação</th>
                                                    <th class="is-left">Informe</th>
                                                    <th><span class="visually-hidden">Ações</span></th>
                                                </tr>
                                            </thead>
                                            <tbody>
                                                @foreach ($noteProductions as $production)
                                                    {{-- O botão segue o seletor: o informe escolhido é o vínculo ativo → Desassociar; senão → Associar. --}}
                                                    @php $isCurrentTarget = $production['current_report_id'] && (int) ($productionTargetWorkReportIds[$production['id']] ?? 0) === (int) $production['current_report_id']; @endphp
                                                    <tr wire:key="wr-production-{{ $production['id'] }}">
                                                        <td>#{{ $production['id'] }}</td>
                                                        <td><x-ops.badge tone="teal" :label="$production['stage_label']" hint="Etapa do fluxo em que a produção conta" /></td>
                                                        <td class="is-left"><span class="d-block text-truncate" title="{{ $production['user_name'] }}">{{ $production['user_name'] }}</span></td>
                                                        <td>{{ $production['production_date'] }}</td>
                                                        <td>
                                                            <x-ops.badge :tone="in_array($production['production_status'], ['Confirmada', 'Concluída'], true) ? 'green' : ($production['production_status'] === 'Em andamento' ? 'blue' : 'muted')"
                                                                :label="$production['production_status']" :hint="$production['conf_manual'] ? 'Confirmada manualmente' : null" />
                                                        </td>
                                                        <td class="is-left">
                                                            <select class="form-select form-select-sm" wire:model="productionTargetWorkReportIds.{{ $production['id'] }}"
                                                                aria-label="Informe da produção {{ $production['id'] }}"
                                                                title="{{ $production['current_report_id'] ? 'Ligada ao informe #' . $production['current_report_id'] : 'Ainda sem informe: escolha e associe' }}">
                                                                @unless ($production['current_report_id'])
                                                                    <option value="" disabled>Sem informe</option>
                                                                @endunless
                                                                @foreach ($relatedWorkReportOptions as $related)
                                                                    <option value="{{ $related['id'] }}">#{{ $related['id'] }} · {{ $related['label'] }}</option>
                                                                @endforeach
                                                            </select>
                                                        </td>
                                                        <td>
                                                            <div class="ops-buttons justify-content-end">
                                                                @if ($production['completed'] && !$production['confirmed'])
                                                                    <button type="button" class="btn btn-success btn-sm" wire:click="requestConfirmProduction({{ $production['id'] }})"
                                                                        title="Já concluída e o status no SAP não mudou: confirmar manualmente">
                                                                        <i class="ri-check-double-line" aria-hidden="true"></i> Confirmar
                                                                    </button>
                                                                @elseif ($production['confirmed'])
                                                                    <button type="button" class="btn btn-outline-warning btn-sm" wire:click="requestUndoProductionConfirmation({{ $production['id'] }})"
                                                                        title="{{ $production['conf_manual'] ? 'Confirmada manualmente' : 'Confirmada pela rotina do SAP' }}: desfazer">
                                                                        <i class="ri-arrow-go-back-line" aria-hidden="true"></i> Desfazer
                                                                    </button>
                                                                @endif
                                                                @if ($isCurrentTarget)
                                                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="requestDetachProduction({{ $production['id'] }})" title="Tirar o vínculo ativo desta produção com o informe #{{ $production['current_report_id'] }}">
                                                                        <i class="ri-link-unlink-m" aria-hidden="true"></i> Desassociar
                                                                    </button>
                                                                @else
                                                                    <button type="button" class="btn btn-outline-primary btn-sm" wire:click="requestAssociateProduction({{ $production['id'] }})" title="Ligar esta produção ao informe escolhido">
                                                                        <i class="ri-links-line" aria-hidden="true"></i> Associar
                                                                    </button>
                                                                @endif
                                                                <div class="dropdown ops-row-actions">
                                                                    <button class="btn btn-outline-secondary btn-sm ops-row-menu dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Mais ações da produção {{ $production['id'] }}"><i class="ri-more-2-fill" aria-hidden="true"></i></button>
                                                                    <ul class="dropdown-menu dropdown-menu-end">
                                                                        <li><a class="dropdown-item text-danger" href="#" wire:click.prevent="requestDeleteProduction({{ $production['id'] }})"><i class="ri-delete-bin-line align-middle"></i> Excluir produção</a></li>
                                                                    </ul>
                                                                </div>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @else
                                    <x-closure.empty-state title="Nenhuma produção final na nota" text="Quando a nota tiver fiscalização, medição ou publicação final, elas aparecem aqui." icon="ri-stack-line" />
                                @endif
                            @elseif ($activeTab === 'ads')
                                <div class="ops-editor-grid">
                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title">ADS por informe da nota</h6>
                                        <div class="ops-editor-list mb-4">
                                            @foreach ($relatedWorkReportOptions as $related)
                                                @php $isCurrent = (int) $related['id'] === (int) $workReport->id; @endphp
                                                <div @class(['ops-editor-list-row', 'is-current' => $isCurrent]) wire:key="ads-report-{{ $related['id'] }}">
                                                    <x-ops.informe-tag compact :id="$related['id']" :scopes="$related['scopes']" :canceled="$related['canceled']" />
                                                    <span class="flex-grow-1">
                                                        @if ($related['ads_id'])
                                                            <x-ops.badge sm tone="blue" icon="ri-survey-line" :label="'ADS #' . $related['ads_id']" hint="Formulário ADS deste informe" />
                                                        @else
                                                            <x-ops.badge sm tone="amber" label="Sem ADS" hint="Este informe não tem formulário ADS" />
                                                        @endif
                                                    </span>
                                                    @if ($isCurrent)
                                                        <span class="ops-sub">Aberto</span>
                                                    @else
                                                        <button type="button" class="btn btn-outline-primary btn-sm" wire:click="switchRelatedWorkReport({{ $related['id'] }})">
                                                            <i class="ri-arrow-right-line" aria-hidden="true"></i> Abrir
                                                        </button>
                                                    @endif
                                                </div>
                                            @endforeach
                                        </div>

                                        <h6 class="ops-editor-section-title">Primeira solicitação de ADS válida da nota</h6>
                                        @if ($firstValidAdsRequest)
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                                <strong>#{{ $firstValidAdsRequest['id'] }}</strong>
                                                <x-ops.badge tone="teal" :label="$firstValidAdsRequest['status']" />
                                                @if ($firstValidAdsRequest['within_deadline'] !== null)
                                                    <x-ops.badge sm :tone="$firstValidAdsRequest['within_deadline'] ? 'green' : 'red'" :label="$firstValidAdsRequest['within_deadline'] ? 'No prazo' : 'Fora do prazo'" hint="Entregue até o fim do dia seguinte ao pedido" />
                                                @endif
                                            </div>
                                            <div class="ops-sub">Pedida por {{ $firstValidAdsRequest['requested_by_name'] ?? 'não informado' }}</div>
                                            <div class="ops-sub">Entregue {{ $firstValidAdsRequest['delivered_at'] ?? '—' }} · {{ $firstValidAdsRequest['elapsed'] ?? '—' }}</div>
                                            <a href="{{ $firstValidAdsRequest['url'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-primary btn-sm mt-2"><i class="ri-external-link-line" aria-hidden="true"></i> Abrir solicitação</a>
                                        @else
                                            <div class="ops-editor-empty">Nenhuma solicitação de ADS concluída com link para esta nota.</div>
                                        @endif
                                    </section>

                                    <section class="ops-editor-section">
                                        <h6 class="ops-editor-section-title d-flex align-items-center gap-2">
                                            Formulário ADS
                                            @if ($adsFormId)
                                                <x-ops.badge sm tone="blue" :label="'#' . $adsFormId" :hint="$adsFilesCount . ' arquivo(s) no formulário'" />
                                            @else
                                                <x-ops.badge sm tone="amber" label="Não cadastrado" />
                                            @endif
                                        </h6>
                                        <div class="ops-editor-owner mb-3">
                                            <span class="ops-sub">{{ $adsFormId ? 'Pertence ao informe' : 'Será criado para o informe' }}</span>
                                            <x-ops.informe-tag :id="$workReport->id" :scopes="$workReport->Note ? $workReport->finalScopeTags() : []" :canceled="(bool) $workReport->canceled" />
                                        </div>
                                        @if (!$adsFormEnabled)
                                            <div class="ops-editor-empty mb-2">O informe #{{ $workReport->id }} não tem formulário ADS.</div>
                                            <button type="button" class="btn btn-outline-primary btn-sm" wire:click="enableAdsForm"><i class="ri-add-line" aria-hidden="true"></i> Criar formulário ADS</button>
                                        @else
                                            <div class="row g-2">
                                                <div class="col-sm-7">
                                                    <label class="form-label" for="wrAdsName">Responsável ADS</label>
                                                    <input id="wrAdsName" type="text" class="form-control" wire:model.defer="adsName">
                                                </div>
                                                <div class="col-sm-5">
                                                    <label class="form-label" for="wrAdsAmount">Valor</label>
                                                    <input id="wrAdsAmount" type="text" class="form-control" wire:model.defer="adsAmount" placeholder="0,00" inputmode="decimal">
                                                </div>
                                                <div class="col-sm-4">
                                                    <label class="form-label" for="wrAdsContract">Contrato</label>
                                                    <input id="wrAdsContract" type="text" class="form-control" wire:model.defer="adsContract">
                                                </div>
                                                <div class="col-sm-4">
                                                    <label class="form-label" for="wrAdsCenter">Centro</label>
                                                    <input id="wrAdsCenter" type="text" class="form-control" wire:model.defer="adsCenter">
                                                </div>
                                                <div class="col-sm-4">
                                                    <label class="form-label" for="wrAdsDeposit">Depósito</label>
                                                    <input id="wrAdsDeposit" type="text" class="form-control" wire:model.defer="adsDeposit">
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label" for="wrAdsObs">Observação ADS</label>
                                                    <textarea id="wrAdsObs" class="form-control" rows="3" wire:model.defer="adsObs"></textarea>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" role="switch" id="wrAdsPartial" wire:model.defer="adsPartial">
                                                        <label class="form-check-label" for="wrAdsPartial">ADS parcial</label>
                                                    </div>
                                                </div>
                                                <div class="col-sm-6">
                                                    <div class="form-check form-switch">
                                                        <input class="form-check-input" type="checkbox" role="switch" id="wrAdsTacit" wire:model="adsTacit">
                                                        <label class="form-check-label" for="wrAdsTacit">ADS tácita</label>
                                                    </div>
                                                </div>
                                                @if ($adsTacit)
                                                    <div class="col-sm-6">
                                                        <label class="form-label" for="wrAdsTacitDue">Prazo tácito</label>
                                                        <input id="wrAdsTacitDue" type="datetime-local" class="form-control" wire:model.defer="adsTacitDueAt">
                                                    </div>
                                                    <div class="col-sm-6">
                                                        <label class="form-label" for="wrAdsTacitDelivered">Tácita entregue em</label>
                                                        <input id="wrAdsTacitDelivered" type="datetime-local" class="form-control" wire:model.defer="adsTacitDeliveredAt">
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="d-flex flex-wrap align-items-center gap-2 mt-3">
                                                <span class="ops-sub flex-grow-1">Grava com "Salvar alterações".</span>
                                                @if ($adsFormId)
                                                    <button type="button" class="btn btn-outline-danger btn-sm" wire:click="requestDeleteAdsForm"><i class="ri-delete-bin-6-line" aria-hidden="true"></i> Excluir formulário</button>
                                                @endif
                                            </div>
                                        @endif
                                    </section>
                                </div>
                            @else
                                <div class="ops-modal-note">Arquivos de todos os informes desta nota. Escolha o informe de cada um, ou marque vários e mova de uma vez; grava na hora.</div>
                                @if ($workReportFiles)
                                    <div class="ops-editor-bulk mb-3">
                                        <span class="ops-sub"><strong>{{ count($selectedFileIds) }}</strong> selecionado(s)</span>
                                        <select class="form-select form-select-sm w-auto" wire:model="fileTargetWorkReportId" aria-label="Informe destino dos selecionados">
                                            <option value="">Informe destino…</option>
                                            @foreach ($relatedWorkReportOptions as $related)
                                                <option value="{{ $related['id'] }}">#{{ $related['id'] }} · {{ $related['label'] }}</option>
                                            @endforeach
                                        </select>
                                        <button type="button" class="btn btn-primary btn-sm" wire:click="associateSelectedFiles" @disabled(!$selectedFileIds)>
                                            <i class="ri-share-forward-line" aria-hidden="true"></i> Mover selecionados
                                        </button>
                                    </div>
                                    <div class="ops-editor-list">
                                        @foreach ($workReportFiles as $file)
                                            <div class="ops-editor-list-row" wire:key="wr-file-{{ $file['id'] }}">
                                                <input class="form-check-input" type="checkbox" value="{{ $file['id'] }}" wire:model="selectedFileIds" id="wrFile-{{ $file['id'] }}">
                                                <i class="ri-file-{{ in_array($file['type'], ['JPG', 'JPEG', 'PNG', 'WEBP'], true) ? 'image' : 'text' }}-line ops-editor-file-icon" aria-hidden="true"></i>
                                                <label class="ops-editor-file-name" for="wrFile-{{ $file['id'] }}">
                                                    <span class="d-block text-truncate" title="{{ $file['name'] }}">{{ $file['name'] }}</span>
                                                    <span class="ops-sub">#{{ $file['id'] }} · {{ $file['type'] }} · {{ number_format($file['size'] / 1024, 1, ',', '.') }} KB ·
                                                        {{ $file['report_ids'] ? 'no informe ' . collect($file['report_ids'])->map(fn ($id) => '#' . $id)->implode(', ') : 'sem informe' }}</span>
                                                </label>
                                                <select class="form-select form-select-sm w-auto" wire:model.defer="fileTargetByFile.{{ $file['id'] }}" aria-label="Informe destino de {{ $file['name'] }}">
                                                    @foreach ($relatedWorkReportOptions as $related)
                                                        <option value="{{ $related['id'] }}">#{{ $related['id'] }} · {{ $related['label'] }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="button" class="btn btn-outline-primary btn-sm" wire:click="associateFileToWorkReport({{ $file['id'] }})">
                                                    <i class="ri-arrow-left-right-line" aria-hidden="true"></i> Mover
                                                </button>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <x-closure.empty-state title="Nenhum arquivo nos informes desta nota" text="Os anexos enviados com o informe aparecem aqui." icon="ri-attachment-2" />
                                @endif
                            @endif
                        </form>
                    </div>

                    <div class="modal-footer">
                        <span class="ops-editor-dirty me-auto" wire:dirty><i class="ri-edit-circle-line" aria-hidden="true"></i> Alterações não salvas</span>
                        <span class="ops-sub d-none" wire:loading.delay.class.remove="d-none">Atualizando…</span>
                        <button type="button" class="btn btn-outline-secondary" wire:click="closeEditor">Fechar</button>
                        <button type="submit" form="wrEditorForm" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                            <i class="ri-save-3-line" aria-hidden="true"></i> Salvar alterações
                        </button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-backdrop show"></div>
    @endif
</div>
