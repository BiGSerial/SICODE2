<?php

use App\Http\Livewire\Files\Manager\Filesmanager;
use App\Models\{File, Note, User};
use App\Services\Files\{EntityImageService, FileStorageService, StorageOutage};
use App\Support\Errors\ErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Unit\Files\FakeAzureBlob;

uses(RefreshDatabase::class);

// Azure fora do ar, container inexistente ou credencial errada: a página abre e o usuário vê o código do erro, nunca a tela crua de 500.
beforeEach(function () {
    config(['sicode.storage.disk_aliases' => ['local' => 'azure_local', 'public' => 'azure_public'], 'sicode.storage.local_fallback' => false]);
    $this->azure       = FakeAzureBlob::install(['read_only' => false]);
    $this->azure->fail = [404, 'ContainerNotFound'];
    $this->note        = Note::create(['note' => uniqid('4'), 'type_note' => 1]);
    $this->user        = User::factory()->create(['superadm' => true, 'admin' => true, 'avatar' => 'sp/avatars/foto.png']);
});

it('a foto do usuário cai para a imagem padrão e não derruba a página', function () {
    expect(app(EntityImageService::class)->url('sp/avatars/foto.png'))->toBeNull()
        ->and($this->user->avatar_url)->toContain('dicebear');
});

it('depois da primeira falha, a mesma página não consulta o Azure de novo', function () {
    $storage = app(FileStorageService::class);

    expect($storage->available(new File(['path' => 'a.pdf', 'disk' => 'local'])))->toBeNull();
    $requests = count($this->azure->requests);

    expect($storage->available(new File(['path' => 'b.pdf', 'disk' => 'local'])))->toBeNull()
        ->and($this->azure->requests)->toHaveCount($requests);
});

it('arquivo que falta de verdade continua sendo "não existe", e quem grava ou confere recebe a exceção', function () {
    $file = new File(['path' => 'a.pdf', 'disk' => 'local']);

    expect(fn () => app(FileStorageService::class)->exists($file))->toThrow(League\Flysystem\UnableToCheckFileExistence::class);

    $this->azure->fail = null;
    expect(app(FileStorageService::class)->available($file))->toBeFalse();
});

it('o Gerenciador de arquivos abre e marca o arquivo como não verificado', function () {
    File::create(['note_id' => $this->note->id, 'user_id' => $this->user->id, 'file_name' => 'croqui', 'path' => 'sp/a.pdf', 'disk' => 'local', 'ext' => 'pdf', 'size' => 10]);

    Livewire::actingAs($this->user)->test(Filesmanager::class)->assertOk()
        ->assertSee('croqui')->assertSee('Não verificado')->assertDontSee('Nao localizado');
});

it('o download mostra a página com o código, sem expor container nem conta', function () {
    $file = File::create(['note_id' => $this->note->id, 'user_id' => $this->user->id, 'file_name' => 'croqui', 'path' => 'sp/a.pdf', 'disk' => 'local', 'ext' => 'pdf']);

    $this->actingAs($this->user)->get(route('files.download', $file))->assertStatus(503)
        ->assertSee('indisponível no momento')->assertSee(ErrorCode::StorageUnavailable->code() . '-')
        ->assertDontSee('sicode-sp')->assertDontSee('contateste');
});

it('ação do Livewire recebe o 503 em JSON, que vira o alerta padrão', function () {
    $file = File::create(['note_id' => $this->note->id, 'user_id' => $this->user->id, 'file_name' => 'croqui', 'path' => 'sp/a.pdf', 'disk' => 'local', 'ext' => 'pdf']);

    $this->actingAs($this->user)->get(route('files.download', $file), ['X-Livewire' => '1'])
        ->assertStatus(503)->assertJson(['storageError' => true]);
});

it('container de outra região ou inválido também é reconhecido como falha do armazenamento', function (string $container) {
    Illuminate\Support\Facades\Storage::forgetDisk(['azure', 'azure_local', 'azure_public']);
    config(['filesystems.disks.azure_local.container' => $container]);

    expect(app(FileStorageService::class)->available(new File(['path' => 'a.pdf', 'disk' => 'local'])))->toBeNull()
        ->and(app(StorageOutage::class)->isDown())->toBeTrue();
})->with(['sicode-es', '', 'Nome Inválido']);

it('erro que não é do armazenamento segue o caminho normal', function () {
    expect(StorageOutage::isStorageFailure(new RuntimeException('outro')))->toBeFalse();
});
