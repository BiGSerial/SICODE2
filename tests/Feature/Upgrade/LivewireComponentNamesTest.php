<?php

use Livewire\Component;

// Livewire 3 e 4 convertem nome em classe com Str::studly por segmento; pasta com "_" (ex.: Analises_pre) não volta para a
// classe e o @livewire('...') dá ComponentNotFoundException. Todo componente precisa ter um nome que resolve para ele
// mesmo; se não resolver, registre em App\Providers\LivewireV2CompatServiceProvider::ALIASES (ou renomeie a pasta).

it('todo componente Livewire tem um nome que o Livewire resolve de volta para a própria classe', function () {
    $root = dirname(__DIR__, 3) . '/app/Http/Livewire';
    // v4: livewire.finder (classe -> nome) e livewire.factory (nome -> classe); no v3 era o ComponentRegistry.
    $finder    = app('livewire.finder');
    $factory   = app('livewire.factory');
    $quebrados = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getFilename(), '_bkp')) {
            continue;
        }

        $class = 'App\\Http\\Livewire\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));

        if (!class_exists($class) || (new ReflectionClass($class))->isAbstract() || !is_subclass_of($class, Component::class)) {
            continue;
        }

        $name = $finder->normalizeName($class);

        try {
            $back = ltrim($factory->resolveComponentClass($name), '\\');
        } catch (Throwable) {
            $back = null;
        }

        if ($back !== $class) {
            $quebrados[] = "{$name} => {$class}";
        }
    }

    expect($quebrados)->toBe([]);
})->group('upgrade');
