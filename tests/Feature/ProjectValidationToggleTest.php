<?php

use App\Http\Livewire\Config\System\AnalysisClosureRules;
use App\Models\{Note, Order, SystemSetting, User, ViabilityApproval};
use App\Services\HiringStatus\Rules\{ApprovalApprovedRule, HiringDirectlyNoNeedApproveRule, NoApprovalRule};
use App\Support\Menu\{EngineerNav, ResponsibleNav};
use App\Support\SicodeRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

// Etapa de Validação de Projetos liga/desliga por região: SP não tem a etapa (sem fila, sem aprovação tácita, sem RI automático) e a
// Contratação não depende da aprovação.

uses(RefreshDatabase::class);

function validationNote(array $attributes = []): Note
{
    $note = Note::create($attributes + ['note' => uniqid('4'), 'type_note' => 1, 'centerjob' => 'VIAB01', 'txpriority' => 'Programável']);
    Order::create(['note_id' => $note->id, 'ordem' => '17' . substr($note->note, -8), 'statusSist' => 'LIB']);

    return $note->load(['orders', 'viabilities']);
}

it('fica ligada por padrão e desligada em SP pelo config', function () {
    config()->set('sicode.ruleset', 'es');
    expect(SicodeRules::projectValidationEnabled())->toBeTrue();

    config()->set('sicode.ruleset', 'sp');
    expect(SicodeRules::projectValidationEnabled())->toBeFalse();
});

it('desligada, os comandos de aprovação tácita não criam aprovação nem RI', function () {
    config()->set('sicode.ruleset', 'sp');
    validationNote();

    $this->artisan('sicode:tacitToApproval')->expectsOutputToContain('Validação de Projetos desligada')->assertSuccessful();
    $this->artisan('sicode:tacitInApproval')->expectsOutputToContain('Validação de Projetos desligada')->assertSuccessful();

    expect(ViabilityApproval::count())->toBe(0);
});

it('desligada, a obra no escopo vai para a Contratação em vez de aguardar aprovação', function () {
    config()->set('sicode.ruleset', 'sp');
    $note = validationNote();

    expect(app(NoApprovalRule::class)->supports($note))->toBeFalse()
        ->and(app(HiringDirectlyNoNeedApproveRule::class)->supports($note))->toBeTrue()
        ->and(app(HiringDirectlyNoNeedApproveRule::class)->handle($note)['position'])->toBe('CONTRATANTE');

    config()->set('sicode.ruleset', 'es');
    expect(app(NoApprovalRule::class)->supports($note))->toBeTrue()
        ->and(app(HiringDirectlyNoNeedApproveRule::class)->supports($note))->toBeFalse();
});

it('desligada, aprovação antiga não define a posição da obra', function () {
    config()->set('sicode.ruleset', 'sp');
    $note = validationNote();
    ViabilityApproval::create(['note_id' => $note->id, 'user_id' => User::factory()->create()->id, 'approved' => true, 'tacit' => true, 'approved_at' => now()]);

    expect(app(ApprovalApprovedRule::class)->supports($note->load('approval')))->toBeFalse();
});

it('desligada, os menus do Responsável e da Engenharia não mostram a Validação de Projetos', function () {
    $hasValidation = fn (array $modules) => collect($modules)->flatMap(fn ($m) => $m['groups'] ?? [])->contains(fn ($g) => ($g['key'] ?? null) === 'validacao');

    config()->set('sicode.ruleset', 'es');
    expect($hasValidation(ResponsibleNav::modules()))->toBeTrue()->and($hasValidation(EngineerNav::modules()))->toBeTrue();

    config()->set('sicode.ruleset', 'sp');
    expect($hasValidation(ResponsibleNav::modules()))->toBeFalse()
        ->and($hasValidation(EngineerNav::modules()))->toBeFalse()
        ->and(collect(ResponsibleNav::topItems())->pluck('label'))->not->toContain('VALIDAÇÃO DE PROJETOS')
        ->and(collect(EngineerNav::topItems())->pluck('label'))->not->toContain('VALIDAÇÃO DE PROJETOS');
});

it('a tela de regras liga a etapa de volta para a região', function () {
    config()->set('sicode.ruleset', 'sp');
    $this->actingAs(User::factory()->create(['superadm' => true]));

    Livewire::test(AnalysisClosureRules::class)
        ->assertSet('ruleset', 'sp')
        ->assertSet('projectValidationEnabled', false)
        ->set('projectValidationEnabled', true)
        ->call('save');

    expect(SystemSetting::getValue('sicode.rules.sp.project_validation.enabled'))->toBe('true')
        ->and(SicodeRules::projectValidationEnabled())->toBeTrue();
});
