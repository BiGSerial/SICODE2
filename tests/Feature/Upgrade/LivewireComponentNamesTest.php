<?php

use Livewire\Component;
use Livewire\Mechanisms\ComponentRegistry;

// Livewire 3 converte nome em classe com Str::studly por segmento; pasta com "_" (ex.: Analises_pre) não volta para a
// classe e o @livewire('...') dá ComponentNotFoundException. Todo componente precisa ter um nome que resolve para ele
// mesmo; se não resolver, registre em App\Providers\LivewireV2CompatServiceProvider::ALIASES (ou renomeie a pasta).

it('todo componente Livewire tem um nome que o v3 resolve de volta para a própria classe', function () {
    $root      = dirname(__DIR__, 3) . '/app/Http/Livewire';
    $registry  = app(ComponentRegistry::class);
    $quebrados = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ($file->getExtension() !== 'php' || str_contains($file->getFilename(), '_bkp')) {
            continue;
        }

        $class = 'App\\Http\\Livewire\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));

        if (!class_exists($class) || (new ReflectionClass($class))->isAbstract() || !is_subclass_of($class, Component::class)) {
            continue;
        }

        $name = $registry->getName($class);

        try {
            $back = ltrim($registry->getClass($name), '\\');
        } catch (Throwable) {
            $back = null;
        }

        if ($back !== $class) {
            $quebrados[] = "{$name} => {$class}";
        }
    }

    expect($quebrados)->toBe([]);
})->group('upgrade');
