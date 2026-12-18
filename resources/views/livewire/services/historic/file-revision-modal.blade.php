@php
    use App\Support\Files\FileItem;

    $modalId = $isSingleton ? 'fileRevisionModalSingleton' : 'fileRevisionModal-' . ($production->id ?? 0);
    $files = $files ?? collect();
    $nextName = $nextName ?? null;
    $selectedMeta = $selectedMeta ?? null;
    $uploadTypeOptions = $uploadTypeOptions ?? [];
@endphp

<div>
    <style>
        .revision-title-sm {
            color: #334155;
            font-size: .76rem;
            letter-spacing: .04em;
            font-weight: 700;
        }

        .revision-guide {
            border: 1px solid #9fc3c8;
            background: #eef6f7;
            color: #225E66;
            border-radius: .5rem;
            padding: .6rem .75rem;
            font-size: .9rem;
        }

        .revision-guide-steps {
            margin: 0;
            padding-left: 1.1rem;
        }

        .revision-guide-steps li {
            margin-bottom: .25rem;
        }

        .revision-flow-chip {
            display: inline-block;
            font-size: .75rem;
            font-weight: 700;
            border-radius: 999px;
            padding: .15rem .55rem;
            margin-right: .35rem;
            border: 1px solid #cbd5e1;
            background: #f8fafc;
            color: #334155;
        }

        .revision-flow-chip.active {
            border-color: #225E66;
            background: #eaf4f5;
            color: #143F47;
        }
    </style>

    @if (!$isSingleton)
        <button type="button" class="btn btn-sm btn-outline-success" wire:click="openModal">
            <i class="ri-upload-cloud-2-line"></i> Revisar
        </button>
    @endif

    {{-- Modal no padrão (<x-ops.modal>, aberto por $open; docs/PADRAO_TELAS.md §8). Arquivos em <x-ops.files>; envio em <x-ops.dropzone>. --}}
    @if ($open)
        @php
            $revisionEyebrow = $production ? $production->Note?->note . ' · Produção #' . $production->id : 'Revisão de arquivos';
            $revisionItems = $files
                ->filter(fn ($row) => data_get($row, 'id') && data_get($row, 'file'))
                ->map(fn ($row) => FileItem::fromFile(data_get($row, 'file'))->with(
                    name: (string) data_get($row, 'base_name'),
                    meta: 'Revisão atual ' . data_get($row, 'current_label') . ' → nova ' . data_get($row, 'next_label'),
                    tag: (int) $selectedFileId === (int) data_get($row, 'id') ? 'SELECIONADO' : null,
                ))
                ->values();
            $revisionActions = [['icon' => 'ri-checkbox-circle-line', 'label' => 'Selecionar / desmarcar para revisar', 'call' => 'toggleSelectedFile({id})']];
        @endphp
        <x-ops.modal title="Revisão de arquivos" :eyebrow="$revisionEyebrow" close="closeModal" size="modal-lg" tour="arquivo-revisar">
            @if (!$production)
                <div class="text-center py-5">
                    <span class="spinner-border text-secondary" role="status"></span>
                </div>
            @else
            <div class="row g-3">
                <div class="col-12">
                    <div class="revision-title-sm mb-2">SELECIONE O ARQUIVO</div>
                    <div class="small text-muted">
                        Sem seleção: envia novo arquivo por tipo. Com seleção (<i class="ri-checkbox-circle-line" aria-hidden="true"></i> no arquivo): revisão ou adicionar folhas.
                    </div>
                </div>

                <div class="col-12">
                    <div class="revision-guide">
                        <div class="fw-semibold mb-1">Guia de uso</div>
                        <ol class="revision-guide-steps">
                            <li>Selecione o arquivo para atualizar <strong>ou</strong> envie novos arquivos para o projeto.</li>
                            <li>Se selecionar um arquivo, decida: adicionar novas folhas ou atualizar somente a revisão.</li>
                            <li>Revise a lista de arquivos enviados e remova os incorretos antes de confirmar.</li>
                        </ol>
                    </div>
                </div>

                <div class="col-12" data-tour="arquivorevisar.modo">
                    <span class="revision-flow-chip {{ !$selectedFileId ? 'active' : '' }}">Enviar novo por tipo</span>
                    <span class="revision-flow-chip {{ $selectedFileId && !$appendSheets ? 'active' : '' }}">Atualizar revisão</span>
                    <span class="revision-flow-chip {{ $selectedFileId && $appendSheets ? 'active' : '' }}">Adicionar folhas</span>
                </div>

                <div class="col-12" data-tour="arquivorevisar.arquivos">
                    <x-ops.files :files="$revisionItems" :gallery="$modalId . '-files'" :actions="$revisionActions" empty="Nenhum arquivo deste serviço na nota." />
                    @error('selectedFileId')
                        <span class="text-danger small">{{ $message }}</span>
                    @enderror
                </div>

                @if ($nextName && $selectedMeta)
                    <div class="col-12">
                        <div class="ops-modal-note">
                            <i class="ri-information-line me-1"></i>
                            O arquivo <strong>{{ $selectedMeta['base_name'] }}</strong> receberá a revisão
                            <strong>{{ $selectedMeta['next_label'] }}</strong>.
                        </div>
                    </div>
                @endif

                @if (!$selectedFileId)
                    {{-- 1. Tipo primeiro — habilita o envio de arquivo --}}
                    <div class="col-12">
                        <label class="form-label fw-semibold text-uppercase text-muted">Tipo do novo arquivo</label>
                        <select class="form-select" wire:model.live="uploadType">
                            <option value="">Selecione o tipo</option>
                            @foreach ($uploadTypeOptions as $option)
                                <option value="{{ $option->value }}">{{ $option->reason }}</option>
                            @endforeach
                        </select>
                        @error('uploadType')
                            <span class="text-danger small">{{ $message }}</span>
                        @enderror
                        @if (!$uploadType)
                            <div class="small text-muted mt-1">
                                <i class="ri-information-line"></i> Selecione o tipo para liberar o envio de arquivos.
                            </div>
                        @endif
                    </div>

                    {{-- 2. Arquivos — liberado após escolher o tipo --}}
                    <div class="col-12">
                        <label class="form-label fw-semibold text-uppercase text-muted">Arquivos</label>
                        <x-ops.dropzone model="newUploads" :files="$newUploads" multiple :disabled="!$uploadType" disabled-text="Escolha o tipo de envio para liberar." accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.odt,.xls,.xlsx,.xlsm,.ods,.dwg,.dxf,.dws,.dwt,.dgn,.rvt,.rfa,.skp"
                            hint="Vários arquivos · máx. 40 MB por arquivo" />
                        @error('newUploads')
                            <span class="text-danger small">{{ $message }}</span>
                        @enderror
                        @if ($uploadType && count($this->pendingUploads) === 0)
                            <div class="small text-warning mt-1">Selecione um ou mais arquivos para continuar.</div>
                        @endif
                    </div>
                @else
                    <div class="col-12">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="appendSheets-{{ $modalId }}"
                                wire:model.live="appendSheets">
                            <label class="form-check-label" for="appendSheets-{{ $modalId }}">
                                Adicionar folha(s) ao arquivo selecionado
                            </label>
                        </div>
                        @if (!$appendSheets && !$upload)
                            <div class="small text-warning mt-1">Anexe um arquivo de revisão ou marque "Adicionar folha(s)".</div>
                        @endif
                    </div>

                    @if ($appendSheets)
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="prependSheets-{{ $modalId }}"
                                    wire:model.live="prependSheets">
                                <label class="form-check-label" for="prependSheets-{{ $modalId }}">
                                    Estou enviando a primeira folha (renumerar grupo desde F01)
                                </label>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold text-uppercase text-muted">Novas folhas</label>
                            <x-ops.dropzone model="newUploads" :files="$newUploads" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.odt,.xls,.xlsx,.xlsm,.ods,.dwg,.dxf,.dws,.dwt,.dgn,.rvt,.rfa,.skp"
                                hint="Várias folhas · máx. 40 MB por arquivo" />
                            @error('newUploads')
                                <span class="text-danger small">{{ $message }}</span>
                            @enderror
                            @if (count($this->pendingUploads) === 0)
                                <div class="small text-warning mt-1">Selecione uma ou mais folhas para adicionar.</div>
                            @endif
                        </div>
                    @else
                        <div class="col-12">
                            <label class="form-label fw-semibold text-uppercase text-muted">Novo arquivo de revisão</label>
                            <x-ops.dropzone model="upload" :files="$upload" accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.odt,.xls,.xlsx,.xlsm,.ods,.dwg,.dxf,.dws,.dwt,.dgn,.rvt,.rfa,.skp" hint="Máx. 40 MB" />
                        </div>
                    @endif
                @endif
            </div>
            @endif

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary" wire:click="closeModal">Fechar</button>
                @if ($production)
                    <button type="button" class="btn btn-primary" wire:click="confirmSaveRevision" wire:loading.attr="disabled" data-tour="arquivorevisar.enviar"
                        @disabled((!$selectedFileId && !$uploadType) || (!$selectedFileId && count($this->pendingUploads) === 0) || ($selectedFileId && !$appendSheets && !$upload) || ($selectedFileId && $appendSheets && count($this->pendingUploads) === 0))>
                        <span wire:loading.remove wire:target="confirmSaveRevision,saveRevision"><i class="ri-upload-cloud-2-line" aria-hidden="true"></i> Enviar revisão</span>
                        <span wire:loading wire:target="confirmSaveRevision,saveRevision">Enviando...</span>
                    </button>
                @endif
            </x-slot>
        </x-ops.modal>
    @endif
</div>

@push('script')
    <script>
        if (!window.__fileRevisionModalListeners) {
            window.__fileRevisionModalListeners = true;

            window.addEventListener('confirm-file-revision-upload', function(event) {
                const payload = event.detail || {};
                Swal.fire({
                    title: 'Confirmar nova revisão?',
                    html: `
                        <div class="text-start">
                            <div><strong>Arquivo base:<\/strong> ${payload.currentName ?? '-'}<\/div>
                            <div><strong>Nova versão:<\/strong> ${payload.nextName ?? '-'}<\/div>
                        <\/div>
                    `,
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Sim, enviar',
                    cancelButtonText: 'Cancelar',
                    confirmButtonColor: '#0f766e',
                }).then((result) => {
                    if (!result.isConfirmed || !payload.componentId) {
                        return;
                    }

                    const component = Livewire.find(payload.componentId);
                    if (component) {
                        component.call('saveRevision');
                    }
                });
            });
        }
    </script>
@endpush
