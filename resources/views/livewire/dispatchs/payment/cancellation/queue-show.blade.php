<div class="oexterno-page">
    <div class="container-fluid">
        <x-show-loading />
        <style>
            .oexterno-page {
                --oe-bg: #f6f7fb;
                --oe-surface: #ffffff;
                --oe-ink: #1f2933;
                --oe-muted: #6b7280;
                --oe-accent: #0f766e;
                --oe-border: #e5e7eb;
                background: radial-gradient(circle at 10% 0%, #eef2ff, transparent 40%),
                    radial-gradient(circle at 90% 10%, #ecfeff, transparent 35%),
                    var(--oe-bg);
                padding: 1.5rem 0;
            }

            .oexterno-header {
                background: linear-gradient(120deg, #0f172a, #0f766e 70%);
                color: #f8fafc;
                border-radius: 1rem;
                padding: 1.5rem 2rem;
                box-shadow: 0 16px 40px rgba(15, 23, 42, 0.2);
                margin-bottom: 1.5rem;
            }

            .oexterno-card {
                background: var(--oe-surface);
                border: 1px solid var(--oe-border);
                border-radius: 0.9rem;
                box-shadow: 0 12px 24px rgba(15, 23, 42, 0.06);
            }

            .oexterno-subcard {
                background: #ffffff;
                border: 1px solid var(--oe-border);
                border-radius: 0.85rem;
                box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
                padding: 1rem;
                height: 100%;
            }

            .section-title {
                font-weight: 700;
                letter-spacing: 0.02em;
                font-size: 0.95rem;
                color: #0f172a;
                margin-bottom: 0.65rem;
                text-transform: uppercase;
            }


            .timeline-meta {
                display: -webkit-box;
                -webkit-line-clamp: 2;
                -webkit-box-orient: vertical;
                overflow: hidden;
            }

            .timeline-box {
                max-height: 280px;
                overflow: auto;
            }

            .action-board {
                border: 1px solid #dbe4ef;
                border-radius: 0.85rem;
                background: #f8fafc;
                padding: 0.9rem;
            }

            .action-card {
                border: 1px solid #dbe4ef;
                border-radius: 0.75rem;
                background: #ffffff;
                padding: 0.85rem;
                height: 100%;
            }
        </style>

        @php
            // Evidências no padrão de arquivos (<x-ops.files>, docs/PADRAO_TELAS.md §9); o selo diz de onde veio o arquivo.
            $evidenceOrigins = ['CANCELLATION_CONTROL' => 'Controle', 'EXECUCAO_PAGAMENTO' => 'Execução', 'ENGINEER_APPROVAL' => 'Engenharia'];
            $evidenceItems   = $cancellationRequest->EvidenceFiles->map(fn ($file) => \App\Support\Files\FileItem::fromEvidence($file)->with(tag: $evidenceOrigins[$file->origin] ?? 'Solicitação'));
            $evidenceAccept  = collect($config['allowed_exts'])->map(fn ($ext) => '.' . $ext)->implode(',');
        @endphp

        <div class="oexterno-header d-flex align-items-center">
            <div class="me-auto">
                <h2>Solicitação #{{ $cancellationRequest->id }}</h2>
                <span class="meta">Execução do cancelamento conforme escopo.</span>
            </div>
            <button class="btn btn-outline-light me-2" wire:click="exportRequest" wire:loading.attr="disabled">
                <i class="ri-file-excel-2-line align-middle"></i> Exportar
            </button>
            <a class="btn btn-outline-light me-2" href="{{ url()->previous() }}">Voltar</a>
            @if($cancellationRequest->status === \App\Enum\CancellationRequestStatus::SUBMITTED && !$cancellationRequest->assigned_to)
                <button class="btn btn-outline-light" wire:click="claim">Assumir</button>
            @endif
        </div>

        <div class="oexterno-card p-3 mb-3">
            <div class="action-board mb-3">
                <div class="section-title mb-3">Comandos de Controle</div>
                <div class="row g-3">
                    @can('edit', $cancellationRequest)
                        <div class="col-md-3">
                            <div class="action-card">
                                <div class="fw-semibold mb-2">Edição da solicitação</div>
                                <div class="small text-muted mb-3">Atualize escopo, descrição e evidências desta solicitação.</div>
                                @if(!$editing)
                                    <button class="btn btn-outline-primary w-100" wire:click="startEdit">Editar solicitação</button>
                                @else
                                    <button class="btn btn-outline-secondary w-100" wire:click="cancelEdit">Cancelar edição</button>
                                @endif
                            </div>
                        </div>
                    @endcan

                    @can('transfer', $cancellationRequest)
                        <div class="col-md-4">
                            <div class="action-card">
                                <div class="fw-semibold mb-2">Alterar executante</div>
                                <div class="small text-muted mb-2">Selecione o novo executante responsável pela execução.</div>
                                <select class="form-select mb-2" wire:model.live="transferUserId">
                                    <option value="">Selecione o executante...</option>
                                    @foreach($paymentUsers as $user)
                                        <option value="{{ $user->id }}">{{ $user->name }}</option>
                                    @endforeach
                                </select>
                                <button class="btn btn-outline-warning w-100" wire:click="transfer">
                                    Confirmar alteração de executante
                                </button>
                            </div>
                        </div>
                    @endcan

                    @can('abort', $cancellationRequest)
                        <div class="col-md-5">
                            <div class="action-card">
                                <div class="fw-semibold mb-2">Cancelar solicitação</div>
                                <div class="small text-muted mb-2">Informe o motivo do cancelamento para histórico e auditoria.</div>
                                <textarea class="form-control mb-2" rows="5" placeholder="Descreva o motivo do cancelamento..."
                                    wire:model="abortReason"></textarea>
                                @error('abortReason')<span class="text-danger small">{{ $message }}</span>@enderror
                                <button class="btn btn-outline-danger w-100" wire:click="abort">
                                    Cancelar solicitação
                                </button>
                            </div>
                        </div>
                    @endcan
                </div>

                @can('delete', $cancellationRequest)
                    <div class="mt-3 d-flex justify-content-end">
                        <button class="btn btn-danger" wire:click="deleteRequest">
                            Remover definitivamente
                        </button>
                    </div>
                @endcan
            </div>

            <div class="row g-3">
                <div class="col-md-4">
                    <div class="oexterno-subcard">
                        <div class="section-title">Nota</div>
                        <p class="mb-1"><strong>Número:</strong> {{ $cancellationRequest->Note->note ?? '-' }}</p>
                        <p class="mb-1"><strong>Cliente:</strong> {{ $cancellationRequest->Note->client ?? '-' }}</p>
                        <p class="mb-1"><strong>Status:</strong> {{ $cancellationRequest->Note->status ?? '-' }}</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="oexterno-subcard">
                        <div class="section-title">Solicitação</div>
                        <p class="mb-1"><strong>Categoria:</strong> {{ $cancellationRequest->Category->name ?? '-' }}</p>
                        <p class="mb-1">
                            <strong>Escopo:</strong>
                            <span class="badge {{ $cancellationRequest->scope?->badgeClass() ?? 'bg-secondary' }}">
                                {{ $cancellationRequest->scope?->label() ?? $cancellationRequest->scope?->value ?? $cancellationRequest->scope }}
                            </span>
                        </p>
                        <p class="mb-1">
                            <strong>Status:</strong>
                            <span class="badge {{ $cancellationRequest->status?->badgeClass() ?? 'bg-secondary' }}">
                                {{ $cancellationRequest->status?->label() ?? $cancellationRequest->status?->value ?? $cancellationRequest->status }}
                            </span>
                        </p>
                        <p class="mb-1"><strong>Solicitante:</strong> {{ $cancellationRequest->Requester->name ?? '-' }}</p>
                    </div>
                </div>
                <div class="col-md-4">
                    <div class="oexterno-subcard">
                        <div class="section-title">Execução</div>
                        <p class="mb-1"><strong>Assumido:</strong> {{ $cancellationRequest->Assignee->name ?? '-' }}</p>
                        <p class="mb-1"><strong>Assumido em:</strong> {{ optional($cancellationRequest->assigned_at)->format('d/m/Y H:i') }}</p>
                        <p class="mb-1"><strong>Encerrado em:</strong> {{ optional($cancellationRequest->closed_at)->format('d/m/Y H:i') }}</p>
                    </div>
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-12">
                    <div class="oexterno-subcard" style="height:auto">
                        <div class="section-title">Ordens</div>
                        @if($cancellationRequest->Orders->isEmpty())
                            <p class="mb-0 small text-muted">Nenhuma ordem vinculada. Esta solicitação atua apenas sobre informes.</p>
                        @else
                        <div class="table-responsive">
                            <table class="table table-sm table-striped">
                                <thead>
                                    <tr>
                                        <th>Ordem</th>
                                        <th>Status</th>
                                        <th>Cancelada</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($cancellationRequest->Orders as $order)
                                        <tr>
                                            <td>{{ $order->ordem }}</td>
                                            <td>{{ $order->statusUser ?? $order->statusSist ?? '-' }}</td>
                                            <td>@if($order->canceled)<span class="badge bg-danger">Cancelada</span>@else<span class="badge bg-light text-muted border">Ativa</span>@endif</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @endif
                    </div>
                    <x-cancellation.request-work-reports :request="$cancellationRequest" />
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-12">
                    <div class="oexterno-subcard">
                        <div class="section-title">Descrição</div>
                        <p class="mb-0">{{ $cancellationRequest->description ?? '-' }}</p>
                    </div>
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-md-6">
                    <div class="oexterno-subcard">
                        <div class="section-title">Anexos</div>
                        <x-ops.files :files="$evidenceItems" download-action="downloadEvidence" empty="Nenhum anexo." />
                    </div>
                </div>
                @can('admin')
                    <div class="col-md-6">
                        <div class="oexterno-subcard">
                            <div class="section-title">Linha do tempo</div>
                            <div class="accordion" id="timelineAccordion">
                                <div class="accordion-item">
                                    <h2 class="accordion-header" id="timelineHeading">
                                        <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse"
                                            data-bs-target="#timelineCollapse" aria-expanded="false" aria-controls="timelineCollapse">
                                            Ver eventos
                                        </button>
                                    </h2>
                                    <div id="timelineCollapse" class="accordion-collapse collapse" aria-labelledby="timelineHeading"
                                        data-bs-parent="#timelineAccordion">
                                        <div class="accordion-body p-0">
                                            <div class="timeline-box">
                                                <ul class="list-group list-group-flush">
                                                    @forelse($cancellationRequest->Events as $event)
                                                        <li class="list-group-item">
                                                            <strong>{{ strtoupper($event->type) }}</strong>
                                                            <div class="small text-muted">{{ optional($event->created_at)->format('d/m/Y H:i') }} - {{ $event->Actor->name ?? 'Sistema' }}</div>
                                                            @if(!empty($event->meta))
                                                                <div class="small timeline-meta">{{ json_encode($event->meta) }}</div>
                                                                <button class="btn btn-link btn-sm p-0"
                                                                    data-bs-toggle="collapse"
                                                                    data-bs-target="#event-meta-{{ $event->id }}">
                                                                    Ver detalhes
                                                                </button>
                                                                <div class="collapse mt-1" id="event-meta-{{ $event->id }}">
                                                                    <div class="small">{{ json_encode($event->meta) }}</div>
                                                                </div>
                                                            @endif
                                                        </li>
                                                    @empty
                                                        <li class="list-group-item">Sem eventos.</li>
                                                    @endforelse
                                                </ul>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endcan
            </div>

            @if(in_array($cancellationRequest->status, [\App\Enum\CancellationRequestStatus::SUBMITTED, \App\Enum\CancellationRequestStatus::ASSIGNED], true))
                <div class="row mt-4">
                    <div class="col-md-6">
                        <label class="form-label">Ação</label>
                        <select class="form-select" wire:model.live="action">
                            <option value="DONE">Concluir (Cancelar)</option>
                            <option value="REJECTED">Rejeitar</option>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Observação final</label>
                        <input type="text" class="form-control" wire:model="closureNote" />
                        @error('closureNote')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-12 mt-3">
                        <button class="btn btn-success" wire:click="finalize">
                            Finalizar
                        </button>
                    </div>
                </div>
            @endif
        </div>

        @if($editing)
            <div class="oexterno-card p-3">
                <h5 class="mb-3">Editar Solicitação</h5>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">Categoria</label>
                        <select class="form-select" wire:model.live="editCategoryId">
                            <option value="">Selecione</option>
                            @foreach(\App\Models\CancellationCategory::orderBy('display_order')->orderBy('name')->get() as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}{{ $cat->active ? '' : ' (inativa)' }}</option>
                            @endforeach
                        </select>
                        @error('editCategoryId')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Escopo</label>
                        <select class="form-select" wire:model.live="editScope">
                            <option value="NOTE_FULL">CANCELAR NOTA INTEIRA</option>
                            <option value="ORDERS_PARTIAL">CANCELAR ORDENS ESPECÍFICAS</option>
                            <option value="WORK_FORM_ONLY">CANCELAR SOMENTE INFORME(S)</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Descrição</label>
                        <input type="text" class="form-control" wire:model="editDescription" />
                    </div>
                </div>

                <div class="mt-3">
                    <h6>Ordens</h6>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Ordem</th>
                                    <th>Status</th>
                                    <th>Cancelada</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($editOrders as $order)
                                    <tr>
                                        <td>
                                            <input class="form-check-input"
                                                type="checkbox"
                                                wire:model.live="editSelectedOrders"
                                                value="{{ $order['id'] }}"
                                                {{ $editScope === 'NOTE_FULL' ? 'disabled' : '' }}
                                                {{ $order['canceled'] ? 'disabled' : '' }}>
                                        </td>
                                        <td>{{ $order['ordem'] }}</td>
                                        <td>{{ $order['status'] ?? '-' }}</td>
                                        <td>{{ $order['canceled'] ? 'Sim' : 'Não' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @error('editSelectedOrders')<span class="text-danger small">{{ $message }}</span>@enderror
                    </div>
                </div>

                @if(count($editWorkReports))
                    <div class="mt-3">
                        <h6>Informes</h6>
                        <div class="table-responsive">
                            <table class="table table-sm table-striped">
                                <thead>
                                    <tr>
                                        <th></th>
                                        <th>Informe</th>
                                        <th>Informado em</th>
                                        <th>Cancelado</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($editWorkReports as $report)
                                        <tr wire:key="edit-report-{{ $report['id'] }}">
                                            <td>
                                                <input class="form-check-input"
                                                    type="checkbox"
                                                    wire:model.live="editSelectedWorkReports"
                                                    value="{{ $report['id'] }}"
                                                    {{ $editScope !== 'WORK_FORM_ONLY' || $report['canceled'] ? 'disabled' : '' }}>
                                            </td>
                                            <td>{{ $report['label'] }}</td>
                                            <td>{{ $report['informed_at'] ?? '-' }}</td>
                                            <td>{{ $report['canceled'] ? 'Sim' : 'Não' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            @error('editSelectedWorkReports')<span class="text-danger small">{{ $message }}</span>@enderror
                        </div>
                    </div>
                @endif

                <div class="row g-3 mt-2">
                    <div class="col-md-6">
                        <h6>Remover evidências</h6>
                        <p class="text-muted small mb-2">Marque as evidências que saem da solicitação ao salvar.</p>
                        <x-ops.files :files="$evidenceItems->map(fn ($item) => $item->with(key: 'edit-' . $item->key))" select="removeEvidenceIds" download-action="downloadEvidence" empty="Nenhum anexo." />
                    </div>
                    <div class="col-md-6">
                        <h6>Adicionar evidências</h6>
                        <x-ops.dropzone model="files" :files="$files" multiple :accept="$evidenceAccept" :hint="'Até ' . $config['max_size_mb'] . ' MB por arquivo'" />
                    </div>
                </div>

                <div class="mt-3">
                    <button class="btn btn-primary" wire:click="saveEdit">
                        Salvar alterações
                    </button>
                </div>
            </div>
        @endif
    </div>
</div>
