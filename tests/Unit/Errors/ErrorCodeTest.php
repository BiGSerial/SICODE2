<?php

use App\Services\Closure\{ClosureDispatchException, ClosureOrderBatchException, ClosureTransferException};
use App\Services\Dispatch\DispatchException;
use App\Services\Quality\QualityWorkflowException;
use App\Support\Errors\{ErrorCode, UnexpectedError};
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
        ->and($e->userMessage())->toMatch('/^Já existe atividade aberta\. \(DES-018-[0-9]{12}-[A-Z2-9]{4}\)$/')
        ->and($e->context())->toBe(['error_code' => 'DES-018', 'error_id' => $e->errorId()])
        // Mesmo id em toda exibição da mesma ocorrência.
        ->and($e->userMessage())->toBe('Já existe atividade aberta. (' . $e->errorId() . ')');
});

it('exceção lançada sem código cai no código genérico da área, nunca sem código', function () {
    config(['sicode.ruleset' => 'sp']);

    expect((new QualityWorkflowException('x'))->userMessage())->toMatch('/^x \(DSP-199-[0-9]{12}-[A-Z2-9]{4}\)$/')
        ->and((new DispatchException('y'))->userMessage())->toMatch('/^y \(DSP-099-[0-9]{12}-[A-Z2-9]{4}\)$/');
});

it('despacho, Qualidade e despacho do Encerramento lançam com código (::of), nunca com new', function () {
    $offenders = collect(\Illuminate\Support\Facades\File::allFiles(app_path()))
        ->filter(fn ($f) => (bool) preg_match('/new (DispatchException|QualityWorkflowException|ClosureDispatchException)\(/', $f->getContents()))
        ->map(fn ($f) => $f->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

it('exceções do Encerramento caem no código da área quando lançadas sem código', function () {
    config(['sicode.ruleset' => 'es']);

    expect((new ClosureTransferException('x'))->userMessage())->toMatch('/^x \(DES-292-[0-9]{12}-[A-Z2-9]{4}\)$/')
        ->and((new ClosureOrderBatchException('y'))->userMessage())->toMatch('/^y \(DES-296-[0-9]{12}-[A-Z2-9]{4}\)$/')
        ->and(ClosureDispatchException::of(ErrorCode::ClosureLockedByRi, 'z')->userMessage())->toMatch('/^z \(DES-204-[0-9]{12}-[A-Z2-9]{4}\)$/');
});

it('UnexpectedError::message mostra a regra com código e transforma o resto em 9xx com referência', function () {
    config(['sicode.ruleset' => 'sp']);

    expect(UnexpectedError::message(QualityWorkflowException::of(ErrorCode::QualityN2Only, 'Somente o N2.'), ErrorCode::QualityUnexpected))
        ->toMatch('/^Somente o N2\. \(DSP-112-[0-9]{12}-[A-Z2-9]{4}\)$/')
        ->and(UnexpectedError::message(new PDOException('SQLSTATE[42S22]: coluna id'), ErrorCode::ClosureUnexpected))
        ->toMatch('/^Erro inesperado \(DSP-901-[0-9]{12}-[A-Z2-9]{4}\)\. Informe este código ao suporte\.$/')
        ->and(UnexpectedError::message(new TypeError('argumento nulo'), ErrorCode::ClosureUnexpected))
        ->toMatch('/^Erro inesperado \(DSP-901/')
        // Regra legada ainda sem código: mantém o texto e ganha o código da área + referência.
        ->and(UnexpectedError::message(new RuntimeException('Nota já está cancelada.'), ErrorCode::ClosureUnexpected))
        ->toMatch('/^Nota já está cancelada\. \(DSP-901-[0-9]{12}-[A-Z2-9]{4}\)$/');
});

it('todo código do catálogo está documentado em docs/ERROS.md', function () {
    $doc = file_get_contents(base_path('docs/ERROS.md'));

    foreach (ErrorCode::cases() as $case) {
        expect($doc)->toContain(sprintf('D{UF}-%03d', $case->value));
    }
});

it('nenhuma tela mostra getMessage() cru em catch amplo (use UnexpectedError)', function () {
    $offenders = [];

    foreach (\Illuminate\Support\Facades\File::allFiles(app_path('Http')) as $file) {
        $src = $file->getContents();

        if (!preg_match_all('/catch \(\\\\?(?:Throwable|Exception) \$(\w+)\)\s*\{/', $src, $matches, PREG_OFFSET_CAPTURE)) {
            continue;
        }

        foreach ($matches[0] as $index => [$match, $offset]) {
            $var   = $matches[1][$index][0];
            $start = $offset + strlen($match);
            $depth = 1;

            for ($i = $start; $i < strlen($src) && $depth > 0; $i++) {
                $depth += $src[$i] === '{' ? 1 : ($src[$i] === '}' ? -1 : 0);
            }

            foreach (explode("\n", substr($src, $start, $i - $start)) as $line) {
                $line = trim($line);

                if (str_starts_with($line, '//') || preg_match('/(Log::|report\(|logger\(|=>\s*\$' . $var . '->getMessage\(\),?$)/', $line) && !preg_match('/(title|html|text|message|menssage|reason)\'\s*=>/', $line)) {
                    continue;
                }

                if (str_contains($line, '$' . $var . '->getMessage()')) {
                    $offenders[] = $file->getRelativePathname() . ': ' . $line;
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('cada mensagem exibida grava uma linha no log com o mesmo id único', function () {
    config(['sicode.ruleset' => 'es']);
    \Illuminate\Support\Facades\Log::spy();

    $e  = DispatchException::of(ErrorCode::ActivityClosed, 'Atividade já encerrada.');
    $id = $e->errorId();
    $e->userMessage();

    expect($id)->toMatch('/^DES-004-\d{12}-[A-Z2-9]{4}$/')
        ->and(substr($id, 8, 6))->toBe(now()->format('ymd'));

    \Illuminate\Support\Facades\Log::shouldHaveReceived('log')->once()
        ->withArgs(fn ($level, $message, $context) => $level === 'notice' && $message === "[{$id}] Atividade já encerrada." && $context['error_id'] === $id);

    UnexpectedError::report(new RuntimeException('falha'), ErrorCode::DispatchUnexpected);
    \Illuminate\Support\Facades\Log::shouldHaveReceived('log')->withArgs(fn ($level) => $level === 'error');
});

it('ids gerados no mesmo segundo não se repetem', function () {
    $ids = collect(range(1, 300))->map(fn () => \App\Support\Errors\ErrorRef::make(ErrorCode::DispatchRule));

    expect($ids->unique()->count())->toBe(300);
});
