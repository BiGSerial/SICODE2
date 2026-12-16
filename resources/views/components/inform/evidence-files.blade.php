@props(['files', 'download'])

{{-- Evidências em `evidence_files` (ex.: do engenheiro na decisão do parcial) nos modais de informe, no mesmo visual de <x-inform.files>.
     Download pelo método Livewire `download` (confere o acesso); imagem mostra miniatura pela rota files.evidence.preview. --}}

@php
    $images = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];
@endphp

<div {{ $attributes->class(['inform-files']) }}>
    @foreach ($files as $file)
        @php
            $name    = $file->original_name ?: $file->stored_name;
            $ext     = mb_strtolower((string) $file->extension);
            $isImage = in_array($ext, $images, true);
        @endphp
        <div class="inform-file" wire:key="evidence-file-{{ $file->id }}">
            @if ($isImage)
                <div class="thumb is-image">
                    <img src="{{ route('files.evidence.preview', ['file' => $file->id, 'thumbnail' => 1]) }}" alt="{{ $name }}" loading="lazy" onerror="this.remove()">
                </div>
            @else
                <div class="thumb"><i class="{{ \App\Helpers\FileIcon::getIcon($ext)->icon }}" aria-hidden="true"></i></div>
            @endif
            <div class="meta">
                <strong>{{ $name }}</strong>
                <small>{{ mb_strtoupper($ext) }}@if ($file->user) · {{ $file->user->name }}@endif @if ($file->uploaded_at) · {{ $file->uploaded_at->format('d/m/Y H:i') }}@endif</small>
            </div>
            <div class="actions">
                @if ($isImage)
                    <a href="{{ route('files.evidence.preview', ['file' => $file->id]) }}" target="_blank" rel="noopener" title="Ver"><i class="ri-eye-line" aria-hidden="true"></i></a>
                @endif
                <button type="button" wire:click="{{ $download }}({{ $file->id }})" title="Baixar"><i class="ri-download-2-line" aria-hidden="true"></i></button>
            </div>
        </div>
    @endforeach
</div>
