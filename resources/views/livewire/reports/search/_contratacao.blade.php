        {{-- CONTRATAÇÃO --}}
        @if ($lists->Viabilities->count())
            <section class="mp-panel mt-3">
                <div class="mp-panel-head">
                    <div>
                        <h3 class="mp-panel-title">Contratação</h3>
                        <div class="mp-panel-sub">Viabilidades da nota: contratante, prazos, responsáveis e resultado</div>
                    </div>
                    <span class="mp-pill">{{ $lists->Viabilities->count() }} {{ $lists->Viabilities->count() === 1 ? 'viabilidade' : 'viabilidades' }}</span>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0 mp-table table-min-lg">
                        <colgroup>
                            <col class="col-pct-5">
                            <col class="col-pct-8">
                            <col class="col-pct-12">
                            <col class="col-pct-8">
                            <col class="col-pct-10">
                            <col class="col-pct-10">
                            <col class="col-pct-10">
                            <col class="col-pct-10">
                            <col class="col-pct-10">
                            <col class="col-pct-10">
                            <col class="col-pct-8">
                            <col class="col-pct-5">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Ordem</th>
                                <th>Contratante</th>
                                <th>Situação</th>
                                <th>Dt Contratação</th>
                                <th>Dt Envio</th>
                                <th>Dt Retorno</th>
                                <th>Responsável</th>
                                <th>Empreiteira</th>
                                <th>Resp Informe</th>
                                <th>Viabilidade</th>
                                <th>Ação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lists->Viabilities as $v)
                                @php
                                    $formApproved = (bool) ($v->Form?->approved ?? false);
                                    $formRejected = (bool) ($v->Form?->rejected ?? false);
                                    $viabilityApproved = (bool) ($v->approved ?? false);
                                    $viabilityRejected = (bool) ($v->rejected ?? false);

                                    $approved = $formApproved || $viabilityApproved;
                                    $rejected = $formRejected || $viabilityRejected;

                                    $viabilityResultLabel = 'Em Análise';
                                    $viabilityResultTone = 'muted';
                                    $viabilityResultIcon = 'ri-time-line';
                                    if ($approved) {
                                        $viabilityResultLabel = 'Aprovada';
                                        $viabilityResultTone = 'green';
                                        $viabilityResultIcon = 'ri-checkbox-circle-line';
                                    } elseif ($rejected) {
                                        $viabilityResultLabel = 'Reprovada';
                                        $viabilityResultTone = 'red';
                                        $viabilityResultIcon = 'ri-close-circle-line';
                                    }
                                @endphp
                                <tr>
                                    <td class="text-muted">{{ $loop->iteration }}</td>
                                    <td>
                                        <div class="rs-viab-orders">
                                            @foreach ($v->Orders as $o)
                                                @php
                                                    $op = $o->Operations->where('operacao', '0010')->first();
                                                    $opPending = $op && !\Illuminate\Support\Str::startsWith($op->status, 'CONF');
                                                @endphp
                                                <span class="rs-viab-order {{ $opPending && $v?->hired_at?->lt(now()->subHours(24)) ? 'is-late' : '' }}">
                                                    {{ $o->ordem }}
                                                    @if ($opPending)
                                                        <i class="ri-alert-line" title="Operação 0010 ainda não confirmada" aria-hidden="true"></i>
                                                    @endif
                                                </span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td>
                                        <span class="rs-viab-user">
                                            @if ($v->User?->email)
                                                <button type="button" class="btn btn-link p-0 rs-click rs-viab-teams" title="Abrir conversa no Teams"
                                                    onclick="window.open('msteams://teams.microsoft.com/l/chat/0/0?users={{ $v->User?->email }}', '_blank')">
                                                    <i class="bx bxl-microsoft-teams" aria-hidden="true"></i>
                                                </button>
                                            @endif
                                            {{ $v->User?->name }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <x-ops.badge :tone="$v->hired ? 'green' : 'muted'" :label="$v->hired ? 'Contratada' : 'Não contratada'" hint="Contratado: {{ $v->hired ? 'SIM' : 'NÃO' }}" sm />
                                            <x-ops.badge :tone="$v->tacit ? 'amber' : 'muted'" :label="$v->tacit ? 'Tácita' : 'Não tácita'" hint="Tácitamente: {{ $v->tacit ? 'SIM' : 'NÃO' }}" sm />
                                        </div>
                                    </td>
                                    <td><x-ops.date :date="$v->hired_at" :time="true" /></td>
                                    <td><x-ops.date :date="$v->sended_at" :time="true" /></td>
                                    <td><x-ops.date :date="$v->returned_at" :time="true" /></td>
                                    <td>{{ $v->Engineer->name ?? '---' }}</td>
                                    <td>{{ $v->Company->name ?? '---' }}</td>
                                    <td>{{ $v->Form?->responsible ?? '---' }}</td>
                                    <td>
                                        <x-ops.badge :tone="$viabilityResultTone" :label="$viabilityResultLabel" :icon="$viabilityResultIcon" sm />
                                    </td>
                                    <td>
                                        <button type="button" class="btn btn-outline-secondary btn-sm" title="Ver detalhes da viabilidade"
                                            aria-label="Ver detalhes da viabilidade"
                                            data-bs-toggle="modal" data-bs-target="#viabilityDetailModal-{{ $v->id }}">
                                            <i class="ri-eye-line"></i>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            @foreach ($lists->Viabilities as $v)
                @php
                    $formApproved = (bool) ($v->Form?->approved ?? false);
                    $formRejected = (bool) ($v->Form?->rejected ?? false);
                    $viabilityApproved = (bool) ($v->approved ?? false);
                    $viabilityRejected = (bool) ($v->rejected ?? false);
                    $approved = $formApproved || $viabilityApproved;
                    $rejected = $formRejected || $viabilityRejected;

                    $viabilityResultLabel = 'Em Análise';
                    $viabilityResultTone = 'muted';
                    $viabilityResultIcon = 'ri-time-line';
                    if ($approved) {
                        $viabilityResultLabel = 'Aprovada';
                        $viabilityResultTone = 'green';
                        $viabilityResultIcon = 'ri-checkbox-circle-line';
                    } elseif ($rejected) {
                        $viabilityResultLabel = 'Reprovada';
                        $viabilityResultTone = 'red';
                        $viabilityResultIcon = 'ri-close-circle-line';
                    }

                    $statusIndex = (int) ($v->status ?? 0);
                    if ($statusIndex < 0 || $statusIndex > 16) {
                        $statusIndex = 0;
                    }
                    $statusMeta = \App\Custom\Viabilitiesstatus::status($statusIndex);
                    $mappedStatusLabel = $statusMeta->status ?? 'Sem Status';
                    $mappedStatusClass = $statusMeta->colorbg ?? 'text-bg-secondary';
                    $mappedStatusIcon = $statusMeta->icon ?? 'ri-information-line';
                    $mappedStatusTone = match (true) {
                        str_contains($mappedStatusClass, 'success') => 'green',
                        str_contains($mappedStatusClass, 'warning') => 'amber',
                        str_contains($mappedStatusClass, 'danger') => 'red',
                        str_contains($mappedStatusClass, 'info'), str_contains($mappedStatusClass, 'primary') => 'blue',
                        default => 'muted',
                    };

                    $formFiles = $v->Form?->Files ?? collect();
                    $viabilityFiles = $v->Files ?? collect();
                    $allFiles = $formFiles->merge($viabilityFiles)->unique('id')->values();
                    $formFileIds = $formFiles->pluck('id')->all();

                    $reasonText = $v->Form?->reason;
                    $descriptionText = $v->Form?->description;
                    $historicText = $v->Form?->historic;
                @endphp

                <div class="modal fade rs-viab-modal" id="viabilityDetailModal-{{ $v->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <div>
                                    <h5 class="rs-viab-title">Viabilidade da Nota/OV {{ $lists->note }}</h5>
                                    <div class="rs-viab-sub">Registro #{{ $v->id }} · Código do fluxo {{ $statusIndex }}</div>
                                </div>
                                <div class="d-flex align-items-center gap-2 ms-auto me-3">
                                    <x-ops.badge :tone="$viabilityResultTone" :label="$viabilityResultLabel" :icon="$viabilityResultIcon" hint="Resultado da viabilidade" />
                                    <x-ops.badge :tone="$mappedStatusTone" :label="$mappedStatusLabel" :icon="$mappedStatusIcon" hint="Status do fluxo" />
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                            </div>
                            <div class="modal-body">
                                <div class="rs-viab-section mt-0">
                                    <h6 class="rs-viab-section-title">Resumo executivo</h6>
                                    <div class="rs-fields">
                                        <div class="rs-field">
                                            <div class="rs-field-key">Resultado da viabilidade</div>
                                            <div class="rs-field-val"><x-ops.badge :tone="$viabilityResultTone" :label="$viabilityResultLabel" :icon="$viabilityResultIcon" sm /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Status do fluxo</div>
                                            <div class="rs-field-val"><x-ops.badge :tone="$mappedStatusTone" :label="$mappedStatusLabel" :icon="$mappedStatusIcon" sm /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Contratada</div>
                                            <div class="rs-field-val">{{ $v->hired ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Tácita</div>
                                            <div class="rs-field-val">{{ $v->tacit ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Concluída</div>
                                            <div class="rs-field-val">{{ $v->completed ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Cancelada</div>
                                            <div class="rs-field-val">{{ $v->canceled ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Valor</div>
                                            <div class="rs-field-val"><x-ops.money :value="isset($v->value) ? (float) $v->value : null" /></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rs-viab-section">
                                    <h6 class="rs-viab-section-title">Responsáveis</h6>
                                    <div class="rs-fields">
                                        <div class="rs-field">
                                            <div class="rs-field-key">Contratante</div>
                                            <div class="rs-field-val">{{ $v->User->name ?? '---' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Responsável</div>
                                            <div class="rs-field-val">{{ $v->Engineer->name ?? '---' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Empreiteira</div>
                                            <div class="rs-field-val">{{ $v->Company->name ?? '---' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Resp. informe</div>
                                            <div class="rs-field-val">{{ $v->Form?->responsible ?? '---' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Usuário do form</div>
                                            <div class="rs-field-val">{{ $v->Form?->User?->name ?? '---' }}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rs-viab-section">
                                    <h6 class="rs-viab-section-title">Datas</h6>
                                    <div class="rs-fields">
                                        <div class="rs-field">
                                            <div class="rs-field-key">Início</div>
                                            <div class="rs-field-val"><x-ops.date :date="$v->init_at" :time="true" /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Envio</div>
                                            <div class="rs-field-val"><x-ops.date :date="$v->sended_at" :time="true" /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Retorno</div>
                                            <div class="rs-field-val"><x-ops.date :date="$v->returned_at" :time="true" /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Decisão Eng.</div>
                                            <div class="rs-field-val"><x-ops.date :date="$v->engineer_at" :time="true" /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Contratação</div>
                                            <div class="rs-field-val"><x-ops.date :date="$v->hired_at" :time="true" /></div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Conclusão</div>
                                            <div class="rs-field-val"><x-ops.date :date="$v->completed_at" :time="true" /></div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rs-viab-section">
                                    <h6 class="rs-viab-section-title">Ordens relacionadas</h6>
                                    @if ($v->Orders->count())
                                        <div class="rs-viab-orders-wrap">
                                            @foreach ($v->Orders as $o)
                                                <x-ops.badge tone="blue" :label="$o->ordem" mono />
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-muted">Sem ordens vinculadas.</span>
                                    @endif
                                </div>

                                <div class="rs-viab-section">
                                    <h6 class="rs-viab-section-title">Campos do formulário</h6>
                                    <div class="rs-fields">
                                        <div class="rs-field">
                                            <div class="rs-field-key">Aprovado (form)</div>
                                            <div class="rs-field-val">{{ $v->Form?->approved ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Rejeitado (form)</div>
                                            <div class="rs-field-val">{{ $v->Form?->rejected ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                        <div class="rs-field">
                                            <div class="rs-field-key">Alterações</div>
                                            <div class="rs-field-val">{{ $v->Form?->changes ? 'SIM' : 'NÃO' }}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rs-viab-section">
                                    <h6 class="rs-viab-section-title">Motivo, resultado e histórico</h6>
                                    <div class="rs-viab-texts">
                                        <div>
                                            <div class="rs-viab-text-key">Motivo</div>
                                            <div class="rs-viab-text is-reason {{ $reasonText ? '' : 'is-empty' }}">{{ $reasonText ?: 'Sem motivo informado.' }}</div>
                                        </div>
                                        <div>
                                            <div class="rs-viab-text-key">Resultado / Descrição</div>
                                            <div class="rs-viab-text is-result {{ $descriptionText ? '' : 'is-empty' }}">{{ $descriptionText ?: 'Sem descrição informada.' }}</div>
                                        </div>
                                        <div>
                                            <div class="rs-viab-text-key">Histórico</div>
                                            <div class="rs-viab-text {{ $historicText ? '' : 'is-empty' }}">{{ $historicText ?: 'Sem histórico informado.' }}</div>
                                        </div>
                                    </div>
                                </div>

                                <div class="rs-viab-section">
                                    <h6 class="rs-viab-section-title">Arquivos associados à viabilidade</h6>
                                    @if ($allFiles->isNotEmpty())
                                        <div class="table-responsive">
                                            <table class="table table-sm align-middle mb-0 mp-table">
                                                <colgroup>
                                                    <col class="col-pct-30">
                                                    <col class="col-pct-15">
                                                    <col class="col-pct-10">
                                                    <col class="col-pct-20">
                                                    <col class="col-pct-15">
                                                    <col class="col-pct-10">
                                                </colgroup>
                                                <thead>
                                                    <tr>
                                                        <th>Arquivo</th>
                                                        <th>Origem</th>
                                                        <th>Ext.</th>
                                                        <th>Enviado por</th>
                                                        <th>Data</th>
                                                        <th>Ação</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach ($allFiles as $file)
                                                        <tr>
                                                            <td class="cell-wrap">{{ $file->original_name ?? $file->file_name }}</td>
                                                            <td>
                                                                @if (in_array($file->id, $formFileIds, true))
                                                                    <x-ops.badge tone="teal" label="Formulário" sm />
                                                                @else
                                                                    <x-ops.badge tone="blue" label="Viabilidade" sm />
                                                                @endif
                                                            </td>
                                                            <td>{{ strtoupper($file->ext ?? '-') }}</td>
                                                            <td>{{ $file->User->name ?? '---' }}</td>
                                                            <td><x-ops.date :date="$file->created_at" :time="true" /></td>
                                                            <td>
                                                                <a href="{{ route('files.download', ['file' => $file->id]) }}"
                                                                    class="btn btn-outline-secondary btn-sm" title="Baixar arquivo" aria-label="Baixar arquivo">
                                                                    <i class="ri-download-2-line"></i>
                                                                </a>
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @else
                                        <x-closure.empty-state icon="ri-attachment-2" title="Nenhum arquivo associado" text="Esta viabilidade não tem anexos." />
                                    @endif
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fechar</button>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        @else
            <section class="mp-panel mt-3">
                <div class="mp-panel-head">
                    <div>
                        <h3 class="mp-panel-title">Contratação</h3>
                        <div class="mp-panel-sub">Viabilidades da nota</div>
                    </div>
                    <span class="mp-pill">0 viabilidades</span>
                </div>
                <div class="mp-panel-body">
                    <x-closure.empty-state icon="ri-file-list-3-line" title="Sem informação de contratação na Nota/OV" text="Nenhuma viabilidade foi registrada para esta nota." />
                </div>
            </section>
        @endif
