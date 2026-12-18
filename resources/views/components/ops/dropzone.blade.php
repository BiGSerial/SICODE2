@props([
    'model',
    'files'        => null,
    'multiple'     => false,
    'accept'       => null,
    'hint'         => null,
    'disabled'     => false,
    'disabledText' => 'Envio indisponível no momento.',
    'tour'         => null,
])

{{-- Envio de arquivo no padrão (docs/PADRAO_TELAS.md §9): arrastar e soltar ou clicar, barra de carregamento animada por arquivo e
     lista do que já subiu com "Remover" antes de salvar. O componente Livewire usa WithFileUploads; `model` é a propriedade
     (um arquivo, ou array iniciado com [] quando `multiple`); `files` é o valor dela, para listar. Cada arquivo sobe sozinho:
     em array, o Livewire acrescenta. Remover chama removeUpload() do próprio Livewire. Validação: updatedX() + @error(model). --}}

@php
    $current = $files instanceof \Illuminate\Support\Collection ? $files->all() : (is_array($files) ? $files : ($files ? [$files] : []));
    $current = array_values(array_filter($current, fn ($file) => $file instanceof \Livewire\Features\SupportFileUploads\TemporaryUploadedFile));
    $hasFiles = $current !== [];
@endphp

<div {{ $attributes->class(['ops-dropzone-wrap']) }}
    x-data="opsDropzone(@js(['model' => $model, 'multiple' => (bool) $multiple, 'accept' => $accept]))"
    x-on:mouseenter="hover = true" x-on:mouseleave="hover = false"
    @unless ($disabled) x-on:paste.window="hover && paste($event)" @endunless>
    {{-- Fora da área clicável: o clique programático no campo não volta para a área. --}}
    <input type="file" class="d-none" x-ref="input" x-on:change="choose($event)" @if ($accept) accept="{{ $accept }}" @endif @if ($multiple) multiple @endif tabindex="-1">
    <div @class(['ops-dropzone', 'is-compact' => $hasFiles, 'is-disabled' => $disabled])
        :class="{ 'is-over': over, 'is-busy': busy, 'is-done': done > 0 }"
        role="button" tabindex="{{ $disabled ? -1 : 0 }}" aria-disabled="{{ $disabled ? 'true' : 'false' }}"
        @if ($tour) data-tour="{{ $tour }}" @endif
        @unless ($disabled)
            x-on:click="pick()" x-on:keydown.enter.prevent="pick()" x-on:keydown.space.prevent="pick()"
            x-on:dragenter.prevent="enter()" x-on:dragover.prevent x-on:dragleave.prevent="leave()" x-on:drop.prevent="drop($event)"
        @endunless>

        {{-- Selo à esquerda: ícone do estado (enviar, enviando com anel de progresso, enviado, bloqueado). --}}
        <span class="ops-dropzone-badge" :style="`--ops-drop-progress: ${progress}`" aria-hidden="true">
            @if ($disabled)
                <i class="ri-lock-2-line"></i>
            @else
                <i class="ri-upload-cloud-2-line ops-dropzone-icon is-idle"></i>
                <i class="ri-loader-4-line ops-dropzone-icon is-busy"></i>
                <i class="ri-check-line ops-dropzone-icon is-done"></i>
            @endif
        </span>

        {{-- Texto do servidor (muda com o arquivo). Envio e "enviado" são estado do navegador: blocos wire:ignore com classe
             `is-active`, para a resposta do Livewire no meio do envio não desfazer o que a tela mostra. --}}
        <div class="ops-dropzone-body">
            <div class="ops-dropzone-idle">
                @if ($disabled)
                    <span class="ops-dropzone-text"><strong>{{ $disabledText }}</strong></span>
                @elseif ($hasFiles)
                    <span class="ops-dropzone-text"><strong>{{ $multiple ? 'Adicionar mais arquivos' : 'Trocar o arquivo' }}</strong>: arraste, cole ou clique</span>
                @else
                    <span class="ops-dropzone-text"><strong>Arraste {{ $multiple ? 'os arquivos' : 'o arquivo' }} aqui</strong>, cole (Ctrl+V) ou clique para escolher</span>
                @endif
                <span class="ops-dropzone-drop-label">Solte para enviar</span>
                @if ($hint)
                    <small class="ops-dropzone-hint">{{ $hint }}</small>
                @endif
            </div>

            <div class="ops-dropzone-busy" :class="{ 'is-active': busy }" aria-live="polite" wire:ignore>
                <small class="ops-dropzone-status"><span class="ops-dropzone-name" x-text="current"></span> <strong x-text="`${progress}%`"></strong></small>
                <div class="ops-dropzone-bar"><span :style="`width: ${progress}%`"></span></div>
            </div>

            <div class="ops-dropzone-done" :class="{ 'is-active': done > 0 && !busy }" aria-live="polite" wire:ignore>
                <strong x-text="done > 1 ? `${done} arquivos enviados` : 'Arquivo enviado'"></strong>
                <small>Confira abaixo; dá para remover antes de salvar.</small>
            </div>
        </div>

        @unless ($disabled)
            <span class="ops-dropzone-cta" aria-hidden="true"><i class="ri-folder-open-line"></i> Escolher</span>
        @endunless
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
