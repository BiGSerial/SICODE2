<?php

use App\Models\{Company, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Cache, Http, Mail, Notification, Queue, Storage};
use Livewire\{Component, Livewire};

// Rede da Fase 0 do upgrade (docs/upgrade/LARAVEL13_LIVEWIRE4.md §5): monta cada componente Livewire
// que não exige parâmetro no mount() e só espera "não lançou exceção". Pega as quebras em massa
// das fases 1 e 2. Os que já falham hoje (banco vazio, dependem de contexto, SQL Server) ficam em
// livewire-smoke-known-failures.php: a lista só pode encolher; componente novo nela é regressão.

uses(RefreshDatabase::class)->group('upgrade');

function smokeComponents(): array
{
    $root = dirname(__DIR__, 3) . '/app/Http/Livewire';
    $out  = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        $class = 'App\\Http\\Livewire\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($root) + 1));

        if (!class_exists($class)) {
            continue;
        }

        $ref = new ReflectionClass($class);

        if ($ref->isAbstract() || !$ref->isSubclassOf(Component::class)) {
            continue;
        }

        if ($ref->hasMethod('mount') && $ref->getMethod('mount')->getNumberOfRequiredParameters() > 0) {
            continue;
        }

        $out[] = $class;
    }

    sort($out);

    return $out;
}

function smokeKnownFailures(): array
{
    return require __DIR__ . '/livewire-smoke-known-failures.php';
}

beforeEach(function () {
    Cache::flush();
    Bus::fake();
    Queue::fake();
    Mail::fake();
    Notification::fake();
    Storage::fake('local');
    Storage::fake('public');
    Http::fake();

    $company = Company::query()->create(['name' => 'Empresa Smoke', 'email' => 'smoke@example.com']);

    $this->actingAs(User::factory()->create([
        'company_id' => $company->id,
        'superadm'   => true,
        'admin'      => true,
        'management' => true,
        'operator'   => true,
        'user'       => true,
        'contract'   => false,
        'engineer'   => true,
    ]));
});

it('monta sem exceção', function (string $class) {
    $known = smokeKnownFailures();

    if (isset($known[$class])) {
        $this->markTestSkipped('Já falha antes do upgrade: ' . $known[$class]);
    }

    Livewire::test($class)->assertOk();
})->with(fn () => smokeComponents());

it('a lista de falhas conhecidas só tem componentes que existem', function () {
    $missing = array_diff(array_keys(smokeKnownFailures()), smokeComponents());

    expect($missing)->toBe([]);
});
