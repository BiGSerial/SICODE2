<?php

// Livewire 3 (upgrade: docs/upgrade/LARAVEL13_LIVEWIRE4.md, Fase 1).
// Mantém o comportamento do SICODE no Livewire 2: namespace App\Http\Livewire, layout layouts.app,
// binding direto em atributo de model (legacy_model_binding) e upload de até 30 MB.

return [

    // Os ~590 componentes continuam em App\Http\Livewire (o padrão do v3 seria App\Livewire).
    'class_namespace' => 'App\\Http\\Livewire',

    'view_path' => resource_path('views/livewire'),

    // Layout das rotas full-page (Route::get(..., Componente::class)).
    'layout' => 'layouts.app',

    'lazy_placeholder' => null,

    'temporary_file_upload' => [
        'disk'          => null,
        'rules'         => ['required', 'file', 'max:30720'], // 30 MB (AttachmentPolicy::MAX_FILE_MB)
        'directory'     => null,
        'middleware'    => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        'max_upload_time' => 5,
        'cleanup'         => true,
    ],

    'render_on_redirect' => false,

    // wire:model="note.campo" direto em atributo de model Eloquent (327 usos). Desligar aos poucos na Fase 4.
    'legacy_model_binding' => true,

    'inject_assets' => true,

    'navigate' => [
        'show_progress_bar'  => true,
        'progress_bar_color' => '#2299dd',
    ],

    'inject_morph_markers' => true,

    'smart_wire_keys' => false,

    // Igual ao v2: sem $paginationTheme o padrão é tailwind; as 194 telas com 'bootstrap' continuam bootstrap.
    'pagination_theme' => 'tailwind',

    'release_token' => 'a',
];
