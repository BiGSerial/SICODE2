<?php

use App\Models\{File, User};
use App\Services\Files\Azure\AzureBlobAdapter;
use App\Services\Files\FileStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Http, URL};
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

/*
 * Azure Blob (docs/storage/AZURE_BLOB.md).
 * 1. Apelidos: com os arquivos migrados, `local`/`public` gravados no banco viram os discos do Blob no FileStorageService,
 *    e o fallback ainda acha no disco local o que não foi copiado. Sem rede (Storage::fake).
 * 2. Disco `azure-blob` de verdade contra o Azurite: só roda com AZURE_TEST_ENDPOINT (ex.: http://azurite:10000/devstoreaccount1).
 */

function aliasToBlob(bool $fallback = true): void
{
    config([
        'sicode.storage.disk_aliases'   => ['local' => 'azure_local', 'public' => 'azure_public'],
        'sicode.storage.local_fallback' => $fallback,
    ]);

    foreach (['azure_local', 'azure_public', 'local', 'public'] as $disk) {
        Storage::fake($disk);
    }
}

it('sem apelido, local e public continuam sendo os discos locais', function () {
    config(['sicode.storage.disk_aliases' => []]);
    $storage = app(FileStorageService::class);

    expect($storage->diskName(null))->toBe('local')
        ->and($storage->diskName('local'))->toBe('local')
        ->and($storage->diskName('public'))->toBe('public')
        ->and($storage->diskName('azure'))->toBe('azure');
});

it('com os arquivos no Blob, o disco local/public do banco é lido do Azure', function () {
    aliasToBlob(false);
    Storage::disk('azure_local')->put('es/arquivos/PROJETO/a.pdf', 'pdf-local');
    Storage::disk('azure_public')->put('protest_attachments/1/b.png', 'png-public');

    $storage = app(FileStorageService::class);
    $local   = new File(['path' => 'es/arquivos/PROJETO/a.pdf', 'disk' => 'local']);
    $legacy  = new File(['path' => 'protest_attachments/1/b.png', 'disk' => null]);
    $public  = new File(['path' => 'storage/protest_attachments/1/b.png', 'disk' => 'public']);

    expect($storage->exists($local))->toBeTrue()
        ->and($storage->resolvedDiskName($local))->toBe('azure_local')
        ->and($storage->get($local))->toBe('pdf-local')
        // disk null = legado: procura no local e no public (no Blob)
        ->and($storage->resolvedDiskName($legacy))->toBe('azure_public')
        // caminho com "storage/" na frente continua sendo achado
        ->and($storage->get($public))->toBe('png-public');
});

it('o que ainda não foi copiado para o Blob é achado no disco local enquanto o fallback estiver ligado', function () {
    aliasToBlob(true);
    Storage::disk('local')->put('es/arquivos/so-no-servidor.pdf', 'antigo');
    $file = new File(['path' => 'es/arquivos/so-no-servidor.pdf', 'disk' => 'local']);

    expect(app(FileStorageService::class)->resolvedDiskName($file))->toBe('local');

    config(['sicode.storage.local_fallback' => false]);

    expect(app(FileStorageService::class)->exists($file))->toBeFalse();
});

it('upload novo com o apelido ligado vai para o Blob e grava o disco real no registro', function () {
    aliasToBlob();
    $stored = app(FileStorageService::class)->putUploadedAs(UploadedFile::fake()->create('x.pdf', 3, 'application/pdf'), 'es/arquivos/T', 'x.pdf', 'local');

    expect($stored['disk'])->toBe('azure_local')
        ->and(Storage::disk('azure_local')->exists('es/arquivos/T/x.pdf'))->toBeTrue()
        ->and(Storage::disk('local')->exists('es/arquivos/T/x.pdf'))->toBeFalse();
});

it('com o fallback desligado e sem apelido, documento de negócio não vai para o disco local em silêncio', function () {
    config(['sicode.storage.disk_aliases' => [], 'sicode.storage.local_fallback' => false]);
    Storage::fake('local');
    Storage::disk('local')->put('sp/arquivos/a.pdf', 'local');

    $storage = app(FileStorageService::class);

    expect(fn () => $storage->exists(new File(['path' => 'sp/arquivos/a.pdf', 'disk' => 'local'])))->toThrow(RuntimeException::class, 'SICODE_STORAGE_LOCAL_FALLBACK=false')
        ->and(fn () => $storage->putUploadedAs(UploadedFile::fake()->create('x.pdf', 1), 'sp/arquivos', 'x.pdf', 'local'))->toThrow(RuntimeException::class)
        // disco remoto explícito continua valendo
        ->and($storage->diskName('azure'))->toBe('azure');
});

it('com o fallback desligado, o que só existe no disco local não é achado (vem do Blob ou não vem)', function () {
    aliasToBlob(false);
    Storage::disk('local')->put('sp/arquivos/so-local.pdf', 'local');
    Storage::disk('azure_local')->put('sp/arquivos/no-blob.pdf', 'blob');
    $storage = app(FileStorageService::class);

    expect($storage->exists(new File(['path' => 'sp/arquivos/so-local.pdf', 'disk' => 'local'])))->toBeFalse()
        ->and($storage->get(new File(['path' => 'sp/arquivos/no-blob.pdf', 'disk' => 'local'])))->toBe('blob');
});

