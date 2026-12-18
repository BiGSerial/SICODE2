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
                                                    <x-ops.files :files="$pagedFiles" gallery="five-evidence" download-action="downloadFile" />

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
</div>
