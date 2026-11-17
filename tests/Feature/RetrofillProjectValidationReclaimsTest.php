<?php

use App\Models\{Comment, Company, Note, Production, Reclaim, Service, User, ViabilityApproval};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

// Retrofill dos RIs "ANEXAR PDF" abertos sozinhos pela Validação de Projetos onde a etapa não existe (SP).

uses(RefreshDatabase::class);

beforeEach(fn () => Storage::fake('local'));

/** RI como o sicode:tacitToApproval abria: aprovação tácita, production de Desenho atribuída e o comentário do System Admin. */
function autoValidationReclaim(User $system, Service $desenho, Company $company, ?string $userComment = null): Reclaim
{
    $note       = Note::create(['note' => uniqid('4')]);
    $approval   = ViabilityApproval::create(['user_id' => $system->id, 'note_id' => $note->id, 'approved' => false, 'tacit' => true]);
    $production = Production::create([
        'note_id'   => $note->id, 'service_id' => $desenho->uuid, 'company_id' => $company->id, 'user_id' => $system->id,
        'completed' => false, 'status' => 2, 'd5' => true, 'dispatch_by' => $system->id, 'dispatch_at' => now(),
    ]);
    $reclaim = $approval->reclaims()->create(['service_id' => $desenho->uuid, 'note_id' => $note->id, 'production_id' => $production->id, 'category' => 'ANEXAR PDF']);
    $reclaim->Comments()->create(['user_id' => $system->id, 'message' => "Obra Retornada automáticamente da etapa de Validação de Projeto.\n >> System Admin <<"]);

    if ($userComment) {
        $reclaim->Comments()->create(['user_id' => User::factory()->create()->id, 'message' => $userComment]);
    }

    return $reclaim;
}

function validationRetrofillFixture(): array
{
    $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);

    return [User::factory()->create(['company_id' => $company->id]), Service::create(['service' => 'Desenho', 'folder' => 'desenho']), $company];
}

it('simula por padrão e, com --apply, remove o RI automático e a production de Desenho não iniciada', function () {
    config()->set('sicode.ruleset', 'sp');
    [$system, $desenho, $company] = validationRetrofillFixture();
    $auto                         = autoValidationReclaim($system, $desenho, $company);
    $touched                      = autoValidationReclaim($system, $desenho, $company, 'Já anexei o PDF, favor conferir');

    $this->artisan('sicode:retrofill-project-validation-ri')->expectsOutputToContain('A remover: 1')->assertSuccessful();
    expect(Reclaim::count())->toBe(2);

    $this->artisan('sicode:retrofill-project-validation-ri', ['--apply' => true])->expectsOutputToContain('Removidos: 1')->assertSuccessful();

    expect(Reclaim::find($auto->id))->toBeNull()
        ->and(Production::find($auto->production_id))->toBeNull()
        ->and(Comment::where('message', 'like', '%Retornada automáticamente%')->count())->toBe(1)   // só o do RI que ficou
        ->and(Reclaim::find($touched->id))->not->toBeNull()                                           // tem comentário de usuário
        ->and(ViabilityApproval::count())->toBe(2)                                                    // aprovação tácita fica
        ->and(Storage::disk('local')->files('retrofills'))->toHaveCount(2);
});

it('mantém o RI cuja production de Desenho já foi iniciada', function () {
    config()->set('sicode.ruleset', 'sp');
    [$system, $desenho, $company] = validationRetrofillFixture();
    $reclaim                      = autoValidationReclaim($system, $desenho, $company);
    Production::whereKey($reclaim->production_id)->update(['status' => 3]);

    $this->artisan('sicode:retrofill-project-validation-ri', ['--apply' => true])->expectsOutputToContain('Removidos: 0')->assertSuccessful();

    expect(Reclaim::find($reclaim->id))->not->toBeNull();
});

it('não roda onde a etapa está ligada, a não ser com --force', function () {
    config()->set('sicode.ruleset', 'es');

    $this->artisan('sicode:retrofill-project-validation-ri')->assertFailed();
    $this->artisan('sicode:retrofill-project-validation-ri', ['--force' => true])->assertSuccessful();
});
