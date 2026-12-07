<div>
    <x-show-loading />

    <div wire:ignore.self class="modal fade five-modal" id="fiveNoteModal" tabindex="-1"
        aria-labelledby="fiveNoteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content five-shell">
                <div class="modal-header five-hero">
                    <div>
                        <h5 class="modal-title mb-1" id="fiveNoteModalLabel">
                            <i class="ri-honour-line me-1"></i>
                            Detalhes da D5 - {{ $five?->note_d5 ?: 'Numero nao gerado' }}
                        </h5>
                        <div class="five-hero-meta">
                            <span><i class="ri-file-list-3-line me-1"></i>Nota {{ $five?->note?->note ?: '---' }}</span>
                            <span><i class="ri-time-line me-1"></i>{{ $five?->created_at?->format('d/m/Y H:i') ?: '---' }}</span>
                        </div>
                        @if ($five)
                            <div class="five-hero-delivered {{ $five->completed_at ? 'is-delivered' : 'is-waiting' }}">
                                <i class="ri-reply-line me-1"></i>
                                @if ($five->completed_at)
                                    {{-- Um span só: o contêiner é flex e descartaria os espaços em volta do <strong>. --}}
                                    <span>Entregue pela empreiteira em <strong>{{ $five->completed_at->format('d/m/Y') }}</strong> às {{ $five->completed_at->format('H:i') }}</span>
                                @else
                                    <span>Aguardando a entrega da empreiteira</span>
                                @endif
                            </div>
                        @endif
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>

                <div class="modal-body five-body">
                    @if ($five)
                        @php
                            $lastComment = $five->Comments?->sortByDesc('created_at')->first();
                            $d5Status = \App\Services\D5\D5StatusPresenter::status($five);
                            $d5Solution = \App\Services\D5\D5StatusPresenter::solution($five);
                            $files = $five->EvidenceFiles ?? collect();
                            $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'svg'];
                            $allImageFiles = $files->filter(function ($file) use ($imageExtensions) {
                                $ext = strtolower(pathinfo($file->original_name ?: $file->path ?: '', PATHINFO_EXTENSION));
                                return in_array($ext, $imageExtensions, true);
                            })->values();
                            $galleryIndexById = $allImageFiles->pluck('id')->flip();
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
                            // A D5 se liga a UM informe (report) + escopo, ponto. Fiscalizacao/Pagamento/
                            // Publicacao sao atividades relacionadas (etapas de execucao), nao uma dimensao
                            // separada de vinculo - por isso nao existe "Obra: Fiscalizacao" vs "Obra: Pagamento".
                            $d5Associations = collect();
                            if ($five->work_report_id) {
                                $reportScopes = collect($five->WorkReport?->selected_final_scopes ?? [])->filter()->values();
                                if ($reportScopes->isEmpty()) {
                                    $reportScopes = collect(["general"]);
                                }
                                foreach ($reportScopes as $reportScope) {
                                    $scope = match ($reportScope) {
                                        "connection" => ["label" => "Ligação", "class" => "text-bg-warning"],
                                        "network" => ["label" => "Rede", "class" => "text-bg-success"],
                                        default => ["label" => "Geral", "class" => "text-bg-success"],
                                    };
                                    $d5Associations->push([
                                        "report" => $five->work_report_id,
                                        "scope" => $scope["label"],
                                        "class" => $scope["class"],
                                    ]);
                                }
                            }
                            if (!$five->work_report_id) {
                            $d5LinkedFlows = ($five->productions ?? collect())
                                ->flatMap(fn ($d5Production) => ($d5Production->WorkReportFlowProductions ?? collect())
                                    ->where("is_current", true)
                                    ->whereNotNull("work_report_id"))
                                // O mesmo informe pode estar linkado por mais de uma producao
                                // (fiscalizacao e pagamento, por exemplo) - mostra uma vez so.
                                ->unique("work_report_id");

                            foreach ($d5LinkedFlows as $d5Flow) {
                                $scope = match ($d5Flow->final_scope) {
                                    "connection" => ["label" => "Ligação", "class" => "text-bg-warning"],
                                    "network" => ["label" => "Rede", "class" => "text-bg-success"],
                                    default => ["label" => "Geral", "class" => "text-bg-success"],
                                };
                                $d5Associations->push([
                                    "report" => $d5Flow->work_report_id,
                                    "scope" => $scope["label"],
                                    "class" => $scope["class"],
                                ]);
                            }
                            }
                            $d5Associations = $d5Associations->unique(fn ($association) => $association["report"] . "|" . $association["scope"]);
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
                                            <div class="five-v">{{ $five->company->name ?? '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Causa</div>
                                            <div class="five-v">{{ $five->reason ?: '---' }}</div>
                                        </div>
                                        <div class="five-field">
                                            <div class="five-k">Motivo</div>
                                            <div class="five-v">{{ $five->codify ?: '---' }}</div>
                                        </div>
                                    </div>

                                    <div class="five-details mt-3">
                                        <div class="five-k mb-1">Detalhes</div>
                                        <div class="five-note-box five-note-box--scrollable">{{ $five->description ?: '---' }}</div>
                                    </div>
                                </section>

                                <section class="five-panel mt-3">
                                    <h6 class="five-title"><i class="ri-links-line me-1"></i>Vinculo da D5</h6>
                                    <div class="d-grid gap-2">
                                        @forelse ($d5Associations as $association)
                                            <div class="d-flex flex-wrap align-items-center gap-1 border-bottom pb-2">
                                                @if ($association["report"])
                                                    <span class="badge bg-light text-dark">Informe #{{ $association["report"] }}</span>
                                                @endif
                                                <span class="badge {{ $association["class"] }}">{{ $association["scope"] }}</span>
                                            </div>
                                        @empty
                                            <div><span class="badge text-bg-secondary">Legada / Nota</span></div>
                                        @endforelse
                                    </div>
                                </section>

                                <section class="five-panel mt-3">
                                    <h6 class="five-title"><i class="ri-history-line me-1"></i>Histórico de atividades</h6>

                                    {{-- Cada atividade diz em que situação está (D5ProductionTimeline); "Resultado" só depois de concluída. --}}
                                    <div class="five-history-scroll closure-dash ops-list">
                                        @if ($timeline)
                                            {{-- Marcador com o ícone da situação (aberta pulsa, pausa brilha); o traço liga só um marcador ao seguinte. --}}
                                            <ol class="ops-tl is-compact">
                                                @foreach ($timeline as $item)
                                                    <li class="ops-tl-item">
                                                        <span class="ops-tl-rail">
                                                            <span class="ops-tl-node tone-{{ $item['tone'] }} {{ $item['motion'] }}" title="{{ $item['label'] }}">
                                                                <i class="{{ $item['node'] }}" aria-hidden="true"></i>
                                                            </span>
                                                        </span>
                                                        <div class="five-item-body">
                                                            <div class="five-item-head">
                                                                <span class="d-inline-flex flex-wrap align-items-center gap-1">
                                                                    <span class="five-badge">{{ $item['service'] }}</span>
                                                                    <x-ops.badge sm :tone="$item['tone']" :icon="$item['icon']" :label="$item['label']" hint="Situação desta atividade" />
                                                                </span>
                                                                <span class="five-date" title="{{ $item['state'] === 'done' ? 'Concluída em' : 'Atribuída em' }}">
                                                                    {{ ($item['doneAt'] ?? $item['assignedAt'])?->format('d/m/Y H:i') ?: '—' }}
                                                                </span>
                                                            </div>
                                                            <div class="five-line"><strong>Responsável:</strong> {{ $item['user'] ?: '—' }}@if ($item['company']) <span class="text-muted">· {{ $item['company'] }}</span>@endif</div>
                                                            <div class="five-line"><strong>Atribuída em:</strong> {{ $item['assignedAt']?->format('d/m/Y H:i') ?: '—' }}</div>

                                                            @if ($item['state'] === 'done')
                                                                <div class="five-line"><strong>Concluída em:</strong> {{ $item['doneAt']?->format('d/m/Y H:i') ?: '—' }}</div>
                                                                <div class="five-line"><strong>Resultado:</strong> {{ $item['result'] ?: 'Sem resultado registrado' }}</div>
                                                                @if (filled($item['resultInfo']))
                                                                    <div class="five-subnote">{{ $item['resultInfo'] }}</div>
                                                                @endif
                                                            @elseif ($item['state'] === 'paused')
                                                                <div class="five-line"><strong>Em pausa desde:</strong> {{ $item['pause']['since']?->format('d/m/Y H:i') ?? '—' }}@if ($item['pause']['user'] ?? null) <span class="text-muted">· por {{ $item['pause']['user'] }}</span>@endif</div>
                                                                <div class="five-line"><strong>Motivo da pausa:</strong></div>
                                                                <div class="five-subnote">{{ $item['pause']['info'] ?? 'Motivo não registrado.' }}</div>
                                                            @else
                                                                <div class="five-line text-muted">{{ $item['state'] === 'progress' ? 'Em andamento: ainda sem resultado.' : 'Atribuída, ainda não iniciada: sem resultado.' }}</div>
                                                            @endif
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ol>
                                        @else
                                            <div class="five-empty">Nenhuma atividade relacionada.</div>
                                        @endif
                                    </div>
                                </section>
                            </div>

                            <div class="col-12 col-lg-4">
                                <section class="five-panel h-100">
                                    <h6 class="five-title"><i class="ri-chat-1-line me-1"></i>Resumo</h6>

                                    <div class="five-state-card mb-3">
                                        <div class="five-state-row">
                                            <span class="five-k">Status da D5</span>
                                            <span class="badge {{ $d5Status['color'] }}">{{ $d5Status['label'] }}</span>
                                        </div>

                                        <div class="five-state-divider"></div>

                                        <div class="five-state-row">
                                            <span class="five-k">Solução</span>
                                            @if ($d5Solution)
                                                <span class="badge {{ $d5Solution['color'] }}">{{ $d5Solution['label'] }}</span>
                                            @else
                                                <span class="five-state-muted">Ainda não fiscalizada</span>
                                            @endif
                                        </div>

                                        @if ($d5Solution)
                                            <div class="five-state-meta">
                                                <span><i class="ri-user-line me-1"></i>{{ $d5Solution['by'] ?: '---' }}</span>
                                                @if ($d5Solution['at'])
                                                    <span><i class="ri-time-line me-1"></i>{{ $d5Solution['at']->format('d/m/Y H:i') }}</span>
                                                @endif
                                            </div>
                                            @if ($d5Solution['info'])
                                                <p class="five-state-info">{{ $d5Solution['info'] }}</p>
                                            @endif
                                        @endif
                                    </div>

                                    <div class="five-stats">
                                        <div class="five-stat">
                                            <span>Produções</span>
                                            <strong>{{ $five->productions->count() }}</strong>
                                        </div>
                                        <div class="five-stat">
                                            <span>Arquivos</span>
                                            <strong>{{ $five->EvidenceFiles->count() }}</strong>
                                        </div>
                                    </div>

                                    @php
                                        $answeredName = $five->name ?: ($five->answeredBy?->name ?: 'Não informado');
                                        $answeredUser = ($five->answeredBy && $five->name && strcasecmp(trim($five->name), trim($five->answeredBy->name)) !== 0)
                                            ? $five->answeredBy->name
                                            : null;
                                    @endphp

                                    <div class="five-details mt-3">
                                        <div class="five-k mb-1">Quem respondeu a D5</div>
                                        <div class="five-note-box five-note-box--compact">
                                            <div class="five-answer-name">{{ $answeredName }}</div>
                                            @if ($answeredUser)
                                                <div class="five-answer-sub">Usuário do sistema: {{ $answeredUser }}</div>
                                            @endif
                                        </div>
                                    </div>

                                    <div class="five-details mt-3">
                                        <div class="five-k mb-1">Última observação</div>
                                        <div class="five-note-box five-note-box--scrollable @if (!$lastComment?->message) is-empty @endif">{{ $lastComment?->message ?: 'Sem observações registradas.' }}</div>
                                    </div>

                                    <div class="five-details mt-3">
                                        <div class="five-k mb-2">Galeria de arquivos</div>
                                        <nav class="five-evidence-tabs" aria-label="Origem das evidências">
                                            @foreach ($evidenceGroups as $group)
                                                <button type="button"
                                                    class="five-evidence-tab @if ($evidenceTab === $group['key']) is-active @endif"
                                                    wire:click="selectEvidenceTab('{{ $group['key'] }}')"
                                                    wire:key="d5-details-evidence-tab-{{ $group['key'] }}">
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
                                                $imageFiles = $pagedFiles->filter(function ($file) use ($imageExtensions) {
                                                    $ext = strtolower(pathinfo($file->original_name ?: $file->path ?: '', PATHINFO_EXTENSION));
                                                    return in_array($ext, $imageExtensions, true);
                                                })->values();
                                                $otherFiles = $pagedFiles->filter(fn ($file) => !$imageFiles->contains('id', $file->id));
                                            @endphp

                                            <section class="five-evidence-group">
                                                <div class="five-evidence-group-title">
                                                    <span>{{ $group['title'] }}</span>
                                                    <span class="badge text-bg-light">{{ $groupFiles->count() }}</span>
                                                </div>

                                                @if ($groupFiles->isEmpty())
                                                    <div class="five-empty">{{ $group['empty'] }}</div>
                                                @else
                                                    @if ($imageFiles->isNotEmpty())
                                                        <div class="five-gallery-grid">
                                                            @foreach ($imageFiles as $index => $file)
                                                                <div class="five-thumb-card">
                                                                    <button type="button" class="five-thumb-trigger"
                                                                        data-bs-toggle="modal" data-bs-target="#fiveGalleryModal"
                                                                        data-index="{{ $galleryIndexById[$file->id] ?? $index }}">
                                                                        <img src="{{ route('files.evidence.preview', ['file' => $file->id, 'thumbnail' => 1, 'v' => optional($file->updated_at)->timestamp]) }}"
                                                                            alt="{{ $file->original_name ?: 'Evidencia' }}"
                                                                            loading="lazy">
                                                                    </button>
                                                                    <a href="#" wire:click.prevent="downloadFile({{ $file->id }})"
                                                                        class="five-thumb-download" title="Download pelo storage">
                                                                        <i class="ri-download-2-line"></i>
                                                                    </a>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif

                                                    @if ($otherFiles->isNotEmpty())
                                                        <div class="five-file-list mt-2">
                                                            @foreach ($otherFiles as $file)
                                                                <div class="five-file-item">
                                                                    <i class="ri-attachment-2"></i>
                                                                    <span>{{ $file->original_name ?: basename($file->path) }}</span>
                                                                    <a href="#" wire:click.prevent="downloadFile({{ $file->id }})"
                                                                        class="five-download-link" title="Download pelo storage">
                                                                        <i class="ri-download-2-line"></i>
                                                                    </a>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    @endif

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
                                    </div>
                                </section>
                            </div>
                        </div>
                    @else
                        <div class="five-empty text-center">Nenhuma informacao carregada.</div>
                    @endif
                </div>

                <div class="modal-footer five-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Fechar</button>
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade five-gallery-modal" id="fiveGalleryModal" tabindex="-1"
        aria-labelledby="fiveGalleryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-xl">
            <div class="modal-content five-gallery-shell">
                <div class="modal-header">
                    <h5 class="modal-title" id="fiveGalleryModalLabel">Galeria de evidencias</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if (!empty($allImageFiles) && $allImageFiles->isNotEmpty())
                        <div id="fiveGalleryCarousel" class="carousel slide" data-bs-ride="false" data-bs-interval="false">
                            <div class="carousel-inner">
                                @foreach ($allImageFiles as $index => $file)
                                    <div class="carousel-item @if ($index === 0) active @endif">
                                        <div class="five-gallery-image-wrap">
                                            <img src="{{ route('files.evidence.preview', ['file' => $file->id, 'v' => optional($file->updated_at)->timestamp]) }}" class="d-block w-100"
                                                alt="{{ $file->original_name ?: 'Evidencia' }}">
                                        </div>
                                        <div class="five-gallery-caption">
                                            <span>{{ $file->original_name ?: basename($file->path) }}</span>
                                            <a href="#" wire:click.prevent="downloadFile({{ $file->id }})"
                                                class="five-gallery-download" title="Download pelo storage">
                                                <i class="ri-download-2-line"></i>
                                            </a>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            <button class="carousel-control-prev" type="button" data-bs-target="#fiveGalleryCarousel"
                                data-bs-slide="prev">
                                <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                                <span class="visually-hidden">Anterior</span>
                            </button>
                            <button class="carousel-control-next" type="button" data-bs-target="#fiveGalleryCarousel"
                                data-bs-slide="next">
                                <span class="carousel-control-next-icon" aria-hidden="true"></span>
                                <span class="visually-hidden">Proximo</span>
                            </button>
                        </div>
                    @else
                        <div class="five-empty text-center">Sem imagens para exibir.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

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

        .five-modal .five-hero-delivered {
            display: inline-flex;
            align-items: center;
            margin-top: .6rem;
            padding: .3rem .8rem;
            border-radius: 999px;
            font-size: .9rem;
            background: rgba(255, 255, 255, .16);
            border: 1px solid rgba(255, 255, 255, .35);
        }

        .five-modal .five-hero-delivered.is-delivered {
            background: #fde68a;
            border-color: #fbbf24;
            color: #451a03;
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
            text-align: left;
            border: 1px dashed #cbd5e1;
            border-radius: 10px;
            padding: .7rem;
            background: #f8fafc;
            color: #334155;
            white-space: pre-wrap;
            word-break: break-word;
        }

        .five-modal .five-state-card {
            text-align: left;
            border: 1px solid #dbe3ef;
            border-radius: 10px;
            background: #f8fafc;
            padding: .7rem .8rem;
        }

        .five-modal .five-state-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .75rem;
        }

        .five-modal .five-state-row .five-k {
            margin: 0;
        }

        .five-modal .five-state-row .badge {
            white-space: normal;
            text-align: right;
        }

        .five-modal .five-state-divider {
            height: 1px;
            background: #e2e8f0;
            margin: .6rem 0;
        }

        .five-modal .five-state-meta {
            display: flex;
            flex-wrap: wrap;
            gap: .25rem .9rem;
            margin-top: .5rem;
            font-size: .78rem;
            color: #64748b;
        }

        .five-modal .five-state-info {
            margin: .5rem 0 0;
            padding: .5rem .6rem;
            border-left: 3px solid #cbd5e1;
            background: #fff;
            border-radius: 0 6px 6px 0;
            color: #334155;
            font-size: .85rem;
            white-space: pre-line;
            word-break: break-word;
        }

        .five-modal .five-state-muted {
            font-size: .82rem;
            color: #94a3b8;
        }

        .five-modal .five-note-box--scrollable {
            max-height: 9rem;
            overflow-y: auto;
        }

        .five-modal .five-note-box.is-empty {
            color: #94a3b8;
            font-size: .85rem;
        }

        .five-modal .five-answer-name {
            color: #0f172a;
            font-weight: 600;
            font-size: .9rem;
        }

        .five-modal .five-answer-sub {
            margin-top: .15rem;
            font-size: .75rem;
            color: #64748b;
        }

        .five-modal .five-note-box--compact {
            padding: .42rem .6rem;
            line-height: 1.2;
        }

        .five-modal .five-history-scroll {
            max-height: 27rem;
            overflow-y: auto;
            padding-right: .35rem;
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
        }

        .five-modal .five-stats {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: .65rem;
        }

        .five-modal .five-stat {
            border: 1px solid #dbe3ef;
            border-radius: 10px;
            padding: .55rem .65rem;
            background: #f8fafc;
            display: flex;
            flex-direction: column;
            gap: .15rem;
        }

        .five-modal .five-stat span {
            font-size: .75rem;
            text-transform: uppercase;
            letter-spacing: .05em;
            color: #64748b;
            font-weight: 700;
        }

        .five-modal .five-stat strong {
            color: #0f172a;
            font-size: 1.1rem;
        }

        .five-modal .five-file-list {
            display: grid;
            gap: .45rem;
        }

        .five-modal .five-gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(92px, 1fr));
            gap: .5rem;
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

        .five-modal .five-evidence-group-title {
            align-items: center;
            color: #475569;
            display: flex;
            font-size: .75rem;
            font-weight: 700;
            justify-content: space-between;
            letter-spacing: .05em;
            margin-bottom: .55rem;
            text-transform: uppercase;
        }

        .five-modal .five-evidence-pagination {
            align-items: center;
            color: #64748b;
            display: flex;
            font-size: .82rem;
            gap: .5rem;
            justify-content: space-between;
        }

        .five-modal .five-thumb-card {
            border: 1px solid #dbe3ef;
            border-radius: 10px;
            overflow: hidden;
            background: #f8fafc;
        }

        .five-modal .five-thumb-trigger {
            border: 0;
            border-radius: 0;
            background: transparent;
            padding: 0;
            overflow: hidden;
            cursor: pointer;
            aspect-ratio: 1 / 1;
            width: 100%;
            transition: transform .14s ease, box-shadow .14s ease, border-color .14s ease;
        }

        .five-modal .five-thumb-trigger:hover {
            transform: translateY(-1px);
            border-color: #94a3b8;
            box-shadow: 0 10px 18px rgba(15, 23, 42, .14);
        }

        .five-modal .five-thumb-trigger img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }

        .five-modal .five-thumb-download {
            display: flex;
            justify-content: center;
            align-items: center;
            border-top: 1px solid #dbe3ef;
            padding: .25rem 0;
            color: #0f172a;
            text-decoration: none;
            background: #fff;
        }

        .five-modal .five-thumb-download:hover {
            background: #eef2ff;
            color: #1d4ed8;
        }

        .five-modal .five-file-item {
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: .45rem .55rem;
            color: #334155;
            background: #f8fafc;
            display: flex;
            align-items: center;
            gap: .45rem;
            min-width: 0;
        }

        .five-modal .five-file-item span {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            flex: 1 1 auto;
        }

        .five-modal .five-download-link {
            color: #0f172a;
            text-decoration: none;
            padding: .2rem;
            border-radius: 6px;
        }

        .five-modal .five-download-link:hover {
            background: #eef2ff;
            color: #1d4ed8;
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

        .five-gallery-modal .modal-dialog {
            max-width: min(1200px, 95vw);
        }

        .five-gallery-modal .five-gallery-shell {
            border: 0;
            border-radius: 16px;
            overflow: hidden;
            background: #0f172a;
            color: #e2e8f0;
            box-shadow: 0 24px 55px rgba(15, 23, 42, .4);
        }

        .five-gallery-modal .modal-header {
            border: 0;
            background: #0b1220;
        }

        .five-gallery-modal .modal-body {
            background: #020617;
            padding: .75rem;
        }

        .five-gallery-modal .five-gallery-image-wrap {
            width: 100%;
            min-height: 55vh;
            max-height: 72vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: #020617;
        }

        .five-gallery-modal .five-gallery-image-wrap img {
            width: auto;
            max-width: 100%;
            max-height: 72vh;
            object-fit: contain;
        }

        .five-gallery-modal .five-gallery-caption {
            margin-top: .5rem;
            font-size: .9rem;
            color: #cbd5e1;
            display: flex;
            justify-content: center;
            align-items: center;
            gap: .5rem;
            min-width: 0;
        }

        .five-gallery-modal .five-gallery-caption span {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .five-gallery-modal .five-gallery-download {
            color: #e2e8f0;
            text-decoration: none;
            border: 1px solid #334155;
            border-radius: 999px;
            padding: .1rem .45rem;
            flex: 0 0 auto;
        }

        .five-gallery-modal .five-gallery-download:hover {
            color: #7dd3fc;
            border-color: #7dd3fc;
        }

        .five-gallery-modal .carousel-control-prev,
        .five-gallery-modal .carousel-control-next {
            width: 10%;
        }

        @media (max-width: 991px) {
            .five-modal .five-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <script>
        (function() {
            if (window.__fiveGalleryInit) {
                return;
            }
            window.__fiveGalleryInit = true;

            document.addEventListener('click', function(event) {
                const trigger = event.target.closest('.five-thumb-trigger');
                if (!trigger) {
                    return;
                }
                const galleryEl = document.getElementById('fiveGalleryCarousel');
                if (!galleryEl || !window.bootstrap) {
                    return;
                }
                const index = Number(trigger.getAttribute('data-index') || 0);
                const carousel = bootstrap.Carousel.getOrCreateInstance(galleryEl, {
                    interval: false
                });
                carousel.to(index);
            });

            const parentModalEl = document.getElementById('fiveNoteModal');
            const childModalEl = document.getElementById('fiveGalleryModal');
            if (!parentModalEl || !childModalEl) {
                return;
            }

            childModalEl.addEventListener('show.bs.modal', function() {
                parentModalEl.classList.add('five-modal-stacked');
            });

            childModalEl.addEventListener('hidden.bs.modal', function() {
                parentModalEl.classList.remove('five-modal-stacked');
                if (window.bootstrap && !parentModalEl.classList.contains('show')) {
                    const parentModal = bootstrap.Modal.getOrCreateInstance(parentModalEl);
                    parentModal.show();
                }
            });
        })();
    </script>
</div>
