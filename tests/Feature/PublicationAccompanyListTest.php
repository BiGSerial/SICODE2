<?php

use App\Models\{Note, Production, WorkReport};
use App\Services\Accompany\PublicationAccompanyRowPresenter;
use App\Support\Ops\RowState;
use Carbon\Carbon;

// Acompanhamento de Publicação no padrão de listas operacionais: docs/PADRAO_LISTAS_OPERACIONAIS.md.

beforeEach(fn () => Carbon::setTestNow('2026-10-31 10:00:00'));

afterEach(fn () => Carbon::setTestNow());

function publicationProduction(array $production = [], array $note = [], ?WorkReport $work = null): Production
{
    $p            = new Production($production + ['status' => 2, 'priority' => false]);
    $p->block     = $production['block'] ?? false;
    $p->completed = false;
    $p->att_at    = now()->subDays(3);

    $n = new Note($note + ['note' => '4001922955', 'lexp' => 'VITORIA', 'material' => 'LN INSTALACAO', 'type_note' => 1, 'dt_vencimento' => now()->addDays(20)->toDateString()]);
    $n->setRelation('WorkForm', $work);
    $n->setRelation('RamalForm', null);
    $n->setRelation('Files', collect());
    $p->setRelation('Note', $n);

    return $p;
}

it('a view da Publicação segue o padrão: sem CSS/JS inline, sem filtro legado, sem cor em style', function () {
    foreach (['main', 'table'] as $name) {
        $view = file_get_contents(resource_path("views/livewire/services/publication/accompany/{$name}.blade.php"));

        expect($view)->not->toContain('<style')->not->toContain('<script')->not->toContain('components.filter.filter')
            ->not->toContain('user-activity')->not->toContain('x-show-loading')->not->toContain('.bounce')
            ->not->toMatch('/\btext-bg-|\btable-(primary|danger|warning|success)\b/')
            ->not->toMatch('/style="[^"]*(color|cursor|background|z-index|animation)/')
            ->not->toMatch('/#[0-9a-fA-F]{3,6}\b/');
    }

    expect(file_get_contents(resource_path('views/livewire/services/publication/accompany/main.blade.php')))
        ->toContain('closure-dash my-panel ops-list')->toContain('wire:model.live.debounce.500ms="search"')->toContain('<x-ops.filters');
});

it('o componente da Publicação não usa $_SESSION nem Storage direto', function () {
    $php = file_get_contents(app_path('Http/Livewire/Services/Publication/Accompany/Main.php'));

    expect($php)->toContain('use WithListFilters;')->not->toContain("\$_SESSION['filter']")->not->toContain('Storage::');
});

it('linha livre fica branca; bloqueada é azul; informe em revisão é vermelho', function () {
    $presenter = new PublicationAccompanyRowPresenter();

    expect($presenter->present(publicationProduction())['state'])->toBe(RowState::FREE)
        ->and($presenter->present(publicationProduction(['block' => true]))['state'])->toBe(RowState::ASSIGNED);

    $rejected = new WorkReport(['rejected' => true]);
    $rejected->setRelation('Orders', collect())->setRelation('Equipment', collect())->setRelation('Company', null);

    $row = $presenter->present(publicationProduction([], [], $rejected));

    expect($row['state'])->toBe(RowState::LATE)->and($row['reviewing'])->toBeTrue()->and($row['canAct'])->toBeFalse()
        ->and($row['statusLabel'])->toBe('Informe em revisão')->and($row['returnKind'])->toBeNull();
});

it('o vencimento vem da nota e a cor, de Deadline (vencido vermelho, até 15 dias âmbar, acima verde)', function () {
    $presenter = new PublicationAccompanyRowPresenter();
    $tone      = fn (int $days) => $presenter->present(publicationProduction([], ['dt_vencimento' => now()->addDays($days)->toDateString(), 'type_note' => 2]))['dueTone'];

    expect($tone(-2))->toBe('red')->and($tone(10))->toBe('amber')->and($tone(30))->toBe('green');
});

it('o botão do formulário muda com o status: Iniciar, Continuar (3) e Retomar (4)', function () {
    $presenter = new PublicationAccompanyRowPresenter();

    expect($presenter->present(publicationProduction(['status' => 2]))['actionLabel'])->toBe('Iniciar')
        ->and($presenter->present(publicationProduction(['status' => 3]))['actionLabel'])->toBe('Continuar')
        ->and($presenter->present(publicationProduction(['status' => 4]))['actionLabel'])->toBe('Retomar')
        ->and($presenter->present(publicationProduction(), [], true)['canAct'])->toBeFalse();   // formulário de espera aberto na sessão
});
