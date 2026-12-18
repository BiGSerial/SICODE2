<div>
    @php
        use App\Services\Files\AttachmentPolicy;
        use App\Support\Files\FileItem;
    @endphp
    <div>
        <x-show-loading />
        @if ($production)
            <div class="prod-files-wrap ops-files-panel">
                <div class="card border-0 shadow-sm">
                    <div class="card-header bg-white border-0 py-3 d-flex align-items-center justify-content-between gap-2">
                        <div>
                            <h4 class="fs-6 fw-bold mb-1 d-flex align-items-center gap-2">
                                <i class="ri-upload-cloud-2-line ops-drop-head-icon" aria-hidden="true"></i>
                                Enviar arquivos do encerramento
                            </h4>
                            <div class="small text-muted">
                                {{ $production->Note->note }} · {{ $production->Service->service }}
                            </div>
                        </div>
                        <x-ops.badge tone="teal" sm>{{ count($tempFiles) }} na fila</x-ops.badge>
                    </div>
                    <div class="card-body">
                        <div class="row g-3 align-items-start">
                            <div class="col-12 col-lg-5">
                                <label for="upload_type_{{ $this->getId() }}" class="form-label fw-semibold mb-1">
                                    Tipo de Envio <span class="text-danger">*</span>
                                </label>
                                <div class="d-flex align-items-center gap-2">
                                    <select class="form-select border-secondary @error('uploadType') is-invalid @enderror"
                                        id="upload_type_{{ $this->getId() }}" wire:model.live="uploadType" required>
                                        <option value="" selected>Selecione o tipo de envio</option>
                                        @foreach ($this->getFilesTypeOptions() as $fileType)
                                            <option value="{{ $fileType->value }}">{{ $fileType->reason }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="collapse"
                                        data-bs-target="#showUseType" aria-expanded="false" aria-controls="showUseType"
                                        title="Ver instruções">
                                        <i class="ri-question-line"></i>
                                    </button>
                                </div>
                                @error('uploadType')
                                    <div class="invalid-feedback d-block">{{ $message }}</div>
                                @enderror
                            </div>

                            <div class="col-12 col-lg-7">
                                <div class="collapse" id="showUseType">
                                    <div class="alert alert-light border mb-0">
                                        Selecione o tipo antes de cada upload. Você pode enviar múltiplos arquivos em
                                        sequência para o mesmo tipo.
                                    </div>
                                </div>
                            </div>
                        </div>

                        {{-- Envio no padrão (docs/PADRAO_TELAS.md §9): arrastar e soltar, barra de carregamento e Remover. --}}
                        <div class="mt-3">
                            <span class="form-label fw-semibold mb-1 d-flex align-items-center gap-2">
                                <i class="ri-add-circle-line ops-drop-head-icon" aria-hidden="true"></i>
                                Selecionar arquivos
                            </span>
                            <x-ops.dropzone model="files" multiple :disabled="!$uploadType" disabled-text="Escolha o tipo de envio para liberar."
                                :accept="AttachmentPolicy::accept($this->attachmentAllowsZip())"
                                :hint="'Formatos aceitos: ' . AttachmentPolicy::describe($this->attachmentAllowsZip()) . '. Até ' . AttachmentPolicy::MAX_FILE_MB . ' MB por arquivo e ' . AttachmentPolicy::MAX_BATCH_MB . ' MB por envio.'" />
                        </div>

                        @if (count($tempFiles))
                            {{-- Fila do envio: o tipo escolhido vira selo; Remover tira da fila antes de salvar. --}}
                            @php
                                $queue = collect($tempFiles)->map(fn ($tempFile, $index) => FileItem::fromUpload($tempFile['file'])
                                    ->with(key: (string) $index, tag: $tempFile['uploadType'] ?: null));
                            @endphp
                            <x-ops.files class="mt-3" :files="$queue" remove="removeFile({key})" />

                            @if ($alertFile)
                                <div class="alert alert-danger mt-3 mb-0 text-center">
                                    Existem arquivos que parecem não pertencer à obra
                                    <strong>{{ $production->Note->note }}</strong>.
                                </div>
                            @endif
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>

</div>
