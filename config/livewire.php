<?php

// Livewire 4 (upgrade: docs/upgrade/LARAVEL13_LIVEWIRE4.md, Fases 1 e 2).
// Mantém o comportamento do SICODE no Livewire 2: namespace App\Http\Livewire, layout layouts.app,
// binding direto em atributo de model (legacy_model_binding) e upload de até 30 MB.

return [

    // Os ~590 componentes continuam em App\Http\Livewire (o padrão do v3 seria App\Livewire).
    'class_namespace' => 'App\\Http\\Livewire',

    'class_path' => app_path('Http/Livewire'),
    'view_path'  => resource_path('views/livewire'),
    // make:livewire continua gerando classe + view (o padrão do v4 é componente de arquivo único com ⚡ no nome).
    'make_command' => [
        'type'  => 'class',
        'emoji' => false,
        'with'  => ['js' => false, 'css' => false, 'test' => false],
    ],

    // Layout das rotas full-page (Route::get(..., Componente::class)).
    'component_layout' => 'layouts.app',

    'component_placeholder' => null,

    'temporary_file_upload' => [
        'disk'          => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', 'local'), // temporário do upload: sempre local (operacional); o documento vai ao Blob pelo FileStorageService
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

    // O padrão do v4 é true; false mantém as chaves de componente filho como no v2/v3. Rever na Fase 4.
    'smart_wire_keys' => false,

    // Igual ao v2: sem $paginationTheme o padrão é tailwind; as 194 telas com 'bootstrap' continuam bootstrap.
    'pagination_theme' => 'tailwind',

    'release_token' => 'a',
    'csp_safe'      => false,
    // Limites por requisição, novos no v4 (o v3 não limitava). Valores do pacote, explícitos de propósito.
    // Medição no crawl de 97 telas (2026-11-17, scripts/upgrade/provas/crawl.cjs): maior requisição 13 KB, 3 componentes,
    // 1 chamada, caminho de wire:model com até 3 níveis. Busca em massa com 10 mil notas fica em ~110 KB.
    'payload' => [
        'max_size'          => 1024 * 1024, // 1 MB
        'max_nesting_depth' => 10,
        'max_calls'         => 50,
        'max_components'    => 200,
    ],
];
