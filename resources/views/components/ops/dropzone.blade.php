@props([
    'model',
    'files'    => null,
    'multiple' => false,
    'accept'   => null,
    'hint'     => null,
    'disabled' => false,
    'tour'     => null,
])

{{-- Envio de arquivo no padrão (docs/PADRAO_TELAS.md §9): arrastar e soltar ou clicar, barra de carregamento animada por arquivo e
     lista do que já subiu com "Remover" antes de salvar. O componente Livewire usa WithFileUploads; `model` é a propriedade
     (um arquivo, ou array iniciado com [] quando `multiple`); `files` é o valor dela, para listar. Cada arquivo sobe sozinho:
     em array, o Livewire acrescenta. Remover chama removeUpload() do próprio Livewire. Validação: updatedX() + @error(model). --}}

@php
    $current = $files instanceof \Illuminate\Support\Collection ? $files->all() : (is_array($files) ? $files : ($files ? [$files] : []));
    $current = array_values(array_filter($current, fn ($file) => $file instanceof \Livewire\TemporaryUploadedFile));
    $hasFiles = $current !== [];
@endphp

<div {{ $attributes->class(['ops-dropzone-wrap']) }}
    x-data="opsDropzone(@js(['model' => $model, 'multiple' => (bool) $multiple, 'accept' => $accept]))">
    {{-- Fora da área clicável: o clique programático no campo não volta para a área. --}}
    <input type="file" class="d-none" x-ref="input" x-on:change="choose($event)" @if ($accept) accept="{{ $accept }}" @endif @if ($multiple) multiple @endif tabindex="-1">
    <div @class(['ops-dropzone', 'is-compact' => $hasFiles, 'is-disabled' => $disabled])
        :class="{ 'is-over': over, 'is-busy': busy }"
        role="button" tabindex="{{ $disabled ? -1 : 0 }}" aria-disabled="{{ $disabled ? 'true' : 'false' }}"
        @if ($tour) data-tour="{{ $tour }}" @endif
        @unless ($disabled)
            x-on:click="pick()" x-on:keydown.enter.prevent="pick()" x-on:keydown.space.prevent="pick()"
            x-on:dragenter.prevent="over = true" x-on:dragover.prevent="over = true" x-on:dragleave.prevent="over = false" x-on:drop.prevent="drop($event)"
        @endunless>

        {{-- Texto do servidor (muda com o arquivo). Durante o envio o CSS esconde e mostra a barra: estado por classe (`is-active`)
             num bloco wire:ignore, para a resposta do Livewire no meio do envio não desfazer o que o navegador mostra. --}}
        <div class="ops-dropzone-idle">
            <i class="ri-upload-cloud-2-line ops-dropzone-icon" aria-hidden="true"></i>
            <span class="ops-dropzone-text">
                @if ($hasFiles)
                    <strong>{{ $multiple ? 'Adicionar mais arquivos' : 'Trocar o arquivo' }}</strong>: arraste ou <u>clique</u>
                @else
                    <strong>Arraste {{ $multiple ? 'os arquivos' : 'o arquivo' }} aqui</strong> ou <u>clique para escolher</u>
                @endif
            </span>
            @if ($hint)
                <small class="ops-dropzone-hint">{{ $hint }}</small>
            @endif
        </div>

        <div class="ops-dropzone-busy" :class="{ 'is-active': busy }" aria-live="polite" wire:ignore>
            <div class="ops-dropzone-bar"><span :style="`width: ${progress}%`"></span></div>
            <small><i class="ri-loader-4-line ops-dropzone-spin" aria-hidden="true"></i> Enviando <span x-text="current"></span>: <span x-text="progress"></span>%</small>
        </div>
    </div>

    <div class="ops-dropzone-error is-client" :class="{ 'is-active': error }" x-text="error" wire:ignore></div>
    @error($model)
        <div class="ops-dropzone-error">{{ $message }}</div>
    @enderror
    @error($model . '.*')
        <div class="ops-dropzone-error">{{ $message }}</div>
    @enderror

    @if ($hasFiles)
        <x-ops.files :files="$current" :remove="'removeUpload(\'' . $model . '\', \'{key}\')'" />
    @endif
</div>
