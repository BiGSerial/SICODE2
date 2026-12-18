@props([
    'files'   => [],
    'gallery' => null,
    'remove'  => null,
    'downloadAction' => null,
    'empty'   => null,
    'select'  => null,
    'actions' => [],
])

{{-- Arquivos em tela ou modal (docs/PADRAO_TELAS.md §9). `files`: File, EvidenceFile, upload do Livewire, FileItem ou array (App\Support\Files\FileItem::of).
     Imagem e PDF viram miniatura (PDF: 1ª página, desenhada no navegador); imagem abre no carrossel do sistema (resources/js/ops/gallery.js),
     navegando entre as imagens deste bloco, e fechar o carrossel não fecha o modal. Demais arquivos em lista que se ajusta à largura.
     `remove`: chamada Livewire com `{key}` no lugar da chave do arquivo (ex.: "removeUpload('anexos', '{key}')") para tirar antes de salvar.
     `downloadAction`: método Livewire que baixa pelo id (quando o download precisa conferir acesso no componente).
     `select`: propriedade Livewire (array de ids) para marcar arquivos (ex.: baixar selecionados); arquivo bloqueado não tem caixa.
     `actions`: ações extras por arquivo, [['icon' => 'ri-…', 'label' => 'Editar', 'call' => "\$dispatchTo('x', 'editFile', [{id}])", 'danger' => false]];
     `'confirm' => 'Excluir {name}?'` pede confirmação (SweetAlert2, resources/js/ops/confirm.js) antes de chamar.
     O `tag` do FileItem vira um selo ao lado do nome (ex.: "ADS TÁCITA"). Imagem que não existe mais mostra o ícone do tipo, nunca a imagem quebrada. --}}

@php
    use App\Support\Files\FileItem;

    $items   = collect($files ?? [])->filter()->map(fn ($file) => FileItem::of($file))->values();
    $thumbs  = $items->filter(fn (FileItem $item) => $item->hasThumb());
    $others  = $items->reject(fn (FileItem $item) => $item->hasThumb());
    $group   = $gallery ?: 'ops-gallery-' . \Illuminate\Support\Str::random(8);
    $removeOf = fn (FileItem $item) => $remove ? str_replace('{key}', $item->key, $remove) : null;
    $callOf   = fn (array $action, FileItem $item) => str_replace('{id}', (string) $item->id, $action['call']);
    $canPick  = fn (FileItem $item) => $select && $item->id !== null && !$item->locked;
@endphp

