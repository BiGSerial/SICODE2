<?php

use App\Services\Dispatch\DispatchException;
use App\Services\Quality\QualityWorkflowException;
use App\Support\Errors\ErrorCode;
use Tests\TestCase;

uses(TestCase::class);

it('monta o código com a sigla da região: DES no ES e DSP em SP', function () {
    config(['sicode.ruleset' => 'es']);
    expect(ErrorCode::NoteInQuality->code())->toBe('DES-101');

    config(['sicode.ruleset' => 'sp']);
    expect(ErrorCode::ActivityClosed->code())->toBe('DSP-004')
        ->and(ErrorCode::DispatchUnexpected->code())->toBe('DSP-900');
});

it('mostra a mensagem com o código na tela', function () {
    config(['sicode.ruleset' => 'es']);

    $e = DispatchException::of(ErrorCode::OpenActivityExists, 'Já existe atividade aberta.');

    expect($e->getMessage())->toBe('Já existe atividade aberta.')
        ->and($e->userMessage())->toBe('Já existe atividade aberta. (DES-018)')
        ->and($e->context())->toBe(['error_code' => 'DES-018']);
});

it('exceção lançada sem código cai no código genérico da área, nunca sem código', function () {
    config(['sicode.ruleset' => 'sp']);

    expect((new QualityWorkflowException('x'))->userMessage())->toBe('x (DSP-199)')
        ->and((new DispatchException('y'))->userMessage())->toBe('y (DSP-099)');
});

it('todo despacho lança DispatchException com código (::of), nunca com new', function () {
    $offenders = collect(\Illuminate\Support\Facades\File::allFiles(app_path()))
        ->filter(fn ($f) => str_contains($f->getContents(), 'new DispatchException('))
        ->map(fn ($f) => $f->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('todo código do catálogo está documentado em docs/ERROS.md', function () {
    $doc = file_get_contents(base_path('docs/ERROS.md'));

    foreach (ErrorCode::cases() as $case) {
        expect($doc)->toContain(sprintf('D{UF}-%03d', $case->value));
    }
});
