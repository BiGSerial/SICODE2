<?php

use App\Models\{File, Note, User};
use App\Notifications\SystemNotification;
use App\Services\Files\{FileStorageService, FileUploadService, PendingUploads, StorageOutage};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Cache, Notification, Storage};
use Tests\Unit\Files\FakeAzureBlob;

uses(RefreshDatabase::class);

// Azure fora na hora de salvar: o documento espera no servidor, abre normalmente e é enviado depois.
beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    Storage::fake(PendingUploads::DISK);
    config([
        'sicode.storage.disk_aliases'        => ['local' => 'azure_local', 'public' => 'azure_public'], 'sicode.storage.local_fallback' => false,
        'sicode.storage.files_disk_by_state' => ['sp' => 'azure', 'es' => 'azure'],
    ]);
    $this->azure = FakeAzureBlob::install(['read_only' => false]);
    $this->user  = User::factory()->create(['superadm' => true, 'admin' => true]);
    $this->actingAs($this->user);
    $this->down = function (array $fail = [503, 'ServerBusy']) {
        $this->azure->fail = $fail;
    };
    // Nova requisição (a queda vale só para a atual) e cache da queda vencido.
    $this->back = function () {
        $this->azure->fail = null;
        app()->forgetScopedInstances();
        StorageOutage::recovered();
    };
    $this->save = fn (string $body, string $name = 'croqui') => app(FileUploadService::class)->create(
        UploadedFile::fake()->createWithContent("{$name}.pdf", $body),
        Note::create(['note' => uniqid('4'), 'type_note' => 1]),
        'arquivos/PROJETO',
        $name,
        'pdf',
    );
    $this->blob = fn (File $file) => collect($this->azure->blobs)->first(fn ($b, $key) => str_ends_with($key, (string) $file->path))['body'] ?? null;
});

it('salva, abre e baixa com o Azure fora, e envia quando ele volta', function (array $fail) {
    ($this->down)($fail);
    $file    = ($this->save)('conteudo-1');
    $storage = app(FileStorageService::class);

    expect($file->fresh()->disk)->toBe('azure')->and($storage->get($file))->toBe('conteudo-1')
        ->and($storage->available($file))->toBeTrue()->and($this->azure->blobs)->toBe([]);
    $this->get(route('files.download', $file))->assertOk();

    ($this->back)();
    $this->artisan('sicode:storage-sync')->assertSuccessful();

    expect(($this->blob)($file))->toBe('conteudo-1')->and(app(PendingUploads::class)->all())->toBe([])
        ->and(app(FileStorageService::class)->location($file)[2])->toBe(FileStorageService::FROM_REMOTE)
        ->and(app(FileStorageService::class)->get($file))->toBe('conteudo-1');
})->with([
    'serviço fora'          => [[503, 'ServerBusy']],
    'container inexistente' => [[404, 'ContainerNotFound']],
    'sem permissão'         => [[403, 'AuthorizationFailure']],
]);

it('com o Azure normal nada passa pela espera', function () {
    $file = ($this->save)('direto');

    expect(($this->blob)($file))->toBe('direto')->and(app(PendingUploads::class)->all())->toBe([]);
});

it('Azure ainda fora: a sincronização mantém o arquivo e avisa depois de uma hora, uma vez', function () {
    Notification::fake();
    ($this->down)();
    ($this->save)('a', 'um');
    ($this->save)('b', 'dois');

    $this->artisan('sicode:storage-sync')->assertFailed();
    Notification::assertNothingSent();
    expect(app(PendingUploads::class)->all())->toHaveCount(2);

    foreach (app(PendingUploads::class)->all() as $item) {
        touch(Storage::disk(PendingUploads::DISK)->path($item['key']), time() - 7200);
    }
    $this->artisan('sicode:storage-sync')->assertFailed();
    $this->artisan('sicode:storage-sync')->assertFailed();
    Notification::assertSentToTimes($this->user, SystemNotification::class, 1);
});

it('substituir com o Azure fora mostra a versão nova e a envia depois', function () {
    $file = ($this->save)('versao-1');
    ($this->down)();

    app(FileUploadService::class)->replace($file, UploadedFile::fake()->createWithContent('croqui.pdf', 'versao-2'), 'arquivos/PROJETO', 'croqui', 'pdf')->save();
    expect(app(FileStorageService::class)->get($file))->toBe('versao-2');

    ($this->back)();
    expect(app(FileStorageService::class)->get($file))->toBe('versao-2');
    $this->artisan('sicode:storage-sync')->assertSuccessful();
    expect(($this->blob)($file))->toBe('versao-2');
});

it('versão nova salva com a antiga ainda na fila entra na fila, para a antiga não prevalecer', function () {
    ($this->down)();
    $file = ($this->save)('versao-1');
    ($this->back)();

    app(FileUploadService::class)->replace($file, UploadedFile::fake()->createWithContent('croqui.pdf', 'versao-2'), 'arquivos/PROJETO', 'croqui', 'pdf')->save();

    expect($this->azure->blobs)->toBe([])->and(app(FileStorageService::class)->get($file))->toBe('versao-2');
    $this->artisan('sicode:storage-sync')->assertSuccessful();
    expect(($this->blob)($file))->toBe('versao-2')->and(app(PendingUploads::class)->all())->toBe([]);
});

it('excluir o arquivo em espera tira da fila', function () {
    ($this->down)();
    $file = ($this->save)('x');

    expect(app(FileUploadService::class)->delete($file))->toBeTrue()->and(app(PendingUploads::class)->all())->toBe([]);
});

it('renomear em espera leva o nome novo para o Azure', function () {
    ($this->down)();
    $file = ($this->save)('x');
    app(FileUploadService::class)->renameStoredFile($file, 'croqui-final');

    ($this->back)();
    $this->artisan('sicode:storage-sync')->assertSuccessful();
    expect($file->fresh()->path)->toEndWith('croqui-final.pdf')->and(($this->blob)($file->fresh()))->toBe('x');
});

it('a queda de rede é lembrada por todos, para ninguém esperar o tempo limite a cada tela', function () {
    ($this->down)();
    ($this->save)('a', 'um');
    app()->forgetScopedInstances();
    $requests = count($this->azure->requests);

    ($this->save)('b', 'dois');
    expect($this->azure->requests)->toHaveCount($requests);
});

it('gravação pela metade nunca é enviada', function () {
    Storage::disk(PendingUploads::DISK)->put('azure/sp/a.pdf.abcd1234.sicode-part', 'meio');

    expect(app(PendingUploads::class)->all())->toBe([]);
});

it('somente leitura não envia nem perde o que está esperando', function () {
    ($this->down)();
    ($this->save)('x');
    ($this->back)();
    config(['filesystems.disks.azure.read_only' => true]);

    $before = $this->azure->writes();

    $this->artisan('sicode:storage-sync')->assertFailed();
    expect($this->azure->writes())->toBe($before)->and(app(PendingUploads::class)->all())->toHaveCount(1);
});

it('contingência desligada: o erro chega a quem está salvando', function () {
    config(['sicode.storage.contingency' => false]);
    ($this->down)();

    expect(fn () => ($this->save)('x'))->toThrow(League\Flysystem\UnableToWriteFile::class);
});
