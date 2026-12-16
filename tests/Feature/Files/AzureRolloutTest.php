<?php

use App\Models\{EvidenceFile, File, User};
use App\Notifications\SystemNotification;
use App\Services\Files\{FileResponder, FileStorageService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\{Request, UploadedFile};
use Illuminate\Support\Facades\{Artisan, Notification, Storage, URL};

uses(RefreshDatabase::class);

/*
 * Implantação gradual do Azure Blob (docs/storage/IMPLANTACAO_AZURE_BLOB.md): configuração, isolamento ES × SP, fase só de
 * leitura, entrega com Range, aviso do certificado e diagnóstico. O que precisa de um Blob usa o Azurite (AZURE_TEST_ENDPOINT).
 */

function readOnlyBlob(): void
{
    config([
        'sicode.storage.disk_aliases'    => ['local' => 'azure_local', 'public' => 'azure_public'],
        'sicode.storage.local_fallback'  => true,
        'filesystems.disks.local.driver' => 'local',
    ]);

    foreach (['azure_local', 'azure_public', 'local', 'public'] as $disk) {
        Storage::fake($disk);
    }
    config(['filesystems.disks.azure_local.driver' => 'azure-blob', 'filesystems.disks.azure_local.read_only' => true]);
}

function azureEnv(array $env): array
{
    $old = [];

    foreach ($env as $name => $value) {
        $old[$name]  = $_ENV[$name] ?? null;
        $_ENV[$name] = $_SERVER[$name] = $value;
    }

    try {
        return require config_path('filesystems.php');
    } finally {
        foreach ($old as $name => $value) {
            if ($value === null) {
                unset($_ENV[$name], $_SERVER[$name]);
            } else {
                $_ENV[$name] = $_SERVER[$name] = $value;
            }
        }
    }
}

it('aceita os nomes curtos das variáveis e mantém os antigos; nada muda sem configurar', function () {
    $short = azureEnv(['AZURE_STORAGE_AUTH_METHOD' => 'certificate', 'AZURE_STORAGE_AUTH_MODE' => 'shared_key', 'AZURE_CERT_PATH' => '/etc/x.crt', 'AZURE_KEY_PATH' => '/etc/x.key', 'AZURE_TOKEN_REFRESH_MARGIN' => '120'])['disks']['azure'];
    $long  = azureEnv(['AZURE_STORAGE_AUTH_MODE' => 'service_principal_certificate', 'AZURE_CLIENT_CERTIFICATE_PATH' => '/etc/y.crt'])['disks']['azure'];
    $none  = azureEnv(['AZURE_STORAGE_AUTH_METHOD' => '', 'AZURE_TOKEN_REFRESH_MARGIN' => '', 'AZURE_STORAGE_TIMEOUT' => ''])['disks']['azure'];

    expect([$short['auth_mode'], $short['client_certificate_path'], $short['client_private_key_path'], $short['token_refresh_before']])->toBe(['certificate', '/etc/x.crt', '/etc/x.key', 120])
        ->and([$long['auth_mode'], $long['client_certificate_path']])->toBe(['service_principal_certificate', '/etc/y.crt'])
        ->and([$none['token_refresh_before'], $none['timeout'], $none['connect_timeout'], $none['read_only'], $none['throw']])->toBe([300, 60, 10, false, true])
        ->and(config('filesystems.default'))->toBe('local');
});

it('a configuração sobrevive ao config:cache (só escalares e arrays)', function () {
    $disks = config('filesystems.disks');

    expect(eval('return ' . var_export($disks, true) . ';'))->toBe($disks);
});

it('a instância de uma região não abre o container da outra', function (string $state, string $container, bool $allowed) {
    config(['sicode.storage.state' => $state, 'filesystems.disks.azure' => array_merge(config('filesystems.disks.azure'), [
        'auth_mode' => 'shared_key', 'account' => 'conta', 'key' => base64_encode('k'), 'container' => $container, 'endpoint' => '',
    ])]);
    Storage::forgetDisk('azure');

    if ($allowed) {
        expect(Storage::disk('azure')->getAdapter()->client()->container())->toBe($container);
    } else {
        expect(fn () => Storage::disk('azure'))->toThrow(InvalidArgumentException::class, 'outra região');
    }
})->with([['sp', 'sicode-sp', true], ['es', 'sicode-es', true], ['sp', 'sicode-es', false], ['es', 'sicode-sp', false]]);

it('somente leitura: documento antigo vem do Blob e upload novo fica no servidor', function () {
    readOnlyBlob();
    Storage::disk('azure_local')->put('sp/arquivos/antigo.pdf', 'do-blob');
    $storage = app(FileStorageService::class);

    expect($storage->get(new File(['path' => 'sp/arquivos/antigo.pdf', 'disk' => 'local'])))->toBe('do-blob');

    $new = $storage->putUploadedAs(UploadedFile::fake()->createWithContent('n.pdf', 'novo'), 'sp/arquivos', 'novo.pdf', 'local');
    expect([$new['disk'], $new['path']])->toBe(['local', 'sp/arquivos/novo.pdf'])
        ->and($storage->get(new File($new)))->toBe('novo')
        ->and(Storage::disk('azure_local')->exists('sp/arquivos/novo.pdf'))->toBeFalse();

    // mesmo nome de um arquivo do Blob: ganha outro caminho, senão a leitura devolveria o antigo
    $same = $storage->putUploadedAs(UploadedFile::fake()->createWithContent('a.pdf', 'outro'), 'sp/arquivos', 'antigo.pdf', 'local');
    expect($same['path'])->toMatch('#^sp/arquivos/antigo-[0-9a-f]{8}\.pdf$#')
        ->and($storage->get(new File($same)))->toBe('outro');

    // apagar não toca no Blob
    expect($storage->delete(new File(['path' => 'sp/arquivos/antigo.pdf', 'disk' => 'local'])))->toBeTrue()
        ->and(Storage::disk('azure_local')->exists('sp/arquivos/antigo.pdf'))->toBeTrue();
});

it('somente leitura sem disco local disponível dá erro claro em vez de perder o upload', function () {
    readOnlyBlob();
    config(['sicode.storage.local_fallback' => false]);

    app(FileStorageService::class)->putUploadedAs(UploadedFile::fake()->create('n.pdf', 1), 'sp/arquivos', 'n.pdf', 'local');
})->throws(RuntimeException::class, 'AZURE_STORAGE_READ_ONLY');

it('entrega inteiro, por faixa e recusa faixa impossível', function (?string $range, int $status, string $body, ?string $contentRange) {
    Storage::fake('local');
    Storage::disk('local')->put('a.pdf', '0123456789');
    app()->instance('request', Request::create('/x', 'GET', server: $range ? ['HTTP_RANGE' => $range] : []));
    $response = FileResponder::make(Storage::disk('local'), 'a.pdf', 'Relatório "1".pdf');
    ob_start();
    $response->sendContent();

    expect(ob_get_clean())->toBe($body)
        ->and($response->getStatusCode())->toBe($status)
        ->and($response->headers->get('Content-Range'))->toBe($contentRange);
})->with([
    [null, 200, '0123456789', null],
    ['bytes=2-4', 206, '234', 'bytes 2-4/10'],
    ['bytes=7-', 206, '789', 'bytes 7-9/10'],
    ['bytes=-2', 206, '89', 'bytes 8-9/10'],
    ['bytes=5-999', 206, '56789', 'bytes 5-9/10'],
    ['bytes=50-', 416, '', 'bytes */10'],
    ['bytes=0-1,4-5', 200, '0123456789', null],
]);

it('SVG e HTML abertos direto não executam script; PDF continua normal', function () {
    Storage::fake('local');
    Storage::disk('local')->put('a.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>');
    Storage::disk('local')->put('a.pdf', '%PDF-1.4');

    expect(FileResponder::make(Storage::disk('local'), 'a.svg', 'a.svg', mime: 'image/svg+xml')->headers->get('Content-Security-Policy'))->toContain('sandbox')
        ->and(FileResponder::make(Storage::disk('local'), 'a.pdf', 'a.pdf')->headers->has('Content-Security-Policy'))->toBeFalse();
});

it('avisa o vencimento do certificado uma vez por marco', function () {
    Notification::fake();
    $admin = User::factory()->create(['superadm' => true]);
    User::factory()->create(['superadm' => false]);
    [$dir, $set] = [sys_get_temp_dir() . '/sicode-cert-' . bin2hex(random_bytes(4)), null];
    mkdir($dir, 0700);
    $set = function (int $days) use ($dir) {
        $key  = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'sicode-teste'], $key, ['digest_alg' => 'sha256']), null, $key, $days, ['digest_alg' => 'sha256']);
        openssl_x509_export_to_file($cert, "{$dir}/c.crt");
        openssl_pkey_export_to_file($key, "{$dir}/c.key");
        config(['filesystems.disks.azure.auth_mode' => 'certificate', 'filesystems.disks.azure.client_certificate_path' => "{$dir}/c.crt", 'filesystems.disks.azure.client_private_key_path' => "{$dir}/c.key"]);
    };

    $set(365);
    $this->artisan('sicode:azure-certificate-check')->assertSuccessful();
    Notification::assertNothingSent();

    $set(20);
    $this->artisan('sicode:azure-certificate-check')->assertSuccessful();
    $this->artisan('sicode:azure-certificate-check')->assertSuccessful();
    Notification::assertSentTimes(SystemNotification::class, 1);
    Notification::assertSentTo($admin, SystemNotification::class);

    $this->travel(14)->days(); // faltam ~6: marco de 7 dias
    $this->artisan('sicode:azure-certificate-check');
    Notification::assertSentTimes(SystemNotification::class, 2);

    $this->artisan('sicode:storage-probe', ['--certificate' => true])->expectsOutputToContain('sicode-teste')->assertSuccessful();

    $this->travelBack();
    $set(0);
    $this->artisan('sicode:azure-certificate-check')->assertFailed();
    Notification::assertSentTimes(SystemNotification::class, 3);

    config(['filesystems.disks.azure.auth_mode' => 'shared_key']);
    $this->artisan('sicode:azure-certificate-check')->assertSuccessful();
    array_map('unlink', glob("{$dir}/*"));
    rmdir($dir);
});