describe('disco azure-blob contra o Azurite', function () {
    beforeEach(function () {
        $endpoint = env('AZURE_TEST_ENDPOINT');

        if (!$endpoint) {
            $this->markTestSkipped('Defina AZURE_TEST_ENDPOINT (Azurite) para rodar o disco Azure de verdade.');
        }

        config(['filesystems.disks.azure_test' => [
            'driver'    => 'azure-blob',
            'account'   => env('AZURE_TEST_ACCOUNT', 'devstoreaccount1'),
            'key'       => env('AZURE_TEST_KEY', 'Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw=='),
            'name'      => 'azure_test',
            'url_mode'  => 'sas',
            'container' => 'sicode-test',
            'endpoint'  => $endpoint,
            'prefix'    => 'run-' . bin2hex(random_bytes(4)),
        ]]);
        Storage::forgetDisk('azure_test');
        Storage::disk('azure_test')->getAdapter()->client()->ensureContainer();
        $this->disk = Storage::disk('azure_test');
    });

    afterEach(function () {
        if (isset($this->disk)) {
            $this->disk->deleteDirectory('');
        }
    });

    it('grava, lê, mede, lista, move e apaga com nomes com espaço e acento', function () {
        $disk = $this->disk;
        expect($disk->getAdapter())->toBeInstanceOf(AzureBlobAdapter::class);

        $disk->put('es/arquivos/Relatório final 01.pdf', '%PDF-1.4 conteúdo');
        $disk->put('es/arquivos/sub/foto.jpg', 'jpg');

        expect($disk->exists('es/arquivos/Relatório final 01.pdf'))->toBeTrue()
            ->and($disk->exists('es/arquivos/nao-existe.pdf'))->toBeFalse()
            ->and($disk->get('es/arquivos/Relatório final 01.pdf'))->toBe('%PDF-1.4 conteúdo')
            ->and($disk->size('es/arquivos/Relatório final 01.pdf'))->toBe(strlen('%PDF-1.4 conteúdo'))
            ->and($disk->mimeType('es/arquivos/Relatório final 01.pdf'))->toBe('application/pdf')
            ->and($disk->lastModified('es/arquivos/sub/foto.jpg'))->toBeGreaterThan(time() - 3600)
            ->and($disk->files('es/arquivos'))->toBe(['es/arquivos/Relatório final 01.pdf'])
            ->and($disk->allFiles('es'))->toHaveCount(2)
            ->and($disk->directories('es/arquivos'))->toBe(['es/arquivos/sub'])
            ->and($disk->directoryExists('es/arquivos/sub'))->toBeTrue();

        $disk->move('es/arquivos/sub/foto.jpg', 'es/arquivos/foto.jpg');
        expect($disk->exists('es/arquivos/sub/foto.jpg'))->toBeFalse()
            ->and($disk->get('es/arquivos/foto.jpg'))->toBe('jpg');

        $disk->delete('es/arquivos/foto.jpg');
        expect($disk->exists('es/arquivos/foto.jpg'))->toBeFalse();
    });

    it('download pelo Laravel sai com tipo, tamanho e nome', function () {
        $this->disk->put('a/b.pdf', 'abc');
        $response = $this->disk->download('a/b.pdf', 'Nome Bonito.pdf');

        ob_start();
        $response->sendContent();
        $body = ob_get_clean();

        expect($response->headers->get('Content-Type'))->toBe('application/pdf')
            ->and((int) $response->headers->get('Content-Length'))->toBe(3)
            ->and($response->headers->get('Content-Disposition'))->toContain('Nome Bonito.pdf')
            ->and($body)->toBe('abc');
    });

    it('a URL temporária (SAS) abre o arquivo e a URL sem assinatura não', function () {
        $this->disk->put('sas/arquivo.txt', 'segredo');
        $url = $this->disk->temporaryUrl('sas/arquivo.txt', now()->addMinutes(5), ['ResponseContentDisposition' => 'attachment; filename="x.txt"']);

        expect(Http::get($url)->body())->toBe('segredo')
            ->and(Http::get(strtok($url, '?'))->successful())->toBeFalse()
            ->and($this->disk->url('sas/arquivo.txt'))->toContain('sig=');
    });

    it('modo proxy: a URL é uma rota assinada do SICODE que só abre para usuário logado', function () {
        config(['filesystems.disks.azure_test.url_mode' => 'proxy']);
        Storage::forgetDisk('azure_test');
        $disk = Storage::disk('azure_test');
        $disk->put('sp/arquivos/Relatório 1.pdf', '%PDF proxy');

        $user = User::factory()->create();
        $this->actingAs($user);
        $url = $disk->temporaryUrl('sp/arquivos/Relatório 1.pdf', now()->addMinutes(5), ['ResponseContentDisposition' => 'attachment; filename="Relatorio.pdf"']);
        expect($url)->toContain('/files/blob/azure_test/')->toContain('signature=')->not->toContain('blob.core')->not->toContain('sig=');

        auth()->logout();
        $this->get($url)->assertRedirect(); // sem login: vai para o login
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden(); // repassada a outra pessoa

        $this->actingAs($user)->get($url)
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename=Relatorio.pdf')
            ->assertStreamedContent('%PDF proxy');

        // sem assinatura, com assinatura adulterada e com disco que não é do Blob: recusado
        $this->actingAs($user)->get(strtok($url, '?'))->assertForbidden();
        $this->actingAs($user)->get(str_replace('Relat', 'Outro', $url))->assertForbidden();
        $this->actingAs($user)->get(URL::temporarySignedRoute('files.blob', now()->addMinute(), ['disk' => 'local', 'path' => '.env']))->assertNotFound();
        $this->actingAs($user)->get(URL::temporarySignedRoute('files.blob', now()->addMinute(), ['disk' => 'azure_test', 'path' => 'nao/existe.pdf', 'u' => \App\Providers\AzureBlobStorageServiceProvider::userMark($user->id)]))->assertNotFound();
    });
});
