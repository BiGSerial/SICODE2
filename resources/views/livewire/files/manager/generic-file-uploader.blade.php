@php
    use App\Helpers\SelectOptions;
    use App\Services\Files\AttachmentPolicy;
    use App\Support\Files\FileItem;
@endphp
<div>

    <div class="mb-3">
        <div class="form-floating">
            <select wire:model.live="selectedType" class="form-select @error('selectedType') is-invalid @enderror">
                <option value="">— selecione —</option>
                @foreach (SelectOptions::getProtocolReasons() as $type)
                    <option value="{{ $type->{$uploadColValue} }}">
                        {{ $type->{$uploadColValue} }} – {{ $type->reason }}
                    </option>
                @endforeach
            </select>
            <label class="form-label">Tipo de Envio</label>
            @error('selectedType')
                <div class="invalid-feedback">
                    {{ $message }}
                </div>
            @enderror
        </div>
    </div>

    {{-- Envio no padrão (docs/PADRAO_TELAS.md §9): arrastar e soltar, barra de carregamento e Remover antes de salvar. --}}
    <div class="mb-3">
        <x-ops.dropzone model="files" multiple :disabled="!$selectedType" disabled-text="Escolha o tipo de envio para liberar."
            :accept="AttachmentPolicy::accept($this->attachmentAllowsZip())"
            :hint="'Formatos aceitos: ' . AttachmentPolicy::describe($this->attachmentAllowsZip()) . '. Até ' . AttachmentPolicy::MAX_FILE_MB . ' MB por arquivo e ' . AttachmentPolicy::MAX_BATCH_MB . ' MB por envio.'" />
    </div>

    @if (count($tempFiles))
        @php
            $queue = collect($tempFiles)->map(fn ($tempFile, $index) => FileItem::fromUpload($tempFile['file'])
                ->with(key: (string) $index, tag: $tempFile['uploadType'] ?: null));
        @endphp
        <x-ops.files class="mb-3" :files="$queue" remove="removeFile({key})" />
    @endif

</div>
