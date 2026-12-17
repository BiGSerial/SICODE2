@props(['files', 'blocked' => []])

{{-- Arquivos dos modais de informe: o padrão do sistema (<x-ops.files>, docs/PADRAO_TELAS.md §9). `blocked`: ids (chave) dos arquivos
     sem download (ADS tácita para quem não é SUPERADM): mostram o cadeado no lugar das ações e não abrem visualização. --}}

<x-ops.files {{ $attributes }}
    :files="collect($files)->map(fn ($file) => \App\Support\Files\FileItem::fromFile($file, isset($blocked[$file->id]), 'ADS tácita: download bloqueado'))" />
