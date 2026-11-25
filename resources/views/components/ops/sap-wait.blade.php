@props(['sap' => null])

{{-- Atividade finalizada que continua na pilha do usuário até o SAP mudar (`SapUnchanged` / `ReportSapPending::badge()`): verde "Aguardando SAP"
     nas primeiras 24 h, vermelho "SAP pendente" depois. Sem `sap`, não desenha nada. --}}
@if ($sap)
    <x-ops.badge sm :tone="\App\Support\Ops\RowState::tone($sap['state'])" icon="ri-time-line" :label="$sap['label']" :hint="$sap['hint']" {{ $attributes }} />
@endif
