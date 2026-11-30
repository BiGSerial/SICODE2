@props(['files', 'blocked' => []])

{{-- Arquivos dos modais de informe. `blocked`: ids (chave) dos arquivos sem download (ADS tácita para quem não é SUPERADM): mostram o
     cadeado no lugar das ações. Imagem abre no carrossel (resources/js/inform/gallery.js), navegando entre as imagens deste bloco. --}}

@php
    $images  = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];
    $gallery = 'inform-gallery-' . \Illuminate\Support\Str::random(8);
@endphp

<div {{ $attributes->class(['inform-files']) }}>
    @foreach ($files as $file)
        @php
            $isBlocked = isset($blocked[$file->id]);
            $isImage   = !$isBlocked && in_array(mb_strtolower((string) $file->ext), $images, true);
            $name      = $file->display_name;
            $download  = route('files.download', ['file' => $file->id]);
        @endphp
        <div class="inform-file">
            @if ($isImage)
                <button type="button" class="thumb is-image" title="Ver {{ $name }}"
                    data-inform-gallery="{{ $gallery }}" data-src="{{ route('files.preview', ['file' => $file->id]) }}" data-title="{{ $name }}" data-download="{{ $download }}">
                    <img src="{{ route('files.preview', ['file' => $file->id, 'thumbnail' => 1]) }}" alt="{{ $name }}" loading="lazy" onerror="this.remove()">
                </button>
            @else
                <div class="thumb"><i class="{{ \App\Helpers\FileIcon::getIcon($file->ext)->icon }}" aria-hidden="true"></i></div>
            @endif
            <div class="meta">
                <strong>{{ $name }}</strong>
                <small>{{ $file->Service?->service ? mb_strtoupper($file->Service->service) . ' · ' : '' }}{{ mb_strtoupper((string) $file->ext) }}@if ($file->User) · {{ $file->User->name }}@endif</small>
            </div>
            <div class="actions">
                @if ($isBlocked)
                    <i class="ri-lock-line" title="ADS tácita: download bloqueado"></i>
                @else
                    @if ($isImage)
                        <button type="button" title="Ver" data-inform-gallery-open="{{ $gallery }}" data-src="{{ route('files.preview', ['file' => $file->id]) }}"><i class="ri-eye-line" aria-hidden="true"></i></button>
                    @endif
                    <a href="{{ $download }}" title="Baixar"><i class="ri-download-2-line" aria-hidden="true"></i></a>
                @endif
            </div>
        </div>
    @endforeach
</div>
