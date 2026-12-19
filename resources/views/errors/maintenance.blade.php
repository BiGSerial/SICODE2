{{-- Página da manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md). Montada uma vez, no `artisan down` do agendador
     (MaintenanceService::tick), com a manutenção já ativa; o servidor a entrega a todo pedido até a liberação. --}}
@php $maintenance = \App\Models\ScheduledMaintenance::query()->where('status', \App\Models\ScheduledMaintenance::ACTIVE)->latest('id')->first(); @endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>SICODE em manutenção</title>
    <link href="{{ asset('assets/vendor/remixicon/remixicon.css') }}" rel="stylesheet">
    @vite(['resources/sass/app.scss'])
</head>
<body>
    <main class="maint-page">
        <div class="maint-card">
            <i class="ri-tools-line" aria-hidden="true"></i>
            <h1>O SICODE está em manutenção</h1>
            <p>{{ \App\Support\Notices\NoticeVars::fill($maintenance?->message) ?? 'Manutenção programada do sistema.' }}</p>
            @if ($maintenance)
                <p>Previsão de volta: <strong>{{ $maintenance->expectedEnd()->format('d/m/Y H:i') }}</strong>.</p>
            @endif
            <p>Esta página se atualiza sozinha. Quando o sistema for liberado, entre de novo normalmente.</p>
        </div>
    </main>
</body>
</html>
