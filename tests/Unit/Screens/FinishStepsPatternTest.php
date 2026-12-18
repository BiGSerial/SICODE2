<?php

use App\Http\Livewire\Concerns\HasFinishSteps;
use App\Support\Tours\TourRegistry;

uses(Tests\TestCase::class);

// Encerramento com passo a passo (docs/PADRAO_TELAS.md §9.1): cada formulário que encerra atividade usa HasFinishSteps,
// mostra <x-ops.finish-steps> e o rodapé fixo <x-ops.finish-bar> (padrão da Pré-análise) e tem o tutorial-padrão do modal (TourRegistry::finishTour).
// Formulário novo de encerramento entra em App\Support\Finish\FinishForms.

$forms = App\Support\Finish\FinishForms::FORMS;

it('o formulário de encerramento segue o passo a passo', function (string $class, string $view, string $key) {
    expect(class_uses_recursive($class))->toContain(HasFinishSteps::class);

    // Passo a passo na ordem da tela: o formulário declara a ordem dos campos (de cima para baixo).
    expect((new ReflectionMethod($class, 'finishScreenOrder'))->getDeclaringClass()->getName())->toBe($class, "{$class} não declara finishScreenOrder()");

    $blade = file_get_contents(resource_path("views/{$view}.blade.php"));
    // Padrão da Pré-análise: conteúdo em .ops-finish-form, passo a passo no fim e rodapé fixo com o próximo passo e os botões.
    expect($blade)->toContain('<x-ops.finish-steps :steps="$this->finishSteps"')
        ->toMatch('/<x-ops\.finish-bar\b[^>]*:steps="\$this->finishSteps"/')
        ->toContain('ops-finish-form')
        ->not->toContain('<x-ops.finish-pending :steps="$this->finishSteps"')
        ->not->toContain('<style');

    $tour = app(TourRegistry::class)->find("modal-{$key}-encerrar");
    expect($tour)->not->toBeNull()->and($tour->modal)->toBe("{$key}-encerrar");

    $views     = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS));
    $modalAttr = false;

    foreach ($views as $file) {
        $content = str_ends_with($file->getFilename(), '.blade.php') ? file_get_contents($file->getPathname()) : '';

        // Literal, ou pelo mapa do modal compartilhado da lista de acompanhamento (accompany/note-list: perfil → chave).
        $mapped = str_contains($content, 'data-tour-modal="{{ $finishTour }}-encerrar"') && str_contains($content, "=> '{$key}'");

        if ($mapped || str_contains($content, "data-tour-modal=\"{$key}-encerrar\"") || str_contains($content, "tour=\"{$key}-encerrar\"")) {
            $modalAttr = true;

            break;
        }
    }
    expect($modalAttr)->toBeTrue("nenhum modal com data-tour-modal=\"{$key}-encerrar\"");
})->with(collect($forms)->map(fn ($v, $class) => [$class, $v[0], $v[1]])->values()->all());

it('a confirmação do servidor tem um ouvinte só, global (view nova não cola ouvinte de "alertar")', function () {
    expect(file_get_contents(resource_path('js/ops/alertar.js')))->toContain("addEventListener('alertar'");
});
