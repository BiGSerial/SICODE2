<?php

use App\Http\Livewire\Engineers\Actions\CheckPartial;
use App\Http\Livewire\Partner\Show\ShowPartialInfo;
use App\Models\{Company, EvidenceFile, File, Note, Partial, User};
use App\Services\Closure\ClosureWorkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function engineerEvidenceFixture(): array
{
    Storage::fake(config('filesystems.default'));
    Storage::fake('public');
    Storage::fake('local');

    foreach (array_keys(config('filesystems.disks')) as $disk) {
        Storage::fake($disk);
    }

    $company  = Company::create(['name' => 'Parceira Evid', 'email' => 'evid@example.test']);
    $engineer = User::factory()->create(['onlyparner' => false, 'engineer' => true, 'bypassprod' => false]);
    $partner  = User::factory()->create(['onlyparner' => true, 'company_id' => $company->id, 'bypassprod' => false, 'superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false]);
    $note     = Note::create(['note' => '40007' . random_int(10000, 99999)]);
    $partial  = Partial::create(['note_id' => $note->id, 'company_id' => $company->id, 'scope' => 'rede', 'value' => 10]);

    return [$engineer, $partner, $partial];
}

it('o engenheiro aprova o parcial com evidência: fica em evidence_files ligada ao parcial, fora da tabela files', function () {
    [$engineer, , $partial] = engineerEvidenceFixture();
    $this->actingAs($engineer);
    $filesBefore = File::count();

    Livewire::test(CheckPartial::class)
        ->call('show_form', $partial->id)
        ->set('engineer_feedback', 'Conferido em campo')
        ->set('evidenceUpload', [UploadedFile::fake()->create('vistoria.pdf', 100, 'application/pdf')])
        ->call('confirm_approved');

    $partial->refresh();
    expect($partial->allow)->toBeTruthy()
        ->and(File::count())->toBe($filesBefore)
        ->and($partial->engineerEvidences()->count())->toBe(1);

    $evidence = $partial->engineerEvidences()->first();
    expect($evidence->origin)->toBe(Partial::EVIDENCE_ENGINEER_DECISION)
        ->and($evidence->original_name)->toBe('vistoria.pdf')
        ->and((string) $evidence->user_id)->toBe((string) $engineer->id);
});

it('a rejeição também guarda a evidência e aprovar sem anexo continua valendo', function () {
    [$engineer, , $partial] = engineerEvidenceFixture();
    $this->actingAs($engineer);

    Livewire::test(CheckPartial::class)
        ->call('show_form', $partial->id)
        ->set('engineer_feedback', 'Fora do escopo')
        ->set('evidenceUpload', [UploadedFile::fake()->image('foto.jpg')])
        ->call('confirm_reject');

    expect($partial->refresh()->deny)->toBeTruthy()->and($partial->engineerEvidences()->count())->toBe(1);

    $other = Partial::create(['note_id' => $partial->note_id, 'company_id' => $partial->company_id, 'scope' => 'ligacao', 'value' => 5]);
    Livewire::test(CheckPartial::class)->call('show_form', $other->id)->set('engineer_feedback', 'Ok')->call('confirm_approved');

    expect($other->refresh()->allow)->toBeTruthy()->and($other->engineerEvidences()->count())->toBe(0);
});

it('só a EDP vê a evidência do engenheiro: a parceira não tem a aba nem baixa', function () {
    [$engineer, $partner, $partial] = engineerEvidenceFixture();
    $evidence                       = EvidenceFile::forceCreate([
        'evidenciable_type' => Partial::class, 'evidenciable_id' => $partial->id, 'user_id' => $engineer->id,
        'original_name'     => 'vistoria.pdf', 'stored_name' => 'x', 'disk' => 'local', 'path' => 'x.pdf', 'extension' => 'pdf',
        'size'              => 1, 'uploaded_at' => now(), 'origin' => Partial::EVIDENCE_ENGINEER_DECISION,
    ]);

    // EDP sem perfil de gerente/engenheiro/administrador também não vê.
    $plain   = User::factory()->create(['onlyparner' => false, 'superadm' => false, 'admin' => false, 'management' => false, 'engineer' => false]);
    $manager = User::factory()->create(['onlyparner' => false, 'superadm' => false, 'admin' => false, 'management' => true, 'engineer' => false]);
    expect(Partial::canSeeEngineerEvidence($plain))->toBeFalse()
        ->and(Partial::canSeeEngineerEvidence($manager))->toBeTrue();

    expect(app(ClosureWorkService::class)->canViewEvidenceOf($partial, $partner))->toBeFalse()
        ->and(app(ClosureWorkService::class)->canViewEvidenceOf($partial, $engineer))->toBeTrue();

    $this->actingAs($engineer);
    $internal = Livewire::test(ShowPartialInfo::class)->call('show_form', $partial->id);
    expect($internal->instance()->tabs())->toHaveKey('engineer')
        ->and($internal->instance()->fileGroups()['engineer']->pluck('id')->all())->toBe([$evidence->id]);

    $this->actingAs($partner);
    $outside       = new ShowPartialInfo();
    $outside->form = $partial;
    expect($outside->tabs())->not->toHaveKey('engineer')
        ->and($outside->fileGroups()['engineer'])->toHaveCount(0)
        ->and(fn () => $outside->downloadEvidence($evidence->id))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
