@props([
    'files' => collect([]),
    'deleteAction' => null,
    'downloadAction' => null,
    'showHeader' => true,
    'header' => 'ARQUIVOS ANEXADOS:',
    'card' => true,
    'class' => '',
])

{{-- Anexos (Pagamento, Fiscalização, Reclamações, controle de D5): casca do padrão de arquivos <x-ops.files> (docs/PADRAO_TELAS.md §9).
     Imagem e PDF com miniatura, imagem no carrossel do sistema (fechar não fecha o modal de baixo), demais em lista; arquivo que não existe
     mais mostra o ícone do tipo. `downloadAction`/`deleteAction`: métodos Livewire que recebem o id (mesma chamada de antes). --}}
@php
    use App\Models\{EvidenceFile, File};
    use App\Support\Files\FileItem;

    // Registro sem model conhecido (só `path`): mesma URL pública de antes, sem tocar no disco pela view.
    $legacyUrl = function ($file): ?string {
        $path = ltrim((string) ($file->path ?? ''), '/');

        return match (true) {
            $path === ''                     => null,
            str_starts_with($path, 'storage/') => asset($path),
            str_starts_with($path, 'public/')  => asset('storage/' . substr($path, strlen('public/'))),
            default                            => asset('storage/' . $path),
        };
    };

    $items = collect($files ?? [])->filter()->map(function ($file) use ($legacyUrl) {
        if ($file instanceof File || $file instanceof EvidenceFile) {
            return FileItem::of($file);
        }

        $name = (string) ($file->display_name ?? $file->original_name ?? $file->stored_name ?? basename((string) ($file->path ?? 'arquivo')));
        $url  = $legacyUrl($file);

        return [
            'key'      => 'att-' . ($file->id ?? md5($name)),
            'name'     => $name,
            'ext'      => (string) ($file->extension ?? $file->ext ?? pathinfo($name, PATHINFO_EXTENSION)),
            'size'     => $file->size ?? null,
            'meta'     => optional($file->created_at ?? null)->format('d/m/Y'),
            'preview'  => $url,
            'thumb'    => $url,
            'download' => $url,
            'id'       => $file->id ?? null,
        ];
    })->values();

    $actions = $deleteAction
        ? [['icon' => 'ri-delete-bin-line', 'label' => 'Excluir', 'call' => $deleteAction . '({id})', 'danger' => true]]
        : [];
@endphp

<div {{ $attributes->merge(['class' => 'attachments-component ' . $class]) }}>
    @if ($card)
        <div class="card mb-0 mt-0 shadow-sm border-top-0 rounded-top-0">
            <div class="card-body">
    @endif

    @if ($showHeader)
        <div class="d-flex align-items-center gap-2 mb-3">
            <i class="ri-attachment-2 text-primary" aria-hidden="true"></i>
            <strong class="text-uppercase small text-muted">{{ $header }}</strong>
        </div>
    @endif

    <x-ops.files :files="$items" :download-action="$downloadAction" :actions="$actions" empty="Nenhum arquivo anexado." />

    @if ($card)
            </div>
        </div>
    @endif
</div>
