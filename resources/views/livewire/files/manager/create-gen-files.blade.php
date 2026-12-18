@php
    use App\Helpers\SelectOptions;
    use App\Services\Files\AttachmentPolicy;
    use App\Support\Files\FileItem;
@endphp
<div>
    <x-show-loading />
    @if ($note)
        <div class="card">
            <div class="card-header edp-bg-sprucegreen-70 text-edp-verde">
                <h4 class="card-title fs-5 my-0 py-0">Upload de Arquivos em Lote para {{ $note->note }} em
                    {{ $service }}</h4>
            </div>
            <div class="card-body">

                <!-- Tipo de Envio -->
                <div class="row">
                    <div class="mb-3 col-md-6 col-xl-4">
                        <label for="upload_type" class="form-label">Tipo de Envio <span
                                class="text-danger fw-bold">*</span>
                            <button type="button" class="btn btn-link p-0 align-middle" title="Ver instruções"
                                data-bs-toggle="collapse" data-bs-target="#showUseType" aria-expanded="false"
                                aria-controls="showUseType"><i class="ri-question-fill fs-4"></i></button></label>
                        <select class="form-select border-secondary @error('uploadType') is-invalid @enderror"
                            id="upload_type" wire:model.live="uploadType" style="max-width: 350px;">
                            <option value="" selected>Selecione o tipo de envio</option>
                            @foreach (SelectOptions::getFilesType() as $fileType)
                                <option value="{{ $fileType->value }}">{{ $fileType->reason }}</option>
                            @endforeach
                        </select>
                        @error('uploadType')
                            <div class="invalid-feedback">
                                {{ $message }}
                            </div>
                        @enderror
                    </div>
                    <div class="mb-3 col-md-6 col-xl-8">
                        <div class="collapse collapse-horizontal" id="showUseType">
                            <div class="card card-body">
                                <h5 class="fw-bold mb-3">Instruções para Upload de Arquivos</h5>
                                <p>
                                    Para cada tipo de arquivo que você deseja enviar, é necessário selecionar o
                                    <strong>Tipo de
                                        Envio</strong> correspondente.
                                </p>
                                <p><strong>Exemplo:</strong><br>
                                    Suponha que você tenha 4 arquivos para enviar: 2 de projeto, 1 de ADS e 1 de Ficha
                                    Técnica de Viabilidade.
                                </p>
                                <ol>
                                    <li>Selecione o tipo <strong>‘Projeto’</strong> no campo de Tipo de Envio.</li>
                                    <li>Arraste os arquivos para a área de envio (ou clique nela) e envie os 2 arquivos de projeto
                                        (você pode enviar um de cada vez).</li>
                                    <li>Depois, selecione o tipo <strong>‘ADS’</strong> e envie o arquivo ADS.</li>
                                    <li>Por fim, selecione o tipo <strong>‘Ficha Técnica Viab’</strong> e envie o
                                        arquivo correspondente.</li>
                                </ol>
                                <p>
                                    <strong>Importante:</strong> A ordem dos arquivos não é relevante, mas é fundamental
                                    que você selecione o tipo correto para cada arquivo antes de fazer o upload.
                                </p>
                                <p class="text-danger fw-bold">
                                    Lembre-se: os arquivos enviados serão auditados.
                                </p>
                            </div>

                        </div>
                    </div>
                </div>



                <!-- Upload de Arquivos Múltiplos (docs/PADRAO_TELAS.md §9) -->
                <div class="mb-3">
                    <span class="form-label d-block">Selecionar Arquivos @if (!$uploadType)
                            <i class="text-danger"> ( Selecione primeiro o Tipo de Envio )</i>
                        @endif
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
                    <x-ops.files class="mb-3" :files="$queue" remove="removeFile({key})" />

                    @if ($alertFile)
                        <div class="alert alert-danger text-center mb-0">
                            <p class="my-1 py-1 fs-5 text-uppercase">Existem Arquivos que parecem não
                                pertencer a Obra:
                                <strong>{{ $note->note }}</strong>
                            </p>
                        </div>
                    @endif
                @endif

                @if ($manageExisting)
                    @php
                        $existingFiles = $this->existingFiles()->with(['Service', 'User'])->get();
                    @endphp

                    <div class="mt-4">
                        <h5 class="fw-bold">Arquivos já vinculados</h5>

                        @php
                            $removeExisting = [['icon' => 'ri-delete-bin-2-line', 'label' => 'Remover', 'call' => 'removeExistingFile({id})', 'danger' => true, 'confirm' => 'Remover o arquivo {name}? Ele sai da nota e não pode ser recuperado.']];
                        @endphp
                        <x-ops.files :files="$existingFiles" :actions="$removeExisting" empty="Nenhum arquivo de informe vinculado." />
                    </div>
                @endif

            </div>
        </div>
    @endif


</div>
