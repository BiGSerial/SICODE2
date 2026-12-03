@props([
    'date' => null,
    'days' => null,
    'rule' => 'dispatch',
    'ok'   => null,
    'warn' => null,
    'what' => null,
    'business' => false,
])

{{-- Padrão "data + dias" das telas de controle (stack): o selo de <x-ops.date> com a data em cima e os dias por extenso embaixo ("12 dias"), na cor do prazo.
     `rule` = dispatch | assigned | informed (faixas em App\Support\Ops\ControlAge); `ok`/`warn` trocam a faixa de uma tela com regra própria;
     `days` já calculado (se a tela precisa do mesmo número em outro lugar), senão sai da data. `business`: conta e escreve em dias úteis
     (a tela passa a unidade da regra de prazo da atividade). Padrão: docs/PADRAO_LISTAS_OPERACIONAIS.md §13. --}}
@php
    $date  = $date ? ($date instanceof \Carbon\CarbonInterface ? $date : \Carbon\Carbon::parse($date)) : null;
    $limit = \App\Support\Ops\ControlAge::rule($rule, $ok, $warn, $what);
    $days  = $date ? ($days ?? \App\Support\Ops\ControlAge::daysIn($date, (bool) $business)) : null;
@endphp

<x-ops.date :date="$date" :tone="\App\Support\Ops\ControlAge::tone($days, $limit)" :since="$days" :business="(bool) $business" :hint="\App\Support\Ops\ControlAge::hint($days, $limit, (bool) $business)" {{ $attributes }} />