<div {{ $attributes->class(['ops-files']) }}>
    @if ($items->isEmpty())
        @if ($empty)
            <p class="ops-files-empty mb-0">{{ $empty }}</p>
        @endif
    @endif

    @if ($thumbs->isNotEmpty())
        <div class="ops-files-grid">
            @foreach ($thumbs as $item)
                @php
                    [$icon, $tone] = $item->icon();
                    $sub = collect([mb_strtoupper($item->ext), $item->sizeLabel(), $item->meta])->filter()->implode(' · ');
                @endphp
                <div class="ops-file-card" wire:key="ops-file-{{ $item->key }}">
                    @if ($item->opensGallery())
                        <button type="button" class="ops-file-thumb is-zoom" title="Ver {{ $item->name }}"
                            data-ops-gallery="{{ $group }}" data-src="{{ $item->preview }}" data-title="{{ $item->name }}" data-download="{{ $item->locked ? '' : $item->download }}">
                            <i class="{{ $icon }} ops-file-tone-{{ $tone }}" aria-hidden="true"></i>
                            <img src="{{ $item->thumb }}" alt="{{ $item->name }}" loading="lazy" onerror="this.remove()">
                        </button>
                    @else
                        <a class="ops-file-thumb is-pdf" href="{{ $item->preview }}" target="_blank" rel="noopener" title="Abrir {{ $item->name }}"
                            data-ops-pdf-thumb="{{ $item->preview }}">
                            <i class="{{ $icon }} ops-file-tone-{{ $tone }}" aria-hidden="true"></i>
                            <span class="ops-file-ext">{{ $item->ext }}</span>
                        </a>
                    @endif
                    <div class="ops-file-card-body">
                        <strong title="{{ $item->name }}">{{ $item->name }}</strong>
                        @if ($item->tag)
                            <span class="ops-file-tag">{{ $item->tag }}</span>
                        @endif
                        @if ($sub !== '')
                            <small title="{{ $sub }}">{{ $sub }}</small>
                        @endif
                    </div>
                    <div class="ops-file-actions">
                        @if ($canPick($item))
                            <label class="ops-file-pick" title="Selecionar"><input class="form-check-input" type="checkbox" value="{{ $item->id }}" wire:model.live="{{ $select }}" aria-label="Selecionar {{ $item->name }}"></label>
                        @endif
                        @if ($item->locked)
                            <i class="ri-lock-line ops-file-lock" title="{{ $item->lockedReason ?: 'Download bloqueado' }}" aria-label="{{ $item->lockedReason ?: 'Download bloqueado' }}"></i>
                        @endif
                        @if ($item->opensGallery())
                            <button type="button" title="Ver" aria-label="Ver {{ $item->name }}" data-ops-gallery-open="{{ $group }}" data-src="{{ $item->preview }}"><i class="ri-zoom-in-line" aria-hidden="true"></i></button>
                        @elseif ($item->preview)
                            <a href="{{ $item->preview }}" target="_blank" rel="noopener" title="Abrir" aria-label="Abrir {{ $item->name }}"><i class="ri-external-link-line" aria-hidden="true"></i></a>
                        @endif
                        @if ($downloadAction && $item->id !== null && !$item->locked)
                            <button type="button" title="Baixar" aria-label="Baixar {{ $item->name }}" wire:click="{{ $downloadAction }}(@js($item->id))"><i class="ri-download-2-line" aria-hidden="true"></i></button>
                        @elseif ($item->download && !$item->locked)
                            <a href="{{ $item->download }}" title="Baixar" aria-label="Baixar {{ $item->name }}"><i class="ri-download-2-line" aria-hidden="true"></i></a>
                        @endif
                        @foreach ($actions as $action)
                            <button type="button" @class(['is-remove' => $action['danger'] ?? false]) title="{{ $action['label'] }}" aria-label="{{ $action['label'] }} {{ $item->name }}" wire:click.prevent="{{ $callOf($action, $item) }}"
                                @if (!empty($action['confirm'])) data-confirm="{{ str_replace('{name}', $item->name, $action['confirm']) }}" data-confirm-title="{{ $action['label'] }}" data-confirm-ok="{{ $action['label'] }}" @if ($action['danger'] ?? false) data-confirm-danger @endif @endif><i class="{{ $action['icon'] }}" aria-hidden="true"></i></button>
                        @endforeach
                        @if ($removeOf($item))
                            <button type="button" class="is-remove" title="Remover" aria-label="Remover {{ $item->name }}" wire:click="{{ $removeOf($item) }}" wire:loading.attr="disabled"><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @if ($others->isNotEmpty())
        <ul class="ops-files-list">
            @foreach ($others as $item)
                @php
                    [$icon, $tone] = $item->icon();
                    $sub = collect([mb_strtoupper($item->ext ?: 'arquivo'), $item->sizeLabel(), $item->meta])->filter()->implode(' · ');
                @endphp
                <li class="ops-file-row" wire:key="ops-file-{{ $item->key }}">
                    @if ($select)
                        <span class="ops-file-pick">
                            @if ($canPick($item))
                                <input class="form-check-input" type="checkbox" value="{{ $item->id }}" wire:model.live="{{ $select }}" aria-label="Selecionar {{ $item->name }}">
                            @endif
                        </span>
                    @endif
                    <span class="ops-file-icon ops-file-tone-{{ $tone }}"><i class="{{ $icon }}" aria-hidden="true"></i></span>
                    <span class="ops-file-text">
                        <strong title="{{ $item->name }}">{{ $item->name }}@if ($item->tag) <span class="ops-file-tag">{{ $item->tag }}</span>@endif</strong>
                        <small title="{{ $sub }}">{{ $sub }}</small>
                    </span>
                    <span class="ops-file-actions">
                        @if ($item->locked)
                            <i class="ri-lock-line ops-file-lock" title="{{ $item->lockedReason ?: 'Download bloqueado' }}" aria-label="{{ $item->lockedReason ?: 'Download bloqueado' }}"></i>
                        @endif
                        @if ($downloadAction && $item->id !== null && !$item->locked)
                            <button type="button" title="Baixar" aria-label="Baixar {{ $item->name }}" wire:click="{{ $downloadAction }}(@js($item->id))"><i class="ri-download-2-line" aria-hidden="true"></i></button>
                        @elseif ($item->download && !$item->locked)
                            <a href="{{ $item->download }}" title="Baixar" aria-label="Baixar {{ $item->name }}"><i class="ri-download-2-line" aria-hidden="true"></i></a>
                        @endif
                        @foreach ($actions as $action)
                            <button type="button" @class(['is-remove' => $action['danger'] ?? false]) title="{{ $action['label'] }}" aria-label="{{ $action['label'] }} {{ $item->name }}" wire:click.prevent="{{ $callOf($action, $item) }}"
                                @if (!empty($action['confirm'])) data-confirm="{{ str_replace('{name}', $item->name, $action['confirm']) }}" data-confirm-title="{{ $action['label'] }}" data-confirm-ok="{{ $action['label'] }}" @if ($action['danger'] ?? false) data-confirm-danger @endif @endif><i class="{{ $action['icon'] }}" aria-hidden="true"></i></button>
                        @endforeach
                        @if ($removeOf($item))
                            <button type="button" class="is-remove" title="Remover" aria-label="Remover {{ $item->name }}" wire:click="{{ $removeOf($item) }}" wire:loading.attr="disabled"><i class="ri-delete-bin-line" aria-hidden="true"></i></button>
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endif
</div>
