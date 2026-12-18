<div>
    @php
        use App\Services\Files\AttachmentPolicy;
        use App\Support\Files\FileItem;
    @endphp

    <div>
        <x-show-loading />
        @if ($production)
            <div class="card mb-0 mt-0 ">
                <div class="card-body">
                    <div class="px-3">
                        {{-- Envio no padrão (docs/PADRAO_TELAS.md §9): arrastar e soltar, barra de carregamento e Remover. --}}
                        <div class="mb-3">
                            <span class="form-label d-block text-primary fw-semibold">
                                <i class="ri-attachment-line me-1"></i>
                                Anexar Arquivos
                            </span>
                            <x-ops.dropzone model="files" multiple
                                :accept="AttachmentPolicy::accept($this->attachmentAllowsZip())"
                                :hint="'Formatos aceitos: ' . AttachmentPolicy::describe($this->attachmentAllowsZip()) . '. Até ' . AttachmentPolicy::MAX_FILE_MB . ' MB por arquivo e ' . AttachmentPolicy::MAX_BATCH_MB . ' MB por envio.'" />
                        </div>

                        <!-- Lista de arquivos selecionados -->
                        @if ($tempFiles && count($tempFiles) > 0)
                            @php
                                $queue = collect($tempFiles)->map(fn ($tempFile, $index) => FileItem::fromUpload($tempFile['file'])
                                    ->with(key: (string) $index, meta: 'Pronto para upload'));
                            @endphp
                            <div class="mb-4">
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <span class="text-primary fw-semibold">
                                        <i class="ri-file-list-3-line me-1"></i>
                                        Arquivos Selecionados
                                    </span>
                                    <x-ops.badge tone="blue">
                                        {{ count($tempFiles) }} {{ count($tempFiles) == 1 ? 'arquivo' : 'arquivos' }}
                                    </x-ops.badge>
                                </div>

                                <x-ops.files :files="$queue" remove="removeFile({key})" />

                                <!-- Botões de ação -->
                                <div class="d-flex justify-content-end gap-3 mt-3">
                                    <button type="button" class="btn btn-outline-secondary" wire:click="clearAllFiles">
                                        <i class="ri-delete-bin-line me-2"></i>
                                        Limpar Tudo
                                    </button>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>
