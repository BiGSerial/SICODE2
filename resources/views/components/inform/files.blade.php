@props(['files', 'blocked' => []])

{{-- `blocked`: ids (chave) dos arquivos sem download (ADS tácita para quem não é SUPERADM): mostram o cadeado no lugar das ações. --}}

@php
    $images = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp'];
@endphp

<div {{ $attributes->class(['inform-files']) }}>
    @foreach ($files as $file)
        @php
            $isBlocked = isset($blocked[$file->id]);
            $isImage   = !$isBlocked && in_array(mb_strtolower((string) $file->ext), $images, true);
        @endphp
        <div class="inform-file">
            <div class="thumb">
                @if ($isImage)
                    <img src="{{ route('files.preview', ['file' => $file->id, 'thumbnail' => 1]) }}" alt="{{ $file->file_name }}" loading="lazy"
                        onerror="this.remove()">
                @else
                    <i class="{{ \App\Helpers\FileIcon::getIcon($file->ext)->icon }}"></i>
                @endif
            </div>
            <div class="meta">
                <strong>{{ $file->file_name }}</strong>
                <small>{{ $file->Service?->service ? mb_strtoupper($file->Service->service) . ' · ' : '' }}{{ mb_strtoupper((string) $file->ext) }}@if ($file->User) · {{ $file->User->name }}@endif</small>
            </div>
            <div class="actions">
                @if ($isBlocked)
                    <i class="ri-lock-line" title="ADS tácita: download bloqueado"></i>
                @else
                @if ($isImage)
                    <a href="{{ route('files.preview', ['file' => $file->id]) }}" target="_blank" rel="noopener" title="Abrir"><i class="ri-eye-line"></i></a>
                @endif
                <a href="{{ route('files.download', ['file' => $file->id]) }}" title="Baixar"><i class="ri-download-2-line"></i></a>
                @endif
            </div>
        </div>
    @endforeach
</div>
