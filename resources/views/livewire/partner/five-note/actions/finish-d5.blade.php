<div>
    <x-show-loading />

    <div wire:ignore.self class="modal fade five-modal" id="finishD5Modal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content five-shell">
                <div class="modal-header five-hero">
                    <div>
                        <h5 class="modal-title mb-1">
                            <i class="ri-check-double-line me-1"></i>
                            Conclusao da D5 - {{ $five?->note_d5 ?: 'Numero nao gerado' }}
                        </h5>
                        <div class="five-hero-meta">
                            <span><i class="ri-file-list-3-line me-1"></i>Nota {{ $five?->note?->note ?: '---' }}</span>
                            <span><i class="ri-time-line me-1"></i>{{ optional($five?->dispatch_at)->format('d/m/Y H:i') ?: '---' }}</span>
                            @if ($five?->isPassive)
                                <span class="badge text-bg-info">Passivo</span>
                            @endif
                        </div>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fechar"
                        wire:click="clearAll"></button>
                </div>

                <div class="modal-body five-body">
                    @if ($five)
                        @php
                            $orderedProductions = ($five->productions ?? collect())->sortByDesc(function ($p) {
                                return $p->completed_at ?? $p->created_at;
                            });
                            $files = $five->EvidenceFiles ?? collect();
                            $evidenceGroups = [
                                [
                                    'key' => 'partner',
                                    'title' => 'Evidências da empreiteira',
                                    'empty' => 'A empreiteira ainda não anexou evidências.',
                                    'files' => $files->filter(fn ($file) => strtoupper((string) $file->origin) === 'EMPREITEIRA')->values(),
                                    'page' => $partnerEvidencePage,
                                ],
                                [
                                    'key' => 'inspection',
                                    'title' => 'Evidências da fiscalização',
                                    'empty' => 'A fiscalização ainda não anexou evidências.',
                                    'files' => $files->filter(fn ($file) => strtoupper((string) $file->origin) === 'FISCALIZACAO')->values(),
                                    'page' => $inspectionEvidencePage,
                                ],
                                [
                                    'key' => 'legacy',
                                    'title' => 'Evidências sem origem identificada',
                                    'empty' => 'Não há anexos antigos sem origem identificada.',
                                    'files' => $files->filter(fn ($file) => blank($file->origin))->values(),
                                    'page' => $legacyEvidencePage,
                                ],
                            ];
                            $closingScopes = collect($five->WorkReport?->selected_final_scopes ?? [])
                                ->filter()
                                ->map(fn ($scope) => (string) $scope);
                            if ($closingScopes->isEmpty()) {
                                $closingScopes = collect($five->productions ?? [])
                                    ->flatMap(fn ($production) => ($production->WorkReportFlowProductions ?? collect())
                                        ->where('is_current', true)
                                        ->pluck('final_scope'))
                                    ->filter()
                                    ->map(fn ($scope) => (string) $scope);
                            }
                            $closingScopes = $closingScopes->unique()->values();
                        @endphp

                        <div class="row g-3">
                            <div class="col-12 col-lg-8">
                                <section class="five-panel">
                                    <h6 class="five-title"><i class="ri-layout-grid-line me-1"></i>Dados da D5</h6>
                                    <div class="five-grid">
                                        <div class="five-field">
                                            <div class="five-k">Local instalacao</div>
                                            <div class="five-v">{{ $five->loc_install ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Conjunto</div>
                                            <div class="five-v">{{ $five->conjunto ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">PEP</div>
                                            <div class="five-v">{{ $five->pep ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Empresa</div>
                                            <div class="five-v">{{ $five->company?->name ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Motivo</div>
                                            <div class="five-v">{{ $five->reason ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Codificacao</div>
                                            <div class="five-v">{{ $five->codify ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Escopo encerrado</div>
                                            <div class="five-v d-flex flex-wrap gap-1">
                                                @forelse ($closingScopes as $scope)
                                                    <span class="badge {{ $scope === 'network' ? 'text-bg-primary' : ($scope === 'connection' ? 'text-bg-warning' : 'text-bg-secondary') }}">
                                                        {{ $scope === 'network' ? 'Rede' : ($scope === 'connection' ? 'Ligacao' : 'Geral') }}
                                                    </span>
                                                @empty
                                                    ---
                                                @endforelse
                                            </div>
                                        </div>
                                    </div>

                                    <div class="five-details mt-3">
                                        <div class="d-flex align-items-center justify-content-between gap-2 mb-1">
                                            <div class="five-k mb-0">Detalhes</div>
                                            @if ($five->isPassive)
                                                <button type="button" class="btn btn-sm btn-outline-info five-inline-btn"
                                                    wire:click="startEditDescription">
                                                    <i class="ri-edit-2-line me-1"></i>Editar
                                                </button>
                                            @endif
                                        </div>
                                        <div class="five-note-box five-note-box--scrollable">{{ $five->description ?: '---' }}</div>
                                    </div>
                                </section>

                                @if ($five->isPassive && $editingDescription)
                                    <section class="five-panel mt-3 five-passive">
                                        <h6 class="five-title"><i class="ri-tools-line me-1"></i>Edicao do passivo</h6>
                                        <label class="five-k mb-1" for="description">Detalhes</label>
                                        <textarea id="description" class="form-control five-field-input" rows="3" wire:model.defer="five.description"></textarea>
                                        <div class="d-flex justify-content-end gap-2 mt-3">
                                            <button class="btn btn-outline-secondary" wire:click="cancelEditDescription">Fechar</button>
                                            <button class="btn btn-outline-info" wire:click="savePassiveDetails">Salvar detalhes</button>
                                        </div>
                                    </section>
                                @endif

                                <section class="five-panel mt-3">
                                    <h6 class="five-title"><i class="ri-attachment-2 me-1"></i>Evidencias anexadas</h6>
                                    <nav class="five-evidence-tabs" aria-label="Origem das evidências">
                                        @foreach ($evidenceGroups as $group)
                                            <button type="button"
                                                class="five-evidence-tab @if ($evidenceTab === $group['key']) is-active @endif"
                                                wire:click="selectEvidenceTab('{{ $group['key'] }}')"
                                                wire:key="finish-d5-evidence-tab-{{ $group['key'] }}">
                                                {{ $group['title'] }}
                                                <span>{{ $group['files']->count() }}</span>
                                            </button>
                                        @endforeach
                                    </nav>

                                    @foreach ($evidenceGroups as $group)
                                        @if ($evidenceTab !== $group['key'])
                                            @continue
                                        @endif
                                        @php
                                            $groupFiles = $group['files'];
                                            $lastPage = max(1, (int) ceil($groupFiles->count() / $evidencePerPage));
                                            $currentPage = min($group['page'], $lastPage);
                                            $pagedFiles = $groupFiles->forPage($currentPage, $evidencePerPage)->values();
                                        @endphp

                                        <section class="five-evidence-group">
                                            <div class="five-evidence-group-title">
                                                <span>{{ $group['title'] }}</span>
                                                <span class="badge text-bg-light">{{ $groupFiles->count() }}</span>
                                            </div>

                                            @if ($groupFiles->isEmpty())
                                                <div class="five-empty">{{ $group['empty'] }}</div>
                                            @else
                                                {{-- Arquivos no padrão (<x-ops.files>): imagem abre no carrossel do sistema, por cima do modal, e fechar o carrossel não fecha o modal. --}}
                                                <x-ops.files :files="$pagedFiles" gallery="finish-d5-evidence" download-action="dowloadFile" />

                                                @if ($lastPage > 1)
                                                    <nav class="five-evidence-pagination mt-3" aria-label="Paginação de evidências">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                            wire:click="previousEvidencePage('{{ $group['key'] }}')" @disabled($currentPage === 1)>
                                                            <i class="ri-arrow-left-s-line"></i> Anterior
                                                        </button>
                                                        <span>Página {{ $currentPage }} de {{ $lastPage }}</span>
                                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                                            wire:click="nextEvidencePage('{{ $group['key'] }}', {{ $lastPage }})"
                                                            @disabled($currentPage === $lastPage)>
                                                            Próxima <i class="ri-arrow-right-s-line"></i>
                                                        </button>
                                                    </nav>
                                                @endif
                                            @endif
                                        </section>
                                    @endforeach

                                    <div class="mt-3">
                                        <div class="five-evidence-upload-title">Adicionar evidências da empreiteira</div>
                                        @livewire('files.evidence.upload-evidence', ['five' => $five, 'type' => 'D5', 'origin' => 'EMPREITEIRA'], key('finish-d5-evidence-' . $five->id . '-' . $evidenceKey))
                                    </div>
                                </section>
                            </div>

                            <div class="col-12 col-lg-4">
                                <section class="five-panel five-panel--conclusion h-100">
                                    <h6 class="five-title"><i class="ri-check-line me-1"></i>Concluir D5</h6>

                                    <div class="five-details">
                                        <label for="responsibleName" class="five-k mb-1">
                                            Responsavel pela informacao <span class="text-danger">*</span>
                                        </label>
                                        <input type="text" class="form-control five-field-input @error('five.name') is-invalid @enderror"
                                            id="responsibleName" wire:model.bounce.1s="five.name"
                                            placeholder="Digite o nome do responsavel">
                                        @error('five.name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="five-details mt-3">
                                        <label for="observations" class="five-k mb-1">Observacoes</label>
                                        <textarea class="form-control five-field-input @error('observations') is-invalid @enderror" id="observations"
                                            wire:model.defer="observations" rows="4" placeholder="Digite as observacoes"></textarea>
                                        @error('observations')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                    <div class="five-info mt-3">
                                        <ul class="mb-0 ps-3">
                                            <li>Ao encerrar, registraremos a data/hora da conclusao.</li>
                                            <li>As evidencias anexadas ficam vinculadas a esta D5.</li>
                                        </ul>
                                    </div>

                                    <div class="five-details five-history mt-3">
                                        <div class="five-k mb-2">Historico de conclusoes</div>
                                        <div class="five-history-scroll">
                                            @forelse ($orderedProductions as $production)
                                                <article class="five-item">
                                                <div class="five-dot"></div>
                                                <div class="five-item-body">
                                                    <div class="five-item-head">
                                                        <span class="five-badge">{{ $production->service?->service ?? 'Servico' }}</span>
                                                        <span class="five-date">
                                                            {{ ($production->completed_at ?? $production->created_at)?->format('d/m/Y H:i') ?: '---' }}
                                                        </span>
                                                    </div>
                                                    <div class="five-line"><strong>Responsavel:</strong>
                                                        {{ $production->user?->name ?? '---' }}
                                                        @if ($production->User?->email)
                                                            <span class="teams-contact-icon ms-1" title="Entrar em contato"
                                                                onclick="window.open('msteams://teams.microsoft.com/l/chat/0/0?users={{ $production->User?->email }}', '_blank')">
                                                                <i class="bx bxl-microsoft-teams align-middle"></i>
                                                            </span>
                                                        @endif
                                                    </div>
                                                    <div class="five-line"><strong>Resultado:</strong>
                                                        {{ $production->analise?->conclusion ?? 'Nao informado' }}
                                                    </div>
                                                    @if (!empty($production->analise?->info))
                                                        <div class="five-subnote">{!! nl2br(e($production->analise?->info)) !!}</div>
                                                    @endif
                                                </div>
                                                </article>
                                            @empty
                                                <div class="five-empty">Sem historico de conclusoes.</div>
                                            @endforelse
                                        </div>
                                    </div>
                                </section>
                            </div>
                        </div>
                    @else
                        <div class="five-empty text-center">Nenhuma informacao carregada.</div>
                    @endif
                </div>

                <div class="modal-footer five-footer">
                    @if ($isSaving)
                        <div wire:poll.5s="checkSavingTimeout" class="d-none"></div>
                    @endif
                    @if ($errors->any())
                        <div class="alert alert-warning py-1 px-2 mb-0 me-auto small" role="alert">
                            <i class="ri-error-warning-line me-1"></i>{{ $errors->first() }}
                        </div>
                    @endif
                    <button class="btn btn-outline-secondary" data-bs-dismiss="modal" wire:click="clearAll">Cancelar</button>
                    <button class="btn btn-success" wire:click="finishD5" @disabled($isSaving)
                        wire:loading.attr="disabled" wire:target="finishD5,toSave,evidenceSaved,evidenceSaveFailed">
                        @if ($isSaving)
                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Encerrando...
                        @else
                            <i class="ri-checkbox-circle-line me-1"></i>Encerrar
                        @endif
                    </button>
                </div>
            </div>
        </div>
    </div>

    @php
        $galleryImageFiles = collect();
        if ($five) {
            $galleryImageFiles = ($five->EvidenceFiles ?? collect())->filter(function ($file) {
                $ext = strtolower(pathinfo($file->original_name ?: $file->path ?: '', PATHINFO_EXTENSION));
                return in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'], true);
            })->values();
        }
    @endphp

    <style>
        .five-modal .modal-dialog {
            max-width: min(1400px, 96vw);
            margin: 1rem auto;
        }

        .five-modal .five-shell {
            border: 0;
            border-radius: 18px;
            overflow: hidden;
            max-height: calc(100vh - 2rem);
            background: #f3f6fb;
            box-shadow: 0 24px 55px rgba(15, 23, 42, .28);
        }

        .five-modal .five-hero {
            border: 0;
            color: #f8fafc;
            background: linear-gradient(130deg, #0f172a 0%, #0f766e 68%, #0b4d4a 100%);
        }

        .five-modal .five-hero-meta {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            font-size: .85rem;
            opacity: .92;
        }

        .five-modal .five-body {
            padding: 1rem;
            overflow-y: auto;
            background:
                radial-gradient(circle at 10% 0%, rgba(226, 232, 240, .8), transparent 45%),
                radial-gradient(circle at 90% 100%, rgba(204, 251, 241, .65), transparent 50%),
                #f3f6fb;
        }

        .five-modal .five-panel {
            background: #fff;
            border: 1px solid #dbe3ef;
            border-radius: 14px;
            padding: 1rem;
            box-shadow: 0 10px 24px rgba(15, 23, 42, .06);
        }

        .five-modal .five-panel--conclusion {
            background: linear-gradient(180deg, #f0fdf4 0%, #f7fee7 100%);
            border-color: #86efac;
            box-shadow: 0 12px 28px rgba(22, 163, 74, .14);
        }

        .five-modal .five-title {
            margin: 0 0 .75rem;
            font-size: .9rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #334155;
            font-weight: 700;
        }

        .five-modal .five-grid {
            display: grid;
            gap: .65rem;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .five-modal .five-field {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: .55rem .65rem;
            background: #f8fafc;
        }

        .five-modal .five-k {
            font-size: .72rem;
            text-transform: uppercase;
            letter-spacing: .06em;
            color: #64748b;
            font-weight: 700;
        }

        .five-modal .five-v {
            color: #0f172a;
            font-weight: 600;
            margin-top: .15rem;
            word-break: break-word;
        }

        .five-modal .five-note-box {
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: .7rem;
            background: #f8fafc;
            color: #334155;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .five-modal .five-note-box--scrollable {
            max-height: 9rem;
            overflow-y: auto;
        }

        .five-modal .five-inline-btn {
            border-radius: 999px;
            font-weight: 600;
        }

        .five-modal .five-passive {
            border-color: #fed7aa;
            background: linear-gradient(145deg, #fff7ed, #ffffff);
        }

        .five-modal .five-field-input {
            border: 1px solid #cbd5e1;
            border-radius: 10px;
            background: #fff;
        }

        .five-modal .five-field-input:focus {
            border-color: #22c55e;
            box-shadow: 0 0 0 .2rem rgba(34, 197, 94, .14);
        }

        .five-modal .five-info {
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            background: #f8fafc;
            color: #475569;
            padding: .7rem;
            font-size: .9rem;
        }

        .five-modal .five-evidence-group {
            border-top: 1px solid #e2e8f0;
            margin-top: .85rem;
            padding-top: .85rem;
        }

        .five-modal .five-evidence-tabs {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
            margin-bottom: .85rem;
        }

        .five-modal .five-evidence-tab {
            align-items: center;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            color: #475569;
            display: inline-flex;
            font-size: .72rem;
            font-weight: 700;
            gap: .35rem;
            padding: .35rem .6rem;
        }

        .five-modal .five-evidence-tab:hover {
            background: #eef2ff;
            border-color: #818cf8;
        }

        .five-modal .five-evidence-tab.is-active {
            background: #0f766e;
            border-color: #0f766e;
            color: #fff;
        }

        .five-modal .five-evidence-tab span {
            align-items: center;
            background: rgba(15, 23, 42, .1);
            border-radius: 999px;
            display: inline-flex;
            height: 1.15rem;
            justify-content: center;
            min-width: 1.15rem;
            padding: 0 .25rem;
        }

        .five-modal .five-evidence-tab.is-active span {
            background: rgba(255, 255, 255, .22);
        }

        .five-modal .five-evidence-group:first-of-type {
            border-top: 0;
            margin-top: 0;
            padding-top: 0;
        }

        .five-modal .five-evidence-group-title,
        .five-modal .five-evidence-upload-title {
            color: #475569;
            font-size: .75rem;
            font-weight: 700;
            letter-spacing: .05em;
            margin-bottom: .55rem;
            text-transform: uppercase;
        }

        .five-modal .five-evidence-group-title {
            align-items: center;
            display: flex;
            justify-content: space-between;
        }

        .five-modal .five-evidence-upload-title {
            border-top: 1px solid #e2e8f0;
            margin-top: 1rem;
            padding-top: .85rem;
        }

        .five-modal .five-evidence-pagination {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
            color: #64748b;
            font-size: .82rem;
        }

        .five-modal .five-item {
            position: relative;
            padding-left: 1rem;
            margin-bottom: .85rem;
        }

        .five-modal .five-item:last-child {
            margin-bottom: 0;
        }

        .five-modal .five-item::before {
            content: "";
            position: absolute;
            left: 4px;
            top: 0;
            bottom: -10px;
            width: 2px;
            background: #dbe3ef;
        }

        .five-modal .five-item:last-child::before {
            bottom: 14px;
        }

        .five-modal .five-history-scroll {
            max-height: 27rem;
            overflow-y: auto;
            padding-right: .35rem;
        }

        .five-modal .five-dot {
            position: absolute;
            left: 0;
            top: 6px;
            width: 10px;
            height: 10px;
            border-radius: 999px;
            border: 2px solid #fff;
            background: #16a34a;
            box-shadow: 0 0 0 3px rgba(22, 163, 74, .16);
        }

        .five-modal .five-item-body {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: .7rem .75rem;
            background: #f8fafc;
        }

        .five-modal .five-item-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: .5rem;
            margin-bottom: .35rem;
        }

        .five-modal .five-badge {
            display: inline-block;
            font-size: .74rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: .04em;
            color: #155e75;
            background: #ecfeff;
            border: 1px solid #bae6fd;
            border-radius: 999px;
            padding: .15rem .45rem;
        }

        .five-modal .five-date {
            font-size: .78rem;
            color: #64748b;
            white-space: nowrap;
        }

        .five-modal .five-line {
            color: #334155;
            line-height: 1.35;
            margin-bottom: .2rem;
        }

        .five-modal .five-subnote {
            margin-top: .45rem;
            border-top: 1px dashed #cbd5e1;
            padding-top: .45rem;
            color: #475569;
            font-size: .9rem;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .five-modal .teams-contact-icon {
            cursor: pointer;
            display: inline-block;
            transition: all .2s ease;
            padding: 2px 4px;
            border-radius: 4px;
        }

        .five-modal .teams-contact-icon:hover {
            background: rgba(0, 120, 212, .1);
            transform: scale(1.04);
        }

        .five-modal .five-empty {
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            background: #f8fafc;
            color: #64748b;
            padding: .8rem;
        }

        .five-modal .five-footer {
            border-top: 1px solid #dbe3ef;
            background: #f8fafc;
        }

        @media (max-width: 991px) {
            .five-modal .five-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <script>
        window.addEventListener('finish-d5-validation-failed', function() {
            const field = document.querySelector('#finishD5Modal .is-invalid');
            if (field) {
                field.scrollIntoView({ behavior: 'smooth', block: 'center' });
                field.focus({ preventScroll: true });
            }
        });
    </script>
</div>
