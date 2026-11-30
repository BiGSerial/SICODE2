@props(['service'])

{{-- Aviso das listas de Serviço quando a auto-atribuição está bloqueada para o usuário (App\Services\SelfAssign\SelfAssignPolicy). --}}
<div class="ops-warning mb-3" role="status">
    <i class="ri-lock-line" aria-hidden="true"></i>
    A auto-atribuição está bloqueada em <strong>{{ $service->service }}</strong>: as Notas/OVs chegam a você pelo despacho. Fale com o seu gestor se precisar assumir uma.
</div>
