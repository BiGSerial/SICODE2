@props(['files', 'download'])

{{-- Evidências em `evidence_files` (ex.: do engenheiro na decisão do parcial) nos modais de informe: padrão do sistema (<x-ops.files>,
     docs/PADRAO_TELAS.md §9). Download pelo método Livewire `download` (confere o acesso). --}}

<x-ops.files {{ $attributes }} :files="collect($files)->map(fn ($file) => \App\Support\Files\FileItem::fromEvidence($file))" :download-action="$download" />
