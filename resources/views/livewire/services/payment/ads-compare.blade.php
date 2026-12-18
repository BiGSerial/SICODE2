{{-- "Comparar ADS" da lista da Medição (docs/ads/COMPONENTES_ADS.md): parceira × fiscal do informe final, por ordem + operação +
     material. Modal no padrão (<x-ops.modal>, aberto por estado); não faz parte do encerramento nem trava a Medição. --}}
<div>
    @if ($open)
        <x-ops.modal tour="ads-comparar" :title="'Comparar ADS · Nota/OV ' . $note" eyebrow="Medição" close="close" size="modal-xl modal-dialog-scrollable">
            <div class="ads-compare" data-tour="adscomparar.situacao">
                <div class="d-flex justify-content-end mb-2">
                    @switch($status)
                        @case('ok')
                            <x-ops.badge tone="green" icon="ri-check-line" label="{{ $diff && $diff['totals']['divergent'] === 0 ? 'Sem diferença' : 'Conferido' }}" />
                        @break
                        @case('pending')
                            <x-ops.badge tone="amber" icon="ri-error-warning-line" label="Conferir diferenças" />
                        @break
                        @case('fiscal_pending')
                            <x-ops.badge tone="blue" icon="ri-time-line" label="{{ $fiscalState === 'correction' ? 'Correção pedida ao fiscal' : 'Aguardando o fiscal' }}" />
                        @break
                        @case('tacit')
                            <x-ops.badge tone="blue" icon="ri-file-user-line" label="Tácita · só a ADS do fiscal" />
                        @break
                        @case('partner_missing')
                            <x-ops.badge tone="amber" icon="ri-file-search-line" label="Processar a ADS da parceira" />
                        @break
                        @default
                            <x-ops.badge tone="muted" label="Sem ADS do fiscal" />
                    @endswitch
                </div>
                <div class="row g-3 align-items-end" data-tour="adscomparar.arquivos">
                    <div class="col-md-5">
                        <label class="form-label" for="ads-partner-file">ADS da parceira <span class="text-muted fw-normal">· {{ $tacit ? 'tácita' : 'anexada ao informe' }}</span></label>
                        <input id="ads-partner-file" type="text" class="form-control text-truncate" readonly
                            value="{{ $partnerFile ? $partnerFile->file_name . '.' . strtolower($partnerFile->ext) . ' · ' . $partnerFile->created_at?->format('d/m/Y') : ($tacit ? 'Tácita: a parceira não entregou ADS' : 'O informe não tem a planilha da ADS anexada') }}">
                    </div>
                    <div class="col-md-5">
                        @if ($delivered)
                            <label class="form-label" for="ads-fiscal-file">ADS do fiscal <span class="text-muted fw-normal">· entregue na Fiscalização</span></label>
                            <input id="ads-fiscal-file" type="text" class="form-control text-truncate" readonly
                                value="{{ ($delivered->File ? $delivered->File->file_name . '.' . strtolower($delivered->File->ext) : 'Entrega da ADS') . ' · v' . $delivered->version . ' · ' . $delivered->created_at->format('d/m/Y') }}">
                        @else
                            <label class="form-label" for="ads-fiscal-file">ADS do fiscal <span class="text-muted fw-normal">· planilhas da Fiscalização</span></label>
                            <select id="ads-fiscal-file" class="form-select" wire:model.live="fiscalFileId">
                                <option value="">{{ $fiscalFiles->isEmpty() ? 'Nenhuma planilha da Fiscalização nesta Nota' : 'Escolha a planilha' }}</option>
                                @foreach ($fiscalFiles as $f)
                                    <option value="{{ $f->id }}">{{ $f->file_name }}.{{ strtolower($f->ext) }} · {{ $f->created_at?->format('d/m/Y') }}</option>
                                @endforeach
                            </select>
                        @endif
                    </div>
                    <div class="col-md-2 d-grid">
                        <button type="button" class="btn btn-outline-primary" wire:click="process" wire:loading.attr="disabled" wire:target="process" @disabled(!$partnerFile && !$tacit)>
                            <span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true" wire:loading wire:target="process"></span>
                            <i class="ri-refresh-line me-1" wire:loading.remove wire:target="process"></i> Processar
                        </button>
                    </div>
                    @error('files')
                        <div class="col-12 ads-compare__help text-danger">{{ $message }}</div>
                    @enderror
                    <div class="col-12 ads-compare__help text-muted">
                        @if ($tacit)
                            Tácita: não há ADS da parceira, então não há comparação. Vale a ADS do fiscal{{ $delivered ? ', entregue na Fiscalização' : '; escolha a planilha da Fiscalização e processe' }}.
                        @elseif ($delivered)
                            A parceira é a ADS anexada ao informe e o fiscal é a ADS entregue na Fiscalização. Processar lê o que ainda não foi lido.
                        @else
                            Sem entrega da ADS na Fiscalização: escolha entre as planilhas que a Fiscalização enviou na Nota. Processar lê o que ainda não foi lido.
                        @endif
                    </div>
                </div>

                @if ($fiscalState === 'correction')
                    <div class="ads-compare__alert mt-3">
                        <i class="ri-time-line fs-5"></i>
                        <div>Correção pedida ao fiscal{{ $last?->User ? ' por ' . $last->User->name : '' }} em {{ $last?->created_at?->format('d/m/Y H:i') }}. A Medição volta quando o fiscal enviar a ADS corrigida ou marcar "Vale a mesma".</div>
                    </div>
                @elseif ($fiscalState === 'outdated')
                    <div class="ads-compare__alert mt-3">
                        <i class="ri-refresh-line fs-5"></i>
                        <div>A parceira reenviou a ADS depois da entrega do fiscal. Aguarde o fiscal enviar a dele de novo ou marcar "Vale a mesma".</div>
                    </div>
                @endif

                @if ($fiscalOnly)
                    <div class="row g-3 mt-1">
                        <div class="col-12 col-md-4">
                            <x-home.hero-card class="is-compact" tone="green" icon="ri-shield-check-line" :label="'Fiscal · v' . $fiscal->version" :value="'R$ ' . number_format((float) $fiscalOnly->sum('fiscal_total'), 2, ',', '.')"
                                :note="$fiscal->items_count . ' linhas · tácita, sem ADS da parceira'" />
                        </div>
                    </div>

                    <div class="mt-3 mb-2"><span class="fw-semibold">ADS do fiscal</span> <span class="ads-compare__help text-muted">· ordem da Ordem/Diagrama do Check-list</span></div>
                    <div class="ops-table-wrap ops-modal-scroll is-tall">
                        <table class="table ops-table">
                            <colgroup>
                                <col style="width: 126px">
                                <col style="width: 58px">
                                <col>
                                <col style="width: 60px">
                                <col style="width: 120px">
                                <col style="width: 130px">
                                <col style="width: 130px">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Ordem</th>
                                    <th>Oper.</th>
                                    <th class="is-left">Material</th>
                                    <th>Unid.</th>
                                    <th class="is-right">Aplicado</th>
                                    <th class="is-right">Custo unitário</th>
                                    <th class="is-right">Valor</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($fiscalOnly as $r)
                                    <tr wire:key="ads-fiscal-{{ md5($r['key']) }}">
                                        <td>{{ $r['order'] ?? '—' }}</td>
                                        <td title="{{ $r['operation_description'] }}">{{ $r['operation'] }}</td>
                                        <td class="is-left">
                                            <div class="fw-semibold">{{ $r['material'] }}</div>
                                            <div class="small text-muted text-truncate" title="{{ $r['material_description'] }}">{{ $r['material_description'] ?? '—' }}</div>
                                        </td>
                                        <td>{{ $r['unit'] ?? '—' }}</td>
                                        <td class="is-right">{{ rtrim(rtrim(number_format($r['fiscal_applied'], 3, ',', '.'), '0'), ',') }}</td>
                                        <td class="is-right"><x-ops.money :value="$r['fiscal_unit_cost']" /></td>
                                        <td class="is-right"><x-ops.money :value="$r['fiscal_total']" /></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($diff)
                    @unless ($isCurrent)
                        <div class="ads-compare__alert mt-3">
                            <i class="ri-history-line fs-5"></i>
                            <div>Comparação com versão antiga ({{ $partner->sourceLabel() }} v{{ $partner->version }}{{ $partner->is_current ? ' atual' : '' }} × {{ $fiscal->sourceLabel() }} v{{ $fiscal->version }}{{ $fiscal->is_current ? ' atual' : '' }}): é só consulta.</div>
                        </div>
                    @endunless

                    @php
                        $money = fn ($v) => 'R$ ' . number_format((float) $v, 2, ',', '.');
                    @endphp
                    <div class="row g-3 mt-1">
                        <div class="col-12 col-md-4">
                            <x-home.hero-card class="is-compact" tone="blue" icon="ri-building-line" :label="'Parceira · v' . $partner->version" :value="$money($diff['totals']['partner_total'])"
                                :note="$partner->items_count . ' linhas · ' . ($partner->is_current ? 'versão atual' : 'versão anterior')" />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-home.hero-card class="is-compact" tone="green" icon="ri-shield-check-line" :label="'Fiscal · v' . $fiscal->version" :value="$money($diff['totals']['fiscal_total'])"
                                :note="$fiscal->items_count . ' linhas · ' . ($fiscal->is_current ? 'versão atual' : 'versão anterior')" />
                        </div>
                        <div class="col-12 col-md-4">
                            <x-home.hero-card class="is-compact" :tone="$diff['totals']['divergent'] === 0 ? 'green' : 'amber'" :icon="$diff['totals']['divergent'] === 0 ? 'ri-checkbox-circle-line' : 'ri-scales-3-line'"
                                label="Diferença (fiscal − parceira)" :value="($diff['totals']['diff'] > 0 ? '+' : '') . $money($diff['totals']['diff'])"
                                :note="$diff['totals']['changed'] . ' alteradas · ' . $diff['totals']['only_partner'] . ' só na parceira · ' . $diff['totals']['only_fiscal'] . ' só no fiscal'" />
                        </div>
                    </div>

                    @if (($diff['totals']['missing_value'] ?? 0) > 0)
                        <div class="ads-compare__alert mt-3">
                            <i class="ri-error-warning-line fs-5"></i>
                            <div>{{ $diff['totals']['missing_value'] }} {{ $diff['totals']['missing_value'] === 1 ? 'linha está' : 'linhas estão' }} sem valor: a coluna "Valor" veio com erro na planilha e não há preço unitário para calcular. Ficam fora dos totais e comparam só a quantidade aplicada.</div>
                        </div>
                    @endif

                    <div class="d-flex justify-content-between align-items-center mt-3 mb-2">
                        <span><span class="fw-semibold">{{ $showEqual ? 'Todas as linhas' : 'Linhas com diferença' }}</span> <span class="ads-compare__help text-muted">· ordem da Ordem/Diagrama do Check-list</span></span>
                        <label class="form-check form-switch m-0">
                            <input class="form-check-input" type="checkbox" wire:model.live="showEqual">
                            <span class="form-check-label">Mostrar iguais</span>
                        </label>
                    </div>

                    <div class="ops-table-wrap ops-modal-scroll is-tall">
                        <table class="table ops-table">
                            <colgroup>
                                <col style="width: 126px">
                                <col style="width: 58px">
                                <col>
                                <col style="width: 54px">
                                <col style="width: 124px">
                                <col style="width: 112px">
                                <col style="width: 110px">
                                <col style="width: 110px">
                                <col style="width: 100px">
                                <col style="width: 104px">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th>Ordem</th>
                                    <th>Oper.</th>
                                    <th class="is-left">Material</th>
                                    <th>Unid.</th>
                                    <th class="is-right">Aplic. parceira</th>
                                    <th class="is-right">Aplic. fiscal</th>
                                    <th class="is-right">Valor parceira</th>
                                    <th class="is-right">Valor fiscal</th>
                                    <th class="is-right">Diferença</th>
                                    <th>Situação</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($rows as $r)
                                    <tr wire:key="ads-row-{{ md5($r['key']) }}">
                                        <td>{{ $r['order'] ?? '—' }}</td>
                                        <td title="{{ $r['operation_description'] }}">{{ $r['operation'] }}</td>
                                        <td class="is-left">
                                            <div class="fw-semibold">{{ $r['material'] }}</div>
                                            <div class="small text-muted text-truncate" title="{{ $r['material_description'] }}">{{ $r['material_description'] ?? '—' }}</div>
                                        </td>
                                        <td>{{ $r['unit'] ?? '—' }}</td>
                                        <td class="is-right">{{ $r['partner_applied'] === null ? '—' : rtrim(rtrim(number_format($r['partner_applied'], 3, ',', '.'), '0'), ',') }}</td>
                                        <td class="is-right">{{ $r['fiscal_applied'] === null ? '—' : rtrim(rtrim(number_format($r['fiscal_applied'], 3, ',', '.'), '0'), ',') }}</td>
                                        <td class="is-right"><x-ops.money :value="$r['partner_total']" /></td>
                                        <td class="is-right"><x-ops.money :value="$r['fiscal_total']" /></td>
                                        <td class="is-right"><x-ops.money :value="$r['total_diff']" signed /></td>
                                        <td>
                                            @switch($r['status'])
                                                @case('changed') <x-ops.badge tone="amber" label="Alterada" sm /> @break
                                                @case('only_partner') <x-ops.badge tone="red" label="Só na parceira" sm /> @break
                                                @case('only_fiscal') <x-ops.badge tone="blue" label="Só no fiscal" sm /> @break
                                                @default <x-ops.badge tone="green" label="Igual" sm />
                                            @endswitch
                                            @if ($r['missing_value'] ?? false)
                                                <x-ops.badge tone="muted" icon="ri-error-warning-line" label="Sem valor" sm class="mt-1" hint="A coluna Valor veio com erro na planilha e não há preço unitário para calcular." />
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="text-center text-muted">Nenhuma diferença entre as duas ADS.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if ($last)
                        <div class="ads-compare__help text-muted mt-2">
                            Última decisão: {{ $last->decision === 'checked' ? 'Conferido' : 'Correção pedida' }} por {{ $last->User?->name ?? '—' }} em {{ $last->created_at->format('d/m/Y H:i') }}.
                        </div>
                    @endif
                @elseif ($status === 'none' && !$fiscalOnly)
                    <div class="ads-compare__help text-muted mt-3">Este informe ainda não tem a comparação carregada. Confira as planilhas acima e clique em Processar.</div>
                @endif
            </div>

            <x-slot name="footer">
                @if ($diff && $isCurrent && in_array($status, ['pending', 'ok'], true))
                    <div class="d-flex flex-wrap gap-2" data-tour="adscomparar.decisao">
                        @if ($status === 'pending')
                            <button type="button" class="btn btn-success" wire:click="checked" wire:loading.attr="disabled" wire:target="checked"
                                data-confirm="Confirmar que a comparação foi conferida? A ADS do fiscal é a que vale para o pagamento.">
                                <i class="ri-check-double-line me-1"></i> Conferido
                            </button>
                        @endif
                        @if ($diff['totals']['divergent'] > 0)
                            <button type="button" class="btn btn-outline-warning" wire:click="requestCorrection" wire:loading.attr="disabled" wire:target="requestCorrection"
                                data-confirm="Pedir correção da ADS ao fiscal? Esta janela fecha e o pedido de RI abre já preenchido.">
                                <i class="ri-arrow-go-back-line me-1"></i> Pedir correção ao fiscal
                            </button>
                        @endif
                    </div>
                @endif
                @if ($diff || $fiscalOnly)
                    <button type="button" class="btn btn-outline-success" wire:click="export" wire:loading.attr="disabled" wire:target="export" data-tour="adscomparar.excel">
                        <i class="ri-file-excel-2-line me-1"></i> Exportar Excel
                    </button>
                @endif
                <button type="button" class="btn btn-outline-secondary ms-auto" wire:click="close">Fechar</button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
