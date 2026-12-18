{{-- Cadastro em massa por planilha (empresas, centros, contratos e atividades): baixa, envia, confere e grava tudo ou nada. --}}
<div>
    @if ($open)
        @php
            $actions = ['create' => ['Criar', 'green'], 'update' => ['Atualizar', 'blue'], 'remove' => ['Remover', 'red'], 'noop' => ['Sem alteração', 'muted']];
        @endphp
        <x-ops.modal title="Planilha em massa" eyebrow="Empresas" close="cancel" size="modal-xl modal-dialog-scrollable">
            <div class="row g-3">
                <div class="col-md-6">
                    <div class="ops-modal-box h-100 mb-0">
                        <div class="ops-modal-section"><div><h6>1. Baixe a planilha</h6><p>Empresas, centros e depósitos, contratos e atividades, cada um em uma aba.</p></div></div>
                        <div class="d-flex flex-wrap gap-2">
                            <button type="button" class="btn btn-primary btn-sm btn-dash" wire:click="exportAll" wire:loading.attr="disabled" wire:target="exportAll"><i class="ri-download-2-line" aria-hidden="true"></i> Cadastro atual, para editar</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm btn-dash" wire:click="downloadTemplate" wire:loading.attr="disabled" wire:target="downloadTemplate"><i class="ri-file-line" aria-hidden="true"></i> Modelo em branco</button>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="ops-modal-box h-100 mb-0">
                        <div class="ops-modal-section"><div><h6>2. Envie para conferir</h6><p>Nada é gravado agora: você vê antes o que vai mudar.</p></div></div>
                        <label class="visually-hidden" for="companyBulkFile">Planilha preenchida</label>
                        <input type="file" id="companyBulkFile" @class(['form-control', 'is-invalid' => $errors->has('upload')]) wire:model.live="upload" accept=".xlsx" wire:loading.attr="disabled" wire:target="upload">
                        @error('upload')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="ops-person-sub mt-2" wire:loading wire:target="upload">Conferindo a planilha…</div>
                    </div>
                </div>
            </div>

            @if ($fatal)
                <p class="ops-warning mt-3 mb-0"><i class="ri-error-warning-line" aria-hidden="true"></i> {{ $fatal }}</p>
            @endif

            @if ($applied)
                <p class="ops-modal-note mt-3 mb-0"><i class="ri-checkbox-circle-line" aria-hidden="true"></i> Importação concluída: {{ $summary['changes'] ?? 0 }} {{ ($summary['changes'] ?? 0) === 1 ? 'alteração gravada' : 'alterações gravadas' }}. A lista já está atualizada.</p>
            @elseif ($summary)
                <div class="ops-company-grid mt-3">
                    @foreach ($summary['kinds'] as $kind)
                        <div class="ops-modal-box mb-0">
                            <div class="ops-person-name mb-1">{{ $kind['label'] }}</div>
                            <div class="d-flex flex-wrap gap-1">
                                <x-ops.badge sm tone="green" :label="'Criar ' . $kind['create']" />
                                <x-ops.badge sm tone="blue" :label="'Atualizar ' . $kind['update']" />
                                <x-ops.badge sm tone="red" :label="'Remover ' . $kind['remove']" />
                                <x-ops.badge sm tone="muted" :label="'Iguais ' . $kind['noop']" />
                                @if ($kind['error'])<x-ops.badge sm tone="amber" :label="'Com erro ' . $kind['error']" />@endif
                            </div>
                        </div>
                    @endforeach
                </div>

                <p class="{{ $summary['errors'] > 0 ? 'ops-warning' : 'ops-modal-note' }} mt-3">
                    @if ($summary['errors'] > 0)
                        <strong>{{ $summary['errors'] }} {{ $summary['errors'] === 1 ? 'erro' : 'erros' }}.</strong> Nada foi gravado. Corrija a planilha e envie de novo.
                    @elseif ($summary['changes'] === 0)
                        A planilha está igual ao cadastro: não há o que gravar.
                    @else
                        Planilha válida: <strong>{{ $summary['changes'] }} {{ $summary['changes'] === 1 ? 'alteração' : 'alterações' }}</strong> para gravar de uma vez{{ $summary['warnings'] ? ", com {$summary['warnings']} " . ($summary['warnings'] === 1 ? 'aviso' : 'avisos') : '' }}.
                    @endif
                </p>

                @if ($rows)
                    <div class="mb-2"><x-ops.segmented name="companyBulkFilter" label="O que mostrar" wire:model.live="filter" :options="['errors' => 'Erros', 'warn' => 'Avisos', 'changes' => 'Alterações', 'all' => 'Tudo']" /></div>
                    <div class="ops-modal-card ops-modal-scroll"><table class="ops-table">
                        <colgroup><col style="width: 200px"><col style="width: 30%"><col style="width: 130px"><col></colgroup>
                        <thead><tr><th class="is-left">Aba e linha</th><th class="is-left">Item</th><th>Resultado</th><th class="is-left">Detalhe</th></tr></thead>
                        <tbody>
                            @forelse ($this->visibleRows as $row)
                                @php [$label, $tone] = $actions[$row['action']] ?? ['—', 'muted']; @endphp
                                <tr>
                                    <td class="is-left">{{ $row['sheet'] }} · linha {{ $row['line'] }}</td>
                                    <td class="is-left fw-semibold">{{ $row['label'] }}</td>
                                    <td><x-ops.badge sm :tone="$row['errors'] ? 'red' : $tone" :label="$row['errors'] ? 'Erro' : $label" /></td>
                                    <td class="is-left small">
                                        @foreach ($row['errors'] as $message)<div class="text-danger">{{ $message }}</div>@endforeach
                                        @foreach ($row['warnings'] as $message)<div><i class="ri-error-warning-line" aria-hidden="true"></i> {{ $message }}</div>@endforeach
                                        @if (!$row['errors']){{ $row['detail'] }}@endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4">Nada nesta categoria.</td></tr>
                            @endforelse
                        </tbody>
                    </table></div>
                @endif
            @endif

            <x-slot name="footer">
                @if ($summary && !$applied && ($summary['errors'] > 0 || $summary['warnings'] > 0))
                    <button type="button" class="btn btn-outline-secondary btn-dash me-auto" wire:click="downloadIssues"><i class="ri-download-2-line" aria-hidden="true"></i> Baixar inconsistências</button>
                @endif
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="cancel">{{ $applied ? 'Fechar' : 'Cancelar' }}</button>
                @if ($summary && !$applied)
                    <button type="button" class="btn btn-primary btn-dash" wire:click="confirm" wire:loading.attr="disabled" wire:target="confirm" @disabled(($summary['errors'] ?? 1) > 0 || ($summary['changes'] ?? 0) === 0)><i class="ri-save-line" aria-hidden="true"></i> Gravar alterações</button>
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>
