{{-- Células comuns da obra: Nota (tipo e nota expressa), Ordens, Arquivos, Rubrica. Variáveis: $row, $tacitFileIds. --}}
<td>
    <x-ops.note :note="$row['note'] ?: '—'">
        <span class="d-inline-flex gap-1">
            <x-ops.badge sm :tone="$row['isOv'] ? 'teal' : 'muted'" :label="$row['isOv'] ? 'OV' : 'Nota'" :hint="$row['isOv'] ? 'Ordem de venda' : 'Nota'" />
            @if ($row['is45'])
                <x-ops.badge sm tone="amber" icon="ri-fire-line" label="45 dias" hint="Nota expressa: prazo de execução de 45 dias" />
            @endif
        </span>
    </x-ops.note>
</td>
<td><div class="ops-cell-stack is-center">@forelse ($row['orders'] as $order)<span class="ops-note-line"><x-ops.copy :value="$order" label="ordem" /><span class="fw-semibold">{{ $order }}</span></span>@empty<span class="ops-empty">—</span>@endforelse</div></td>
<td>
    @if ($row['files'] && $row['files']->isNotEmpty())
        <x-files.select-download-list :files="$row['files']" :tacit-file-ids="$tacitFileIds" />
    @else
        <span class="ops-empty" title="Obra sem arquivos">—</span>
    @endif
</td>
<td class="is-left"><span class="d-block text-truncate" title="{{ $row['rubrica'] }}">{{ $row['rubrica'] ?: '—' }}</span></td>
