<?php

use App\Http\Livewire\Files\Manager\CreateProdFiles;
use App\Http\Livewire\Partner\Show\ShowPartialInfo;
use App\Models\{Company, File, Note, Partial, Production, Service, User};
use App\Services\Files\FileStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

// Download sai com o nome do arquivo no sistema (file_name + extensão), nunca o caminho físico nem o nome original do upload.
// Anexo do fiscal ao encerrar a fiscalização de um Informe Parcial fica no parcial, e a tela do parcial separa empresa × fiscalização.

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('public');
    $this->company = Company::create(['name' => 'Cosampa', 'email' => uniqid('c') . '@example.com']);
    $this->user    = User::factory()->create(['company_id' => $this->company->id, 'superadm' => false, 'onlyparner' => false]);
    $this->actingAs($this->user);
    $this->note = Note::create(['note' => '17045822', 'type_note' => 1]);
});

function storedFile(array $attrs): File
{
    Storage::disk('public')->put($attrs['path'], 'conteudo');

    return File::create($attrs + ['note_id' => test()->note->id, 'user_id' => test()->user->id, 'disk' => 'public']);
}

it('baixa com o file_name e a extensão, não com o nome original nem o caminho', function () {
    $file = storedFile(['file_name' => 'ASBUILT_IPAR_17045822_F01-03_Rev0', 'ext' => 'pdf', 'original_name' => 'scan do celular.pdf', 'path' => 'sp/arquivos/a1b2c3.pdf']);

    $response = app(FileStorageService::class)->download($file, 'outro-nome.txt');

    expect($response->headers->get('content-disposition'))->toContain('ASBUILT_IPAR_17045822_F01-03_Rev0.pdf')
        ->not->toContain('scan do celular')
        ->not->toContain('a1b2c3')
        ->not->toContain('outro-nome');
});

it('não duplica a extensão nem deixa caracteres que quebram o nome no Windows', function () {
    $file = storedFile(['file_name' => 'ADS_IPARC_17045822/N001.xlsx', 'ext' => 'xlsx', 'path' => 'sp/arquivos/zz.xlsx']);

    expect(app(FileStorageService::class)->download($file)->headers->get('content-disposition'))->toContain('ADS_IPARC_17045822-N001.xlsx')
        ->and(FileStorageService::safeDownloadName('  '))->toBe('arquivo');
});

it('o anexo do fiscal ao encerrar a fiscalização do parcial fica ligado ao parcial', function () {
    $fiscal     = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $partial    = Partial::create(['note_id' => $this->note->id, 'company_id' => $this->company->id, 'allow' => true, 'deny' => false, 'supervision' => false, 'payment' => false]);
    $production = Production::create(['note_id' => $this->note->id, 'service_id' => $fiscal->uuid, 'company_id' => $this->company->id, 'user_id' => $this->user->id, 'partial' => true]);
    $partial->productions()->attach($production->id);
    $file = storedFile(['file_name' => 'FOTO_FISCAL_Rev0', 'ext' => 'jpg', 'path' => 'sp/arquivos/f1.jpg', 'service_id' => $fiscal->uuid]);

    $component             = new CreateProdFiles();
    $component->production = $production->fresh();
    (fn (File $f) => $this->associateFileToProduction($f))->call($component, $file);

    expect($partial->files()->pluck('files.id')->all())->toBe([$file->id]);
});

it('a tela do parcial separa os arquivos da empresa e os da fiscalização (inclusive os antigos, só na atividade)', function () {
    $fiscal     = Service::create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao']);
    $partial    = Partial::create(['note_id' => $this->note->id, 'company_id' => $this->company->id, 'allow' => true, 'deny' => false, 'supervision' => true, 'payment' => false]);
    $production = Production::create(['note_id' => $this->note->id, 'service_id' => $fiscal->uuid, 'company_id' => $this->company->id, 'user_id' => $this->user->id, 'partial' => true]);
    $partial->productions()->attach($production->id);

    $company = storedFile(['file_name' => 'ADS_IPARC_17045822_NETWORK_N001', 'ext' => 'xlsx', 'path' => 'sp/arquivos/e1.xlsx']);
    $linked  = storedFile(['file_name' => 'RELATORIO_FISCAL_Rev0', 'ext' => 'pdf', 'path' => 'sp/arquivos/f2.pdf', 'service_id' => $fiscal->uuid]);
    $old     = storedFile(['file_name' => 'FOTO_ANTIGA_Rev0', 'ext' => 'jpg', 'path' => 'sp/arquivos/f3.jpg', 'service_id' => $fiscal->uuid]);
    $other   = storedFile(['file_name' => 'OUTRA_NOTA', 'ext' => 'pdf', 'path' => 'sp/arquivos/x.pdf']);
    $partial->files()->attach([$company->id, $linked->id]);
    $production->morphFiles()->attach($old->id);

    // Abas no padrão dos modais de informe: visão geral primeiro; os arquivos de cada lado em sua aba, no <x-inform.files> (carrossel).
    $test = Livewire::test(ShowPartialInfo::class)->call('show_form', $partial->id)
        ->assertSet('tab', 'overview')
        ->assertSee('Arquivos da empresa')
        ->assertSee('Arquivos da fiscalização')
        ->assertDontSee('ADS_IPARC_17045822_NETWORK_N001.xlsx')
        ->call('setTab', 'company')
        ->assertSee('ADS_IPARC_17045822_NETWORK_N001.xlsx')
        ->assertDontSee('FOTO_ANTIGA_Rev0.jpg')
        ->call('setTab', 'fiscal')
        ->assertSee('FOTO_ANTIGA_Rev0.jpg')
        ->assertSee('data-inform-gallery=', false);

    $groups = $test->instance()->fileGroups();

    expect($groups['company']->pluck('id')->all())->toBe([$company->id])
        ->and($groups['fiscal']->pluck('id')->sort()->values()->all())->toBe(collect([$linked->id, $old->id])->sort()->values()->all());

    // Download só dos arquivos deste parcial.
    $test->call('downloadFile', $other->id)->assertForbidden();
});
