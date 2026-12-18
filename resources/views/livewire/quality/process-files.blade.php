<div>
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-1">
            <button type="button" wire:click="setKind('todos')" class="btn btn-sm {{ $kind === 'todos' ? 'btn-primary' : 'btn-outline-primary' }}">Todos <span class="badge text-bg-light">{{ $all }}</span></button>
            @foreach ($kinds as $key => $label)
                @continue(empty($counts[$key]))
                <button type="button" wire:click="setKind('{{ $key }}')" class="btn btn-sm {{ $kind === $key ? 'btn-primary' : 'btn-outline-primary' }}">{{ $label }} <span class="badge text-bg-light">{{ $counts[$key] }}</span></button>
            @endforeach
        </div>
        <div class="d-flex gap-2 align-items-center">
            <div class="input-group input-group-sm" style="width: 220px;"><span class="input-group-text"><i class="ri-search-line"></i></span><input type="search" wire:model.live.debounce.400ms="search" class="form-control" placeholder="Buscar arquivo"></div>
            @if ($all)<a href="{{ route('quality.process.files.zip', $process) }}" class="btn btn-sm btn-success"><i class="ri-download-2-line"></i> Baixar tudo (.zip)</a>@endif
        </div>
    </div>

    @if ($items->isEmpty())
        <div class="ob-empty"><i class="ri-gallery-line"></i><div class="fw-bold">{{ $all ? 'Nenhum arquivo neste filtro.' : 'Nenhum arquivo enviado ainda.' }}</div><div class="small">Os arquivos anexados pelo usuário em cada rodada aparecem aqui para download.</div></div>
    @else
        {{-- Arquivos no padrão (<x-ops.files>, docs/PADRAO_TELAS.md §9): miniatura e prévia pelas rotas da Qualidade, que conferem o acesso à obra. --}}
        @php
            $fileItems = $items->map(function ($item) use ($process) {
                $file = $item->file;
                $ext  = mb_strtolower((string) ($file->ext ?: pathinfo((string) $item->name, PATHINFO_EXTENSION)));
                $view = in_array($item->kind['key'], ['image', 'pdf'], true) ? route('quality.process.file.preview', [$process, $file]) : null;

                return \App\Support\Files\FileItem::of([
                    'key'      => 'quality-file-' . $file->id,
                    'name'     => (string) $item->name,
                    'ext'      => $ext,
                    'size'     => $file->size,
                    'meta'     => collect([$file->User?->name, $file->created_at?->format('d/m/Y H:i')])->filter()->implode(' · ') ?: null,
                    'preview'  => $view,
                    'thumb'    => $item->kind['key'] === 'image' ? route('quality.process.file.preview', [$process, $file, 'thumbnail' => 1]) : null,
                    'download' => route('quality.process.file', [$process, $file]),
                    'id'       => $file->id,
                ])->with(tag: $item->tag);
            });
        @endphp
        <x-ops.files :files="$fileItems" gallery="quality-process-files" />
        @if ($items->count() < $total)
            <div class="text-center mt-3"><button type="button" wire:click="loadMore" class="btn btn-outline-primary btn-sm">Carregar mais ({{ $total - $items->count() }})</button></div>
        @endif
    @endif
</div>
