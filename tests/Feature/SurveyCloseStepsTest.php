<?php

use App\Models\{SurveyNeCause, SurveyNeReason};
use App\Services\Closure\CloseSteps;
use App\Services\Survey\SurveyCloseSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function surveyValues(array $over = []): array
{
    return array_merge(['postes' => '3', 'doe' => 'NAO', 'ma' => 'NAO', 'conclusion' => 'EM CONTATO COM CLIENTE', 'ne' => 'NAO', 'info' => '', 'cadastro' => false], $over);
}

function labels(array $steps, string $state): array
{
    return collect($steps)->where('state', $state)->pluck('label')->values()->all();
}

it('points at the first pending required step and blocks closing', function () {
    $steps = app(SurveyCloseSteps::class)->build(surveyValues(['postes' => '', 'conclusion' => '']));

    expect(labels($steps, 'current'))->toBe(['Postes'])
        ->and(CloseSteps::canFinish($steps))->toBeFalse()
        ->and(CloseSteps::summary($steps)['label'])->toBe('Postes');
});

it('releases the closing step when every required one is done, files are only a reminder', function () {
    $steps = app(SurveyCloseSteps::class)->build(surveyValues());

    expect(CloseSteps::canFinish($steps))->toBeTrue()
        ->and(collect($steps)->last()['label'])->toBe('Encerrar')
        ->and(labels($steps, 'warning'))->toBe(['Arquivos']);
});

it('adds reason, cause and info steps only when NE is yes and the reason has causes', function () {
    $reason = SurveyNeReason::create(['name' => 'MOTIVO PASSOS', 'active' => true]);
    $cause  = SurveyNeCause::create(['survey_ne_reason_id' => $reason->id, 'name' => 'CAUSA PASSOS', 'active' => true]);
    $svc    = app(SurveyCloseSteps::class);

    $none = $svc->build(surveyValues(['ne' => 'SIM']));
    expect(labels($none, 'current'))->toBe(['Motivo do NE']);

    $noCause = $svc->build(surveyValues(['ne' => 'SIM', 'ne_reason_id' => $reason->id]));
    expect(labels($noCause, 'current'))->toBe(['Causa do NE']);

    $noInfo = $svc->build(surveyValues(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id]));
    expect(labels($noInfo, 'current'))->toBe(['Informações adicionais']);

    $full = $svc->build(surveyValues(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => 'cliente pediu']));
    expect(CloseSteps::canFinish($full))->toBeTrue();

    $plain = SurveyNeReason::create(['name' => 'SEM CAUSA PASSOS', 'active' => true]);
    expect(labels($svc->build(surveyValues(['ne' => 'SIM', 'ne_reason_id' => $plain->id])), 'current'))->toBe(['Informações adicionais']);
});

it('requires cadastro postes when cadastro is marked and warns on zero postes', function () {
    $steps = app(SurveyCloseSteps::class)->build(surveyValues(['cadastro' => true, 'postes' => '0']));

    expect(labels($steps, 'current'))->toBe(['Postes do cadastro'])
        ->and(labels($steps, 'warning'))->toContain('Postes zerado');
});

it('renders the next-step bar component', function () {
    $html = (string) $this->blade('<x-closure.next-step :summary="$s" :alerts="$a" />', [
        's' => ['icon' => 'ri-lightbulb-flash-line', 'iconClass' => 'is-warning', 'label' => 'Postes', 'message' => 'Informe a quantidade de postes.', 'ready' => false],
        'a' => [['icon' => 'ri-attachment-2', 'label' => 'Sem arquivos']],
    ]);

    expect($html)->toContain('next-step__icon is-warning')->and($html)->toContain('Próximo passo')->and($html)->toContain('Sem arquivos');
});

it('shows the bar in the survey closing form and blocks Encerrar until the required steps are done', function () {
    $user    = \App\Models\User::factory()->create();
    $company = \App\Models\Company::create(['name' => 'Empresa Barra', 'email' => 'barra@example.test']);
    $note    = \App\Models\Note::create(['note' => '400000' . random_int(1000, 9999), 'dt_status' => '2026-10-01 08:00:00', 'nstats' => 'NEW']);
    $service = \App\Models\Service::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'service' => 'Levantamento', 'folder' => 'levantamento']);
    $prod    = \App\Models\Production::create(['note_id' => $note->id, 'company_id' => $company->id, 'service_id' => $service->uuid, 'completed' => false, 'confirmed' => false, 'status' => 2, 'user_id' => $user->id]);

    $this->actingAs($user);

    \Livewire\Livewire::test(\App\Http\Livewire\Services\Levantamento\Forms\Analise::class)
        ->dispatch('open_analise_lev', ['productionId' => $prod->id, 'noteId' => $note->id])
        // Rodapé fixo do encerramento (<x-ops.finish-bar>): próximo passo pendente e quantos faltam.
        ->assertSee('Próximo passo')
        ->assertSee('Informar a quantidade de postes')
        ->assertSet('doe', 'NAO')
        ->assertSeeHtml('disabled')
        ->set('postes', '2')->set('ma', 'NAO')->set('conclusion', 'EM CONTATO COM CLIENTE')->set('ne', 'NAO')
        ->assertSee('Tudo pronto para encerrar');
});

it('keeps the closing sequence: postes, DOE, vegetation, conclusion, NE, reason, cause, info, close', function () {
    $reason = SurveyNeReason::create(['name' => 'MOTIVO ORDEM', 'active' => true]);
    $cause  = SurveyNeCause::create(['survey_ne_reason_id' => $reason->id, 'name' => 'CAUSA ORDEM', 'active' => true]);

    $steps = app(SurveyCloseSteps::class)->build(surveyValues(['ne' => 'SIM', 'ne_reason_id' => $reason->id, 'ne_cause_id' => $cause->id, 'info' => 'x']));

    expect(collect($steps)->where('required', true)->pluck('label')->all())->toBe([
        'Postes', 'Depende de órgão externo', 'Interferência em vegetação', 'Conclusão', 'Não executado (NE)', 'Motivo do NE', 'Causa do NE', 'Informações adicionais', 'Encerrar',
    ]);
});

it('renders catalog causes by name and SelectOptions by label in the standard select', function () {
    $reason = SurveyNeReason::create(['name' => 'MOTIVO SELECT', 'active' => true]);
    $cause  = SurveyNeCause::create(['survey_ne_reason_id' => $reason->id, 'name' => 'CAUSA SELECT', 'active' => true]);

    view()->share('errors', new \Illuminate\Support\ViewErrorBag());

    $html = (string) $this->blade(
        '<x-survey.select label="Causa" wire:model="ne_cause_id" :options="$causes" /><x-survey.select label="Depende" wire:model="doe" :options="$doe" />',
        ['causes' => collect([$cause]), 'doe' => \App\Helpers\SelectOptions::getSurveyDoe()]
    );

    expect($html)->toContain('<option value="' . $cause->id . '">CAUSA SELECT</option>')
        ->and($html)->not->toContain('MOTIVO SELECT')
        ->and($html)->toContain('<option value="NAO">NÃO</option>');
});
