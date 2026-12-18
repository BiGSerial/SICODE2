{{-- Enviar arquivos para a nota (Consulta de nota → Arquivos → "+ Novo", admin). Modal no padrão (docs/PADRAO_TELAS.md §8), aberto por estado
     (`$note`); envio por <x-ops.dropzone> (arrastar, barra, um por vez) e a fila do que vai ser gravado em <x-ops.files>, com Remover. --}}
<div>
    @if ($note)
        @php
            $eyebrow = 'Nota ' . $note->note;
            $queue   = collect($tempFiles)->map(fn ($temp, $index) => \App\Support\Files\FileItem::fromUpload($temp['file'])->with(
                key: (string) $index,
                meta: collect([$temp['uploadType'] ?: 'Sem tipo', $services->firstWhere('uuid', $temp['service_id'])->service ?? null])->filter()->implode(' · '),
                tag: ($temp['suspicious'] ?? false) ? 'CONFERIR' : null,
            ));
        @endphp
        <x-ops.modal title="Enviar arquivos" :eyebrow="$eyebrow" close="closeAll" size="modal-lg" tour="arquivo-enviar">
            <form wire:submit="saveFiles" id="files-create-form">
                <div class="row g-3" data-tour="arquivoenviar.tipo">
                    <div class="col-12 col-md-6">
                        <label for="upload_type" class="form-label">Tipo de envio</label>
                        <select class="form-select @error('uploadType') is-invalid @enderror" id="upload_type" wire:model.live="uploadType" required>
                            <option value="">Selecione o tipo</option>
                            <option value="CROQUI">Croqui</option>
                            <option value="PROJETO">Projeto</option>
                            <option value="ASBUILT">Asbuilt</option>
                            <option value="ADS">ADS</option>
                            <option value="IMAGEM">Imagens</option>
                        </select>
                        @error('uploadType')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-12 col-md-6">
                        <label for="service_id" class="form-label">Serviço</label>
                        <select class="form-select @error('service_id') is-invalid @enderror" id="service_id" wire:model.live="service_id">
                            <option value="">Selecione um serviço</option>
                            @foreach ($services ?? [] as $service)
                                <option value="{{ $service->uuid }}">{{ $service->service }}</option>
                            @endforeach
                        </select>
                        @error('service_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>

                <div class="mt-3" data-tour="arquivoenviar.arquivos">
                    <span class="form-label d-block">Arquivos</span>
                    <x-files.upload-rules :zip="$this->attachmentAllowsZip()" class="mb-2" />
                    <x-ops.dropzone model="files" :files="[]" multiple :disabled="!$uploadType" disabled-text="Escolha o tipo de envio para liberar."
                        :accept="\App\Services\Files\AttachmentPolicy::accept($this->attachmentAllowsZip())"
                        :hint="$uploadType ? 'Cada arquivo entra com o tipo e o serviço escolhidos acima.' : 'Escolha o tipo de envio primeiro.'" />
                </div>

                @if ($queue->isNotEmpty())
                    <div class="mt-3" data-tour="arquivoenviar.fila">
                        <span class="form-label d-block">Vão ser gravados ({{ $queue->count() }})</span>
                        <x-ops.files :files="$queue" remove="removeFile({key})" />
                    </div>
                @endif
            </form>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAll">Cancelar</button>
                <button type="submit" form="files-create-form" class="btn btn-primary btn-dash" @disabled($queue->isEmpty()) wire:loading.attr="disabled" wire:target="saveFiles,files" data-tour="arquivoenviar.salvar">
                    <i class="ri-upload-cloud-2-line" aria-hidden="true"></i> Gravar arquivos
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
