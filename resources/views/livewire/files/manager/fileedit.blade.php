{{-- Editar arquivo (superadm): modal no padrão (docs/PADRAO_TELAS.md §8), aberto por estado (`$file`). O arquivo atual aparece no padrão de
     arquivos (<x-ops.files>, imagem no carrossel) e a troca é por <x-ops.dropzone> (arrastar, barra, remover antes de salvar). --}}
<div>
    @if ($file)
        @php $eyebrow = 'Arquivo · ' . ($noteNumber !== '' ? 'Nota ' . $noteNumber : 'sem nota'); @endphp
        <x-ops.modal title="Editar arquivo" :eyebrow="$eyebrow" close="closeAll" size="modal-lg" tour="arquivo-editar">
            <form wire:submit.prevent="updateFile" id="file-edit-form">
                <div class="ops-modal-box mb-3" data-tour="arquivoeditar.atual">
                    <x-ops.files :files="[$file]" />
                    <p class="ops-modal-note mb-0 mt-2">Nome original: {{ $file->original_name ?: '—' }} · Extensão: {{ $file->ext ?: '—' }}</p>
                </div>

                <div class="row g-3">
                    <div class="col-12 col-lg-6" data-tour="arquivoeditar.dados">
                        <label for="file_name" class="form-label">Nome do arquivo</label>
                        <input type="text" class="form-control @error('file.file_name') is-invalid @enderror" id="file_name" wire:model.defer="file.file_name">
                        @error('file.file_name')<div class="invalid-feedback">{{ $message }}</div>@enderror

                        <label for="noteNumber" class="form-label mt-3">Nota relacionada</label>
                        <input type="text" class="form-control @error('noteNumber') is-invalid @enderror" id="noteNumber" wire:model.defer="noteNumber" placeholder="Ex.: 4500123456">
                        @error('noteNumber')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <small class="text-muted d-block">Troque o número para mudar a nota do arquivo.</small>

                        <label for="service_id" class="form-label mt-3">Serviço</label>
                        <select id="service_id" class="form-select @error('file.service_id') is-invalid @enderror" wire:model.defer="file.service_id">
                            <option value="">Sem serviço / Outros</option>
                            @foreach ($services as $service)
                                <option value="{{ $service->uuid }}">{{ $service->service }}</option>
                            @endforeach
                        </select>
                        @error('file.service_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>

                    <div class="col-12 col-lg-6" data-tour="arquivoeditar.trocar">
                        <span class="form-label d-block">Substituir o arquivo</span>
                        <x-ops.dropzone model="newFile" :files="$newFile" accept=".jpg,.jpeg,.png,.webp,.gif,.bmp,.pdf,.doc,.docx,.odt,.xls,.xlsx,.xlsm,.ods,.txt,.rtf,.ppt,.pptx,.dwg,.dxf,.dwf,.rvt,.rfa,.skp"
                            hint="Fica no mesmo lugar e com o mesmo nome. Até 20 MB." />
                    </div>
                </div>
            </form>

            <x-slot name="footer">
                <button type="button" class="btn btn-outline-secondary btn-dash" wire:click="closeAll">Cancelar</button>
                <button type="submit" form="file-edit-form" class="btn btn-primary btn-dash" wire:loading.attr="disabled" wire:target="updateFile,newFile" data-tour="arquivoeditar.salvar">
                    <i class="ri-save-line" aria-hidden="true"></i> Salvar alterações
                </button>
            </x-slot>
        </x-ops.modal>
    @endif
</div>
