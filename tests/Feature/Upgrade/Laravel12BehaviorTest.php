<?php

use App\Models\{Company, User};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{File, Validator};
use Ramsey\Uuid\Uuid;

// Laravel 12 (docs/upgrade/LARAVEL13_LIVEWIRE4.md, passo 3b).

it('mantém o UUID ordenado de antes nos models: id novo continua ordenando depois dos antigos', function () {
    // HasUuids passou a gerar UUIDv7 ("01…"), que ordena ANTES dos ids já gravados ("a3…").
    // HasVersion4Uuids mantém o Str::orderedUuid() do Laravel 10/11.
    foreach ([new User(), new Company()] as $model) {
        $id = $model->newUniqueId();

        expect(Uuid::fromString($id)->getFields()->getVersion())->toBe(4)
            ->and(strcmp($id, 'a3197739-2b21-4229-b909-ca9ccac61dcc'))->toBeGreaterThan(0);
    }
})->group('upgrade');

it('nenhum model usa HasUuids direto (usar HasVersion4Uuids)', function () {
    $offenders = collect(File::allFiles(app_path()))
        ->filter(fn ($file) => preg_match('/^\s*use\s+[^;]*\bHasUuids\b/m', $file->getContents()))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
})->group('upgrade');

it('a regra image deixou de aceitar SVG (avatar e fotos da empresa)', function () {
    $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>');
    $png = UploadedFile::fake()->image('logo.png');

    expect(Validator::make(['f' => $svg], ['f' => 'image'])->fails())->toBeTrue()
        ->and(Validator::make(['f' => $png], ['f' => 'image'])->passes())->toBeTrue();
})->group('upgrade');
