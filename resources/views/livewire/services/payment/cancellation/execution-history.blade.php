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
        </style>

        <div class="oexterno-header">
            <div class="d-flex flex-column">
                <h2>Histórico</h2>
                <span class="meta">Solicitações encerradas com filtros de visão hierárquica e solicitante.</span>
            </div>
        </div>

        <div class="oexterno-card p-3">
            <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
                <strong class="me-auto">Filtros</strong>
                <button class="btn btn-outline-primary btn-sm" wire:click="exportToExcel" wire:loading.attr="disabled">
                    <i class="ri-file-excel-2-line align-middle"></i> Exportar
                </button>
                <input type="date" class="form-control w-auto" wire:model.live="dateFrom" />
                <input type="date" class="form-control w-auto" wire:model.live="dateTo" />
                <select class="form-select w-auto" wire:model.live="visibilityMode">
                    @foreach($visibilityOptions as $option)
                        <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>
            <textarea class="form-control mb-3" rows="2"
                placeholder="Notas/Ordens (separe por vírgula, espaço ou linha)"
                wire:model.live.debounce.600ms="multiSearch"></textarea>
            <div class="mb-3">
                <label class="form-label small mb-1">Solicitante (um ou mais)</label>
                <select class="form-select" wire:model.live="requesterIds" multiple size="4">
                    @foreach($requesterOptions as $requester)
                        <option value="{{ $requester->id }}">{{ $requester->name }}</option>
                    @endforeach
                </select>
                <small class="text-muted">Dica: segure `Ctrl` para múltipla seleção.</small>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-striped">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Nota</th>
                            <th>Ordens</th>
                            <th>Solicitante</th>
                            <th>Executor</th>
                            <th>Categoria</th>
                            <th>Status</th>
                            <th>Encerrado em</th>
                            <th>Tempo</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($history as $request)
                            @php
                                $start = $request->submitted_at ?? $request->created_at;
                                $end = $request->closed_at;
                                $minutes = $start && $end ? (int) $start->diffInMinutes($end, true) : null;
                            @endphp
                            <tr>
                                <td>{{ $request->id }}</td>
                                <td>{{ $request->Note->note ?? '-' }}</td>
                                <td>{{ $request->Orders->pluck('ordem')->implode(', ') }}</td>
                                <td>{{ $request->Requester->name ?? '-' }}</td>
                                <td>{{ $request->Closer->name ?? '-' }}</td>
                                <td>{{ $request->Category->name ?? '-' }}</td>
                                <td>
                                    <span class="badge {{ $request->status?->badgeClass() ?? 'bg-secondary' }}">
                                        {{ $request->status?->label() ?? $request->status?->value ?? $request->status }}
                                    </span>
                                </td>
                                <td>{{ optional($request->closed_at)->format('d/m/Y H:i') }}</td>
                                <td>{{ $minutes !== null ? $minutes . ' min' : '-' }}</td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                        wire:click="openNoteDetail({{ $request->id }})">
                                        Nota
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="10" class="text-center">Nenhum registro encontrado.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $history->links() }}
        </div>
    </div>

    {{-- Detalhe da nota: <x-ops.modal> aberto por estado ($noteDetail). Evidências no padrão de arquivos (<x-ops.files>, docs/PADRAO_TELAS.md §9):
         imagem abre no carrossel do sistema, que fecha só ele; download pelo método downloadEvidence (confere o acesso). --}}
    @if ($noteDetail)
        @php
            $detailEyebrow   = 'Nota ' . ($noteDetail->Note->note ?? '—');
            $evidenceOrigins = ['CANCELLATION_REQUEST' => 'Solicitação', 'CANCELLATION_CONTROL' => 'Controle', 'EXECUCAO_PAGAMENTO' => 'Execução', 'ENGINEER_APPROVAL' => 'Engenharia'];
            $detailEvidence  = $noteDetail->EvidenceFiles->map(fn ($file) => \App\Support\Files\FileItem::fromEvidence($file)->with(tag: $evidenceOrigins[$file->origin ?? 'CANCELLATION_REQUEST'] ?? $file->origin));
        @endphp
        <x-ops.modal title="Detalhe da nota" :eyebrow="$detailEyebrow" close="closeNoteDetail" size="modal-lg modal-dialog-scrollable">
            @if ($noteDetail->Note)
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="text-muted small">Nota/OV</div>
                        <div class="fw-semibold">{{ $noteDetail->Note->note }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Cliente</div>
                        <div class="fw-semibold">{{ $noteDetail->Note->client ?? '-' }}</div>
                    </div>
                    <div class="col-md-4">
                        <div class="text-muted small">Status</div>
                        <div class="fw-semibold">{{ $noteDetail->Note->status ?? $noteDetail->Note->nstats ?? '-' }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Material</div>
                        <div class="fw-semibold">{{ $noteDetail->Note->material ?? '-' }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Município</div>
                        <div class="fw-semibold">{{ $noteDetail->Note->lexp ?? '-' }}</div>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Cancelada</div>
                        <span class="badge {{ $noteDetail->Note->canceled ? 'bg-danger' : 'bg-success' }}">
                            {{ $noteDetail->Note->canceled ? 'Sim' : 'Não' }}
                        </span>
                    </div>
                    <div class="col-md-6">
                        <div class="text-muted small">Cancelada em</div>
                        <div class="fw-semibold">{{ optional($noteDetail->Note->canceled_at)->format('d/m/Y H:i') ?? '-' }}</div>
                    </div>
                </div>
                <div class="alert alert-warning d-flex align-items-center" role="alert">
                    <i class="ri-alert-line me-2"></i>
                    <div>
                        SICODE: cancelado. SAP: confirme pelo status da ordem.
                        Se não refletir em até 24h, o usuário deve conferir.
                    </div>
                </div>
                <hr>
                <h6 class="mb-2">Ordens</h6>
                <div class="table-responsive">
                    <table class="table table-sm table-striped">
                        <thead>
                            <tr>
                                <th>Ordem</th>
                                <th>Status Sist.</th>
                                <th>SAP</th>
                                <th>Cancelada</th>
                                <th>Cancelada em</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($noteDetail->Orders as $order)
                                @php
                                    $sapCanceled = \Illuminate\Support\Str::startsWith($order->statusSist ?? '', 'CANCE');
                                @endphp
                                <tr>
                                    <td>{{ $order->ordem }}</td>
                                    <td>{{ $order->statusSist ?? '-' }}</td>
                                    <td>
                                        <span class="badge {{ $sapCanceled ? 'bg-success' : 'bg-warning text-dark' }}">
                                            {{ $sapCanceled ? 'Cancelado SAP' : 'Pendente SAP' }}
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge {{ $order->canceled ? 'bg-danger' : 'bg-success' }}">
                                            {{ $order->canceled ? 'Sim' : 'Não' }}
                                        </span>
                                    </td>
                                    <td>{{ optional($order->canceled_at)->format('d/m/Y H:i') ?? '-' }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center">Nenhuma ordem vinculada.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <hr>
                <h6 class="mb-2">Evidências</h6>
                <x-ops.files :files="$detailEvidence" download-action="downloadEvidence" empty="Nenhuma evidência anexada." />
            @else
                <div class="text-muted">Nenhuma nota carregada.</div>
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeNoteDetail">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
