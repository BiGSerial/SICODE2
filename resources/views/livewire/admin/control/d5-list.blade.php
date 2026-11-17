<div class="oexterno-page">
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

        .oexterno-header h2 {
            font-weight: 700;
            letter-spacing: 0.02em;
            margin: 0;
        }

        .oexterno-header .meta {
            color: rgba(248, 250, 252, 0.75);
            font-size: 0.95rem;
        }

        .filters-grid .filter-card {
            background-color: var(--oe-surface);
            border: 1px solid var(--oe-border);
            border-radius: 0.9rem;
            padding: 1rem 1.25rem;
            height: 100%;
            box-shadow: 0 12px 24px rgba(15, 23, 42, 0.06);
        }

        .filters-grid .filter-card h6 {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            font-weight: 600;
            color: var(--oe-muted);
        }

        .summary-bar {
            background: var(--oe-surface);
            border: 1px solid var(--oe-border);
            border-radius: 0.9rem;
            padding: 0.75rem 1.25rem;
            box-shadow: 0 10px 24px rgba(15, 23, 42, 0.05);
        }

        .summary-bar .summary-item {
            font-size: 0.92rem;
            color: var(--oe-muted);
        }

        .summary-bar .summary-item strong {
            color: var(--oe-ink);
        }

        .table-card {
            background: var(--oe-surface);
            border: 1px solid var(--oe-border);
            border-radius: 1rem;
            box-shadow: 0 16px 32px rgba(15, 23, 42, 0.08);
            overflow: hidden;
        }

        .table-card .table thead th {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            white-space: nowrap;
        }

        .table-card .table tbody td {
            font-size: 0.92rem;
        }

        @media (max-width: 991px) {
            .oexterno-header {
                padding: 1.25rem;
            }
        }
    </style>

    <div class="container-fluid">
        <div class="oexterno-header d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3">
            <div>
                <h2>CONTROLE DE DADOS</h2>
                <div class="meta">Controle D5</div>
            </div>
        </div>

        <div class="card mb-3 border-0 bg-transparent">
            <div class="card-body px-0">
                <div class="row g-3 filters-grid">
                    <div class="col-12 col-lg-7 col-xl-6">
                        <div class="filter-card">
                            <h6>Pesquisa</h6>
                            <div class="row g-2">
                                <div class="col-12 col-sm-4">
                                    <div class="form-floating w-100">
                                        <select class="form-select border border-secondary" wire:model.live="perPage"
                                            id="perPageSelect">
                                            <option value="25">25</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                            <option value="200">200</option>
                                        </select>
                                        <label for="perPageSelect">Registros por pagina</label>
                                    </div>
                                </div>
                                <div class="col-12 col-sm-8">
                                    <div class="form-floating w-100 position-relative">
                                        <input wire:model.live.debounce.500ms="search" type="text"
                                            class="form-control border border-secondary" id="search"
                                            placeholder="Buscar">
                                        <label for="search">Buscar por nota ou D5</label>
                                        <button
                                            class="btn btn-outline-secondary position-absolute end-0 top-50 translate-middle-y me-2"
                                            data-bs-toggle="modal" data-bs-target="#buscar_multi">
                                            <i class="ri-checkbox-multiple-blank-line"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            @if (!empty($multiSearch))
                                <div class="mt-2">
                                    <button class="btn btn-outline-secondary btn-sm" wire:click="clearBatch">
                                        Limpar lote
                                    </button>
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="col-12 col-lg-5 col-xl-6">
                        <div class="filter-card h-100">
                            <h6>Dicas</h6>
                            <div class="text-muted small">
                                Busca individual por numero da D5 ou numero da nota.
                                Para busca em lote, separe por virgula, espaco, ponto e virgula,
                                tabulacao ou quebra de linha.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="summary-bar mb-3">
            <div class="row align-items-center">
                <div class="col-12 col-lg-6">
                    @if ($lists->count())
                        {{ $lists->links() }}
                    @endif
                </div>
                <div class="col-12 col-lg-6 text-lg-end">
                    <div class="summary-item">
                        Exibindo <strong>{{ $lists->firstItem() }}</strong> ate
                        <strong>{{ $lists->lastItem() }}</strong> de
                        <strong>{{ $lists->total() }}</strong> registros.
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="{{ !empty($multiSearch) && !empty($missing) ? 'col-12 col-xl-9' : 'col-12' }}">
                <div class="table-card">
                    @if (!$lists->count())
                        <div class="card-body">
                            <h4 class="text-center text-muted">SEM DADOS PARA EXIBIR</h4>
                        </div>
                    @else
                        <div class="card-header fw-bold text-bg-secondary d-flex justify-content-between align-items-center">
                            <h4 class="mb-0">LISTA DE D5</h4>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm table-hover table-striped mb-0">
                                <thead class="table-dark">
                                    <tr class="sticky-top bg-dark" style="z-index:1; top:0;">
                                        <th class="fw-bold text-start">D5 / Nota</th>
                                        <th class="fw-bold text-center">Informe</th>
                                        <th class="fw-bold text-center">Escopo</th>
                                        <th class="fw-bold text-center">Empresa</th>
                                        <th class="fw-bold text-center">Local</th>
                                        <th class="fw-bold text-center">PEP</th>
                                        <th class="fw-bold text-center">Codificacao</th>
                                        <th class="fw-bold text-center">Despacho</th>
                                        <th class="fw-bold text-center">Status</th>
                                        <th class="fw-bold text-center"></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($lists as $list)
                                        <tr class="align-middle text-center">
                                            <td class="text-start">
                                                <div class="fw-semibold">{{ $list->note_d5 ?? 'SEM D5' }}</div>
                                                <div class="small text-muted">{{ $list->note?->note ?? '---' }}</div>
                                            </td>
                                            @php
                                                $d5Associations = collect();
                                                if ($list->work_report_id) {
                                                    foreach (collect($list->WorkReport?->selected_final_scopes ?? ["general"])->filter() as $scope) {
                                                        $d5Associations->push(["report" => $list->work_report_id, "scope" => $scope]);
                                                    }
                                                }
                                                if (!$list->work_report_id) {
                                                foreach (($list->productions ?? collect()) as $production) {
                                                    foreach (($production->WorkReportFlowProductions ?? collect())->where("is_current", true)->whereNotNull("work_report_id") as $flow) {
                                                        $d5Associations->push(["report" => $flow->work_report_id, "scope" => $flow->final_scope ?: "general"]);
                                                    }
                                                }
                                                }
                                                $d5Associations = $d5Associations->unique(fn ($item) => $item["report"] . "|" . $item["scope"])->values();
                                            @endphp
                                            <td class="text-center">
                                                @forelse ($d5Associations as $association)
                                                    <span class="badge bg-light text-dark">#{{ $association["report"] }}</span>
                                                @empty
                                                    <span class="text-muted">---</span>
                                                @endforelse
                                            </td>
                                            <td class="text-center">
                                                @forelse ($d5Associations as $association)
                                                    @php
                                                        $scopeLabel = match ($association["scope"]) { "connection" => "Ligação", "network" => "Rede", default => "Geral" };
                                                        $scopeClass = $association["scope"] === "connection" ? "text-bg-warning" : "text-bg-success";
                                                    @endphp
                                                    <span class="badge {{ $scopeClass }}">{{ $scopeLabel }}</span>
                                                @empty
                                                    <span class="text-muted">---</span>
                                                @endforelse
                                            </td>
                                            <td>{{ $list->company?->name }}</td>
                                            <td>{{ $list->loc_install }}</td>
                                            <td>{{ $list->pep }}</td>
                                            <td>{{ $list->codify }}</td>
                                            <td>{{ $list->dispatch_at?->format('d/m/Y H:i') }}</td>
                                            <td>
                                                <span class="badge {{ $list->is_completed ? 'text-bg-success' : 'text-bg-warning' }}">
                                                    {{ $list->is_completed ? 'Concluido' : 'Em aberto' }}
                                                </span>
                                                <span class="badge {{ $list->is_supervisioned ? 'text-bg-info' : 'text-bg-secondary' }}">
                                                    {{ $list->is_supervisioned ? 'Fiscalizado' : 'Nao fiscalizado' }}
                                                </span>
                                                <span class="badge {{ $list->is_archived ? 'text-bg-dark' : 'text-bg-light' }}">
                                                    {{ $list->is_archived ? 'Arquivado' : 'Ativo' }}
                                                </span>
                                                @if ($list->isPassive)
                                                    <span class="badge text-bg-warning">Passivo</span>
                                                @endif
                                            </td>
                                            <td>
                                                <div class="d-flex justify-content-center gap-1">
                                                    <button class="btn btn-sm btn-primary p-1"
                                                        wire:click="$dispatchTo('admin.control.d5-edit', 'getInfoResponse', [{{ $list->id }}])">
                                                        Editar
                                                    </button>
                                                    <button class="btn btn-sm btn-outline-danger p-1"
                                                        wire:click="requestDelete({{ $list->id }})">
                                                        Remover
                                                    </button>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            @if (!empty($multiSearch) && !empty($missing))
                <div class="col-12 col-xl-3">
                    <div class="table-card">
                        <div class="card-header fw-bold text-bg-secondary">
                            NAO ENCONTRADOS
                        </div>
                        <div class="card-body">
                            <ul class="list-group list-group-flush">
                                @foreach ($missing as $item)
                                    <li class="list-group-item">{{ $item }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="summary-bar mt-3">
            <div class="row align-items-center">
                <div class="col-12 col-lg-6">
                    {{ $lists->links() }}
                </div>
                <div class="col-12 col-lg-6 text-lg-end">
                    <div class="summary-item">
                        Exibindo <strong>{{ $lists->firstItem() }}</strong> ate
                        <strong>{{ $lists->lastItem() }}</strong> de
                        <strong>{{ $lists->total() }}</strong> registros.
                    </div>
                </div>
            </div>
        </div>

        <div wire:ignore.self class="modal fade" id="buscar_multi" tabindex="-1"
            aria-labelledby="buscarMultiLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content edp-bg-stategrey-50">
                    <div class="modal-header edp-bg-sprucegreen-70 text-edp-verde">
                        Buscar Multi-Notas
                    </div>
                    <div>
                        <textarea class="form-control" name="advanceSearch" id="advanceSearch" cols="50" rows="10"
                            wire:model="advanceSearch"></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-primary" wire:click="buscarMulti">OK</button>
                    </div>
                </div>
            </div>
        </div>

        @livewire('admin.control.d5-edit', key('admin-d5-edit'))
    </div>
</div>