it('a URL do modo proxy só abre para quem a recebeu e a evidência exige login', function () {
    $evidence = EvidenceFile::query()->first();
    $this->get(URL::temporarySignedRoute('files.blob', now()->addMinute(), ['disk' => 'azure', 'path' => 'a.pdf']))->assertRedirect();
    $this->actingAs(User::factory()->create())
        ->get(URL::temporarySignedRoute('files.blob', now()->addMinute(), ['disk' => 'azure', 'path' => 'a.pdf', 'u' => 'de-outra-pessoa']))
        ->assertForbidden();
    expect($evidence)->toBeNull();
});

describe('diagnóstico contra o Azurite', function () {
    beforeEach(function () {
        $endpoint = env('AZURE_TEST_ENDPOINT');

        if (!$endpoint) {
            $this->markTestSkipped('Defina AZURE_TEST_ENDPOINT (Azurite).');
        }
        $this->root = 'run-' . bin2hex(random_bytes(4));
        $base       = array_merge(config('filesystems.disks.azure'), [
            'auth_mode' => 'shared_key', 'account' => 'devstoreaccount1', 'container' => 'sicode-test', 'endpoint' => $endpoint,
            'key'       => 'Eby8vdM02xNOcqFlqUwJPLlmEtlCDXJ1OUzFT50uSRZ6IFsuFq2UVErCz4I6tq/K1SZFPTOtr/KBHBeksoGMGw==',
        ]);
        config([
            'filesystems.disks.azure'        => ['prefix' => $this->root] + $base,
            'filesystems.disks.azure_local'  => ['prefix' => $this->root] + $base,
            'filesystems.disks.azure_public' => ['prefix' => $this->root . '/public'] + $base,
            'sicode.storage.disk_aliases'    => [],
        ]);
        Storage::forgetDisk(['azure', 'azure_local', 'azure_public']);
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('azure')->getAdapter()->client()->ensureContainer();
        $this->pdf   = "%PDF-1.4\n" . str_repeat('x', 5000);
        $this->probe = function (array $options): array {
            $exit = Artisan::call('sicode:storage-probe', $options);

            return [$exit, Artisan::output()];
        };
    });

    afterEach(function () {
        if (isset($this->root)) {
            Storage::disk('azure')->deleteDirectory('sp');
            Storage::disk('azure')->deleteDirectory('public');
        }
    });

    it('lê o arquivo migrado do Blob com os apelidos ainda desligados e compara com o original', function () {
        Storage::disk('azure_local')->put('sp/arquivos/Relatório 1.pdf', $this->pdf);
        Storage::disk('local')->put('sp/arquivos/Relatório 1.pdf', $this->pdf);

        [$exit, $out] = ($this->probe)(['--path' => 'sp/arquivos/Relatório 1.pdf']);
        expect($exit)->toBe(0)
            ->and($out)->toContain('lido do Azure', hash('sha256', $this->pdf), 'SHA-256 do original local: ok', 'tipo condiz com a extensão: ok', 'sicode-test/');

        // conteúdo diferente do original = falha, mesmo com o mesmo tamanho
        Storage::disk('local')->put('sp/arquivos/Relatório 1.pdf', str_replace('x', 'y', $this->pdf));
        [$exit, $out] = ($this->probe)(['--path' => 'sp/arquivos/Relatório 1.pdf']);
        expect($exit)->toBe(1)->and($out)->toContain('SHA-256 do original local: DIVERGE');
    });

    it('arquivo que só existe no servidor não conta como leitura do Azure', function () {
        Storage::disk('local')->put('sp/arquivos/so-local.pdf', $this->pdf);

        [$exit, $out] = ($this->probe)(['--path' => 'sp/arquivos/so-local.pdf']);
        expect($exit)->toBe(1)->and($out)->toContain('não está no Azure')->not->toContain('lido do Azure:')->not->toContain('SHA-256: ');
    });

    it('--verify confere os arquivos do banco por formato', function () {
        Storage::disk('azure_local')->put('sp/arquivos/a.pdf', $this->pdf);
        Storage::disk('azure_public')->put('fotos/b.jpg', "\xFF\xD8\xFF" . str_repeat('j', 50));

        $note = App\Models\Note::create(['note' => 'PROBE-1']);
        $user = User::factory()->create();

        foreach ([['sp/arquivos/a.pdf', 'local'], ['fotos/b.jpg', 'public']] as [$path, $disk]) {
            (new File())->forceFill(['note_id' => $note->id, 'user_id' => $user->id, 'path' => $path, 'disk' => $disk, 'file_name' => basename($path), 'ext' => pathinfo($path, PATHINFO_EXTENSION)])->saveQuietly();
        }
        [$exit, $out] = ($this->probe)(['--verify' => true]);
        expect($out)->toContain('2 arquivo(s) escolhidos', 'disco azure_local', 'disco azure_public', 'sem referência')->and($exit)->toBe(0);
    });

    it('o teste de escrita só roda quando pedido e não deixa nada para trás', function () {
        ($this->probe)(['--verify' => true]);
        expect(Storage::disk('azure')->allFiles())->toBe([]);

        [$exit, $out] = ($this->probe)(['--verify' => true, '--write-test' => true]);
        expect($out)->toContain('_sicode_storage_probe/', 'criação condicional recusa sobrescrever', 'apagado')
            ->and($exit)->toBe(0)
            ->and(Storage::disk('azure')->allFiles())->toBe([]);
    });

    it('entrega só a faixa pedida direto do Blob', function () {
        Storage::disk('azure')->put('sp/v.bin', '0123456789');
        app()->instance('request', Request::create('/x', 'GET', server: ['HTTP_RANGE' => 'bytes=3-5']));
        $response = FileResponder::make(Storage::disk('azure'), 'sp/v.bin', 'v.bin');
        ob_start();
        $response->sendContent();

        expect(ob_get_clean())->toBe('345')->and($response->getStatusCode())->toBe(206);
    });

    it('arquivo grande é copiado em blocos, sem carregar tudo na memória', function () {
        $source = tmpfile();
        $chunk  = random_bytes(1024 * 1024);

        for ($i = 0; $i < 48; $i++) {
            fwrite($source, $chunk);
        }
        rewind($source);
        $disk = Storage::disk('azure');
        memory_reset_peak_usage();
        $before = memory_get_usage();
        $disk->put('sp/grande.bin', $source);
        $copy = app(FileStorageService::class)->temporaryLocalCopy(new File(['path' => 'sp/grande.bin', 'disk' => 'azure']));

        expect(filesize($copy))->toBe(48 * 1024 * 1024)
            ->and(hash_file('sha256', $copy))->toBe(hash_file('sha256', stream_get_meta_data($source)['uri']))
            ->and(memory_get_peak_usage() - $before)->toBeLessThan(32 * 1024 * 1024);
        unlink($copy);
    });
});
