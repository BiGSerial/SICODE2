{{-- Células Empreiteira (centro de trabalho da operação 0010) e Status (OV: status SAP; Nota: centro de trabalho). Variável: $row. --}}
<td>
    @if ($row['contractor'])
        <span class="fw-semibold">{{ $row['contractor'] }}</span>
    @else
        <span class="ops-empty">—</span>
    @endif
</td>
<td>
    @if ($row['status'])
        <x-ops.badge mono tone="blue" :label="$row['status']" :hint="$row['isOv'] ? 'Status da nota no SAP' : 'Centro de trabalho da nota'" />
    @else
        <span class="ops-empty">—</span>
    @endif
</td>
