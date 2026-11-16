<?php

// Componentes que já falham no smoke antes do upgrade (Laravel 10 + Livewire 2, retrato de 2026-11-16).
// Só remover linhas: componente novo aqui é regressão. Formato: classe => causa.

return [
    // Código morto: a view não existe.
    'App\Http\Livewire\ChangePass'           => 'View [livewire.change-pass] não existe',
    'App\Http\Livewire\Partner\RejectedList' => 'View [Livewire.partner.rejectedlist] não existe',

    // Dependem de registro/contexto que o banco de teste vazio não tem.
    'App\Http\Livewire\Production\Actions\Noteinfo'            => 'Undefined variable $production na view',
    'App\Http\Livewire\Responsible\ApprovalList'               => 'Attempt to read property "uuid" on null',
    'App\Http\Livewire\Services\Desenho\Modals\Retornointerno' => 'Attempt to read property "d5" on null',
    'App\Http\Livewire\Status\Bancosicode'                     => 'Attempt to read property "created_at" on null (sem bancoupdate)',

    // A tabela jobs não é criada por nenhuma migration (existe só nos bancos já em uso).
    'App\Http\Livewire\Config\System\JobsServices' => 'Table jobs doesn\'t exist',

    // Bloqueiam o superadm de teste no mount (403/404).
    'App\Http\Livewire\Closure\Work\All'                 => '403 no mount',
    'App\Http\Livewire\Partner\Forms\Reworkreports'      => '403 no mount (exige usuário de parceira)',
    'App\Http\Livewire\Services\Oexterno\Protocols\Main' => '404 no mount',
];
