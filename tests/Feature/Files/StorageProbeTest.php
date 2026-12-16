<?php

use App\Models\{EvidenceFile, File, Note, User};
use App\Models\Files\FileDerivative;
use App\Services\Files\Azure\Auth\{BearerTokenAuth, ClientCertificateCredential};
use App\Services\Files\Azure\{AzureBlobException, AzureFailure, AzureFileVerifier, MigratedPath};
use App\Services\Files\{EvidenceFileService, FileStorageService, FileThumbnailService, FileUploadService, StorageConfigurationException};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Artisan, Cache, DB, Storage};
use Tests\Unit\Files\FakeAzureBlob;

uses(RefreshDatabase::class);

/*
 * Homologação do SP (docs/storage/AZURE_BLOB.md): o `sicode:storage-probe` inteiro e as quatro fases, com o cliente e o
 * adaptador reais sobre um Azure em memória (FakeAzureBlob). Roda sempre, sem Azurite.
 */

const PROBE_PDF = "%PDF-1.4\nconteudo de teste";

/** Fase da migração, como no `.env`. */
function storagePhase(int $phase): void
{
    $azure = $phase >= 3 ? 'azure' : 'local';
    config([
        'sicode.storage.disk_aliases'           => $phase === 1 ? [] : ['local' => 'azure_local', 'public' => 'azure_public'],
        'sicode.storage.local_fallback'         => $phase !== 4,
        'sicode.storage.files_disk_by_state'    => ['es' => $azure, 'sp' => $azure],
        'sicode.storage.evidence_disk_by_state' => ['es' => $azure, 'sp' => $azure],
    ]);
}

function fileRecord(string $path, ?string $disk = 'local', array $extra = []): File
{
    $note = Note::firstOrCreate(['note' => 'PROBE-1']);
    $file = (new File())->forceFill($extra + [
        'note_id'   => $note->id, 'user_id' => (User::first() ?? User::factory()->create())->id, 'path' => $path, 'disk' => $disk,
        'file_name' => pathinfo($path, PATHINFO_FILENAME), 'ext' => pathinfo($path, PATHINFO_EXTENSION),
    ]);
    $file->saveQuietly();

    return $file;
}

function probe(array $options = []): array
{
    $exit = Artisan::call('sicode:storage-probe', $options);

    return [$exit, Artisan::output()];
}

/** Valor de uma linha do resumo final. */
function metric(string $output, string $label): ?int
{
    return preg_match('/\|\s*' . preg_quote($label, '/') . '\s*\|\s*(\d+)/u', $output, $m) === 1 ? (int) $m[1] : null;
}

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('public');
    $this->azure = FakeAzureBlob::install();
    storagePhase(1);
});

it('todas as classes do módulo resolvem os tipos que declaram (regressão do AzureBlobAdapter sem import)', function () {
    $missing = [];

    foreach (['app/Console/Commands/Files', 'app/Services/Files'] as $folder) {
        foreach (Illuminate\Support\Facades\File::allFiles(base_path($folder)) as $file) {
            $class = 'App\\' . str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen(app_path()) + 1));

            foreach ((new ReflectionClass($class))->getMethods() as $method) {
                $types = array_map(fn ($p) => $p->getType(), $method->getParameters());

                foreach ([...$types, $method->getReturnType()] as $type) {
                    foreach ($type instanceof ReflectionNamedType ? [$type] : ($type?->getTypes() ?? []) as $named) {
                        if (!$named->isBuiltin() && !in_array($named->getName(), ['self', 'static'], true) && !class_exists($named->getName()) && !interface_exists($named->getName())) {
                            $missing[] = "{$class}::{$method->getName()}: {$named->getName()}";
                        }
                    }
                }
            }
        }
    }
    expect($missing)->toBe([]);
});

it('--discover roda até o fim com os apelidos desligados, gera a URL proxy e confere o conteúdo servido', function () {
    $this->azure->put('arquivos/a.pdf', PROBE_PDF);
    Storage::disk('local')->put('arquivos/a.pdf', PROBE_PDF);
    fileRecord('arquivos/a.pdf');
    $before = [config('sicode.storage'), config('filesystems.disks'), DB::table('files')->get()->all()];

    [$exit, $out] = probe(['--discover' => true]);

    expect($exit)->toBe(0)
        ->and($out)->toContain('fase: 1', 'files: 1 selecionados · 1 verificados no Azure · 1 encontrados', 'rota autenticada do SICODE (modo proxy, sem SAS)', 'signature=***', 'com Range (206)', 'só se conferem no navegador')
        ->and($this->azure->writes())->toBe([])
        ->and([config('sicode.storage'), config('filesystems.disks'), DB::table('files')->get()->all()])->toEqual($before);
});

it('acha cada tipo de caminho na pasta certa do container, sem inventar sp/ nem repetir pasta', function (string $path, ?string $disk, string $key) {
    $this->azure->put($key, PROBE_PDF);
    $location = app(AzureFileVerifier::class)->locate($disk, $path);

    expect($location['key'])->toBe($key);
    storagePhase(4);
    expect(app(FileStorageService::class)->get(new File(['path' => $path, 'disk' => $disk])))->toBe(PROBE_PDF);

    foreach ($this->azure->requests as $request) {
        expect($request)->not->toContain('public/public/')->not->toContain('sp/sp/');
    }
})->with([
    'local, acervo antigo'         => ['arquivos/PROJETO/a.pdf', 'local', 'arquivos/PROJETO/a.pdf'],
    'local, com sp/'               => ['sp/arquivos/PROJETO/a.pdf', 'local', 'sp/arquivos/PROJETO/a.pdf'],
    'direto na raiz'               => ['solto.pdf', 'local', 'solto.pdf'],
    'downloads'                    => ['downloads/a.zip', 'local', 'downloads/a.zip'],
    'miniatura'                    => ['thumbnails/files/1/a.webp', 'local', 'thumbnails/files/1/a.webp'],
    'evidência no disco public'    => ['evidences/1/a.png', 'public', 'public/evidences/1/a.png'],
    'anexo de reclamação'          => ['protest_attachments/1/a.png', 'public', 'public/protest_attachments/1/a.png'],
    'public, com sp/'              => ['sp/evidences/a.png', 'public', 'public/sp/evidences/a.png'],
    'jurídico, disco vazio'        => ['legal/demands/1/a.pdf', null, 'public/legal/demands/1/a.pdf'],
    'public/ já no caminho'        => ['public/fotos/a.png', 'public', 'public/fotos/a.png'],
    'public/ no disco local'       => ['public/fotos/a.png', 'local', 'public/fotos/a.png'],
    'storage/ na frente'           => ['storage/fotos/a.png', 'public', 'public/fotos/a.png'],
    'gravado no Azure pelo SICODE' => ['sp/arquivos/n.pdf', 'azure', 'sp/arquivos/n.pdf'],
]);

it('prefixo de disco igual à pasta do caminho não é duplicado e o diagnóstico acusa', function () {
    config(['filesystems.disks.azure_local.prefix' => 'sp']);
    expect(MigratedPath::withoutPrefix('azure_local', 'sp/arquivos/a.pdf'))->toBe('arquivos/a.pdf')
        ->and(MigratedPath::withoutPrefix('azure_local', 'spx/a.pdf'))->toBe('spx/a.pdf')
        ->and(probe(['--auth' => true])[1])->toContain('formaria sp/sp/');
});

it('fallback desligado sem apelidos: o Azure é verificado e o bloqueio aparece à parte, agrupado', function () {
    config(['sicode.storage.local_fallback' => false]);

    foreach (range(1, 8) as $i) {
        $this->azure->put("arquivos/{$i}.pdf", PROBE_PDF);
        fileRecord("arquivos/{$i}.pdf");
    }
    [$exit, $out] = probe(['--discover' => true]);

    expect($exit)->toBe(1)
        ->and($out)->toContain('se recusa a abrir e a salvar documentos', '8 selecionados · 8 verificados no Azure · 8 encontrados', 'erro de configuração (8×)', 'exemplos: files#')
        ->and(substr_count($out, 'Armazenamento local desativado'))->toBe(1)
        ->and(metric($out, 'Erros de configuração'))->toBe(0);

    // só o Azure: a configuração da aplicação vira aviso e não reprova
    [$exit, $out] = probe(['--discover' => true, '--azure-only' => true]);
    expect($exit)->toBe(0)->and($out)->toContain('se recusa a abrir')->not->toContain('De onde o SICODE abre hoje');
});

it('separa ausente no Azure, só no servidor e em lugar nenhum', function () {
    $this->azure->put('arquivos/a.pdf', PROBE_PDF);
    Storage::disk('local')->put('arquivos/b.pdf', PROBE_PDF);
    array_map(fileRecord(...), ['arquivos/a.pdf', 'arquivos/b.pdf']);

    [$exit, $out] = probe(['--azure-only' => true]);
    expect($exit)->toBe(0) // ausente que segue no servidor é aviso
        ->and([metric($out, 'Registros selecionados'), metric($out, 'Encontrados no Azure'), metric($out, 'dos ausentes: só no servidor'), metric($out, 'dos ausentes: em lugar nenhum')])->toBe([2, 1, 1, 0]);

    fileRecord('arquivos/sumiu.pdf');
    [$exit, $out] = probe(['--azure-only' => true]);
    expect($exit)->toBe(1)->and(metric($out, 'dos ausentes: em lugar nenhum'))->toBe(1);
});

it('nenhum encontrado nunca aparece como sucesso, e o --discover mostra a pasta certa', function () {
    $this->azure->put('app/arquivos/a.pdf', PROBE_PDF);
    Storage::disk('local')->put('arquivos/a.pdf', PROBE_PDF);
    fileRecord('arquivos/a.pdf');

    [$exit, $out] = probe(['--discover' => true, '--azure-only' => true]);
    expect($exit)->toBe(1)->and($out)->toContain('✗ files: 1 selecionados', 'AZURE_STORAGE_LOCAL_PREFIX=app');
});

it('erro do Azure nunca vira arquivo ausente; falha geral interrompe e conta os não verificados', function (int $status, string $code, string $kind) {
    $this->azure->fail = [$status, $code];
    array_map(fn ($i) => fileRecord("arquivos/{$i}.pdf"), range(1, 10));

    [$exit, $out] = probe(['--azure-only' => true]);
    expect($exit)->toBe(1)
        ->and([metric($out, 'Verificados no Azure'), metric($out, 'Ausentes no Azure'), metric($out, 'Não verificados'), metric($out, "Erros de {$kind}")])->toBe([0, 0, 10, 3])
        ->and($out)->toContain("erro de {$kind} (3×)", '✗ files: 10 selecionados');
})->with([
    [401, 'InvalidAuthenticationInfo', 'autenticação'],
    [403, 'AuthenticationFailed', 'autenticação'],
    [403, 'AuthorizationPermissionMismatch', 'autorização'],
    [503, 'ServerBusy', 'comunicação'],
]);

it('container inexistente é configuração inválida (saída 2) e caminho impossível é erro de caminho', function () {
    fileRecord('../fora.pdf');
    $this->azure->put('arquivos/a.pdf', PROBE_PDF);
    fileRecord('arquivos/a.pdf');
    $out = probe(['--azure-only' => true])[1];
    expect([metric($out, 'Erros de caminho'), metric($out, 'Verificados no Azure'), metric($out, 'Ausentes no Azure')])->toBe([1, 1, 0]);

    $this->azure->fail = [404, 'ContainerNotFound'];
    expect(probe(['--azure-only' => true])[0])->toBe(2)
        ->and(AzureFailure::describe(new AzureBlobException('x', 404, 'ContainerNotFound'))[0])->toBe(AzureFailure::CONFIGURATION);
});

it('--verify só chama de íntegro o que bateu o SHA-256, e respeita a amostra', function () {
    $other = str_replace('teste', 'xxxxx', PROBE_PDF);

    foreach (['servidor', 'banco', 'nada', 'divergente'] as $name) {
        $this->azure->put("arquivos/{$name}.pdf", PROBE_PDF);
    }
    Storage::disk('local')->put('arquivos/servidor.pdf', PROBE_PDF);
    Storage::disk('local')->put('arquivos/divergente.pdf', $other);
    touch(Storage::disk('local')->path('arquivos/divergente.pdf'), time() + 60);
    fileRecord('arquivos/servidor.pdf');
    fileRecord('arquivos/banco.pdf', 'local', ['sha256' => hash('sha256', PROBE_PDF)]);
    fileRecord('arquivos/nada.pdf');
    fileRecord('arquivos/divergente.pdf');

    [$exit, $out] = probe(['--verify' => true, '--sample' => 100, '--per-type' => 10]);
    expect($exit)->toBe(1)
        ->and([metric($out, 'Íntegros (SHA-256 confere)'), metric($out, 'Sem referência para comparar'), metric($out, 'Com divergência')])->toBe([2, 1, 1])
        ->and($out)->toContain('origem: Azure, sicode-sp/arquivos/servidor.pdf (disco azure_local, prefixo (raiz))', 'tipo pelo conteúdo: application/pdf', 'alterado depois da cópia para o Azure')
        ->and($this->azure->writes())->toBe([]);

    $out = probe(['--verify' => true, '--sample' => 2, '--per-type' => 10])[1];
    expect(metric($out, 'Registros selecionados'))->toBe(2);

    // poucos por formato: entra o mais antigo, não só os mais novos
    expect(probe(['--verify' => true, '--per-type' => 1])[1])->toContain('arquivos/servidor.pdf')->not->toContain('arquivos/divergente.pdf');
});

it('a verificação direta não aceita o arquivo do servidor no lugar do Azure', function () {
    storagePhase(2);
    Storage::disk('local')->put('arquivos/a.pdf', PROBE_PDF);
    fileRecord('arquivos/a.pdf', 'local', ['sha256' => hash('sha256', PROBE_PDF)]);

    [$exit, $out] = probe(['--verify' => true]);
    expect($exit)->toBe(1)->and($out)->toContain('não está no Azure', 'existe no servidor, disco local')
        ->and([metric($out, 'Conteúdo lido do Azure'), metric($out, 'Íntegros (SHA-256 confere)')])->toBe([0, 0]);
});

it('--simulate-aliases mostra a leitura híbrida sem ligar os apelidos', function () {
    $old = time() - 3600;
    $this->azure->put('arquivos/igual.pdf', PROBE_PDF);
    $this->azure->put('arquivos/alterado.pdf', 'antigo', $old);
    Storage::disk('local')->put('arquivos/alterado.pdf', PROBE_PDF);
    Storage::disk('local')->put('arquivos/novo.pdf', PROBE_PDF);
    array_map(fileRecord(...), ['arquivos/igual.pdf', 'arquivos/alterado.pdf', 'arquivos/novo.pdf']);

    $out = probe(['--simulate-aliases' => true])[1];
    expect($out)->toContain('Simulação da leitura híbrida', 'Azure: 1', 'por fallback (ausente no Azure): 1', 'por ser mais novo que o do Azure: 1')
        ->and(config('sicode.storage.disk_aliases'))->toBe([])
        ->and(app(FileStorageService::class)->diskName('local'))->toBe('local');
});

it('evidência e Jurídico entram no diagnóstico pelo disco public', function () {
    $this->azure->put('public/evidences/1/a.png', "\x89PNG");
    (new EvidenceFile())->forceFill(['user_id' => User::factory()->create()->id, 'evidenciable_type' => Note::class, 'evidenciable_id' => 1, 'path' => 'evidences/1/a.png', 'disk' => 'public', 'original_name' => 'a.png', 'stored_name' => 'a', 'extension' => 'png'])->saveQuietly();

    expect(probe(['--azure-only' => true])[1])->toContain('evidence_files: 1 selecionados · 1 verificados no Azure · 1 encontrados (azure_public: 1)', 'legal_demand_files: nenhum registro');
});

it('leitura híbrida: Azure primeiro, servidor quando falta lá ou quando o do servidor é mais novo', function () {
    storagePhase(2);
    $storage = app(FileStorageService::class);
    $file    = new File(['path' => 'arquivos/a.pdf', 'disk' => 'local']);
    Storage::disk('local')->put('arquivos/a.pdf', 'servidor');

    expect($storage->location($file))->toBe(['local', 'arquivos/a.pdf', FileStorageService::FROM_FALLBACK]);

    $this->azure->put('arquivos/a.pdf', 'azure', time() + 10);
    expect($storage->get($file))->toBe('azure');

    $this->azure->put('arquivos/a.pdf', 'azure', time() - 3600);
    expect($storage->location($file)[2])->toBe(FileStorageService::FROM_NEWER_LOCAL)->and($storage->get($file))->toBe('servidor');

    // falha do Azure não é ausência: nada de entregar a cópia local em silêncio
    $this->azure->fail = [403, 'AuthorizationPermissionMismatch'];
    expect(fn () => $storage->get($file))->toThrow(League\Flysystem\UnableToCheckFileExistence::class);
});

it('fase híbrida: upload, substituição, renomeação e miniatura ficam no servidor e o Azure não muda', function () {
    storagePhase(2);
    $this->actingAs(User::factory()->create());
    $uploads = app(FileUploadService::class);
    $storage = app(FileStorageService::class);
    $note    = Note::firstOrCreate(['note' => 'PROBE-1']);

    $image = $uploads->create(UploadedFile::fake()->image('foto.jpg', 20, 20), $note, 'arquivos', 'FOTO', 'jpg');
    expect($image->disk)->toBe('local')->and($storage->location($image)[0])->toBe('local');
    $thumbnail = $image->fresh()->thumbnail;
    expect($thumbnail)->not->toBeNull()
        ->and(app(FileThumbnailService::class)->content($thumbnail))->not->toBeNull()
        ->and(app(FileThumbnailService::class)->ensure($image->fresh())->updated_at->eq($thumbnail->updated_at))->toBeTrue();

    // histórico: substituir pelo mesmo nome abre o conteúdo novo
    $this->azure->put('sp/arquivos/DOC.pdf', 'antigo', time() - 3600);
    $doc = fileRecord('sp/arquivos/DOC.pdf');
    $uploads->replace($doc, UploadedFile::fake()->createWithContent('x.pdf', 'novo'), 'sp/arquivos', 'DOC', 'pdf')->save();
    expect($storage->get($doc->fresh()))->toBe('novo')->and($doc->fresh()->disk)->toBe('local');

    // histórico no Azure: renomear muda o nome no sistema, não o blob
    $this->azure->put('sp/arquivos/F01.pdf', 'folha');
    $sheet = $uploads->renameStoredFile(fileRecord('sp/arquivos/F01.pdf'), 'F02');
    expect([$sheet->file_name, $sheet->path, $storage->get($sheet)])->toBe(['F02', 'sp/arquivos/F01.pdf', 'folha']);

    $storage->delete($sheet);
    expect($this->azure->writes())->toBe([])->and($this->azure->blobs['sp/arquivos/DOC.pdf']['body'])->toBe('antigo');
});

it('documento gravado no Azure continua substituível depois de voltar para somente leitura', function () {
    storagePhase(2);
    $this->azure->put('sp/arquivos/N.pdf', 'do azure');
    $file = fileRecord('sp/arquivos/N.pdf', 'azure');
    app(FileUploadService::class)->replace($file, UploadedFile::fake()->createWithContent('x.pdf', 'novo'), 'sp/arquivos', 'N', 'pdf');

    expect($file->disk)->toBe('local')->and(app(FileStorageService::class)->get($file))->toBe('novo')->and($this->azure->writes())->toBe([]);
});

it('fase de escrita: substituir com o mesmo nome não apaga o arquivo recém-gravado', function () {
    $this->azure = FakeAzureBlob::install(['read_only' => false]);
    storagePhase(3);
    $this->azure->put('sp/arquivos/DOC.pdf', 'antigo', time() - 3600);
    Storage::disk('local')->put('sp/arquivos/DOC.pdf', 'antigo');
    touch(Storage::disk('local')->path('sp/arquivos/DOC.pdf'), time() - 7200);
    $file = fileRecord('sp/arquivos/DOC.pdf');

    app(FileUploadService::class)->replace($file, UploadedFile::fake()->createWithContent('x.pdf', 'novo'), 'sp/arquivos', 'DOC', 'pdf');
    expect($this->azure->blobs['sp/arquivos/DOC.pdf']['body'] ?? null)->toBe('novo')
        ->and(app(FileStorageService::class)->get($file))->toBe('novo');
});

it('a imagem substituída ganha miniatura nova', function () {
    $this->actingAs(User::factory()->create());
    $uploads = app(FileUploadService::class);
    $file    = $uploads->create(UploadedFile::fake()->image('a.jpg', 20, 20), Note::firstOrCreate(['note' => 'PROBE-1']), 'arquivos', 'IMG', 'jpg');
    $uploads->replace($file, UploadedFile::fake()->image('b.jpg', 60, 30), 'arquivos', 'IMG', 'jpg');

    expect(FileDerivative::where('file_id', $file->id)->pluck('width')->all())->toBe([60]);
});

it('somente leitura barra toda alteração no Azure com mensagem clara, até pelo cliente direto', function () {
    $this->azure->put('a.pdf', PROBE_PDF);
    $disk   = Storage::disk('azure');
    $client = $disk->getAdapter()->client();
    $stream = fopen('php://memory', 'r+b');

    foreach ([
        fn () => $disk->put('b.pdf', 'x'), fn ()      => $disk->put('a.pdf', 'x'), fn () => $disk->delete('a.pdf'), fn () => $disk->move('a.pdf', 'c.pdf'),
        fn () => $disk->copy('a.pdf', 'c.pdf'), fn () => $disk->deleteDirectory('x'), fn () => $client->put('b.pdf', $stream, 'text/plain'),
        fn () => $client->delete('a.pdf'), fn ()      => $client->ensureContainer(), fn () => $client->sas('a.pdf', 'cw', 60),
        fn () => app(FileStorageService::class)->move(new File(['path' => 'a.pdf', 'disk' => 'azure']), 'c.pdf'),
        fn () => app(FileStorageService::class)->putUploadedAs(UploadedFile::fake()->create('n.pdf', 1), 'x', 'n.pdf', 'azure'),
    ] as $write) {
        expect($write)->toThrow(Exception::class, 'AZURE_STORAGE_READ_ONLY');
    }
    $disk->setVisibility('a.pdf', 'private');
    $disk->makeDirectory('nova');

    [$exit, $out] = probe(['--azure-only' => true, '--write-test' => true]);
    expect($exit)->toBe(1)->and($out)->toContain('o teste de escrita não foi feito')
        ->and($this->azure->writes())->toBe([])->and(array_keys($this->azure->blobs))->toBe(['a.pdf']);
});

it('evidência segue as mesmas regras e o registro nunca passa a apontar para o apelido', function () {
    storagePhase(2);
    $this->azure->put('public/evidences/a.png', 'azure', time() + 10);
    Storage::disk('public')->put('evidences/b.png', 'servidor');
    $evidence = app(EvidenceFileService::class);

    expect($evidence->get(new EvidenceFile(['path' => 'evidences/a.png', 'disk' => 'public'])))->toBe('azure')
        ->and($evidence->get(new EvidenceFile(['path' => 'evidences/b.png', 'disk' => 'public'])))->toBe('servidor')
        ->and(app(FileStorageService::class)->recordDiskName(new File(['path' => 'evidences/a.png', 'disk' => 'public'])))->toBe('public');
});

it('a instância SP não abre o container do ES nem pelo diagnóstico', function () {
    config(['filesystems.disks.azure.container' => 'sicode-es']);
    Storage::forgetDisk('azure');

    [$exit, $out] = probe(['--azure-only' => true]);
    expect($exit)->toBe(2)->and($out)->toContain('outra região');
});

it('a trava do disco local continua valendo', function () {
    config(['sicode.storage.local_fallback' => false]);
    app(FileStorageService::class)->exists(new File(['path' => 'a.pdf', 'disk' => 'local']));
})->throws(StorageConfigurationException::class, 'SICODE_STORAGE_LOCAL_FALLBACK=false');

it('diagnóstico completo no modo certificado: PS256, token em cache file e nenhuma credencial na saída', function () {
    $dir = sys_get_temp_dir() . '/sicode-probe-' . bin2hex(random_bytes(4));
    mkdir($dir, 0700);
    $key  = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $cert = openssl_csr_sign(openssl_csr_new(['commonName' => 'sicode-teste'], $key, ['digest_alg' => 'sha256']), null, $key, 300, ['digest_alg' => 'sha256']);
    openssl_x509_export_to_file($cert, "{$dir}/c.crt");
    openssl_pkey_export_to_file($key, "{$dir}/c.key");
    config(['cache.stores.azure_teste' => ['driver' => 'file', 'path' => "{$dir}/cache"]]);

    $sent  = [];
    $entra = new GuzzleHttp\Client(['handler' => function ($request) use (&$sent) {
        parse_str((string) $request->getBody(), $form);
        $sent[] = $form;

        return GuzzleHttp\Promise\Create::promiseFor(new GuzzleHttp\Psr7\Response(200, [], json_encode(['access_token' => 'TOKEN-SECRETO', 'expires_in' => 3599])));
    }]);
    $credential  = new ClientCertificateCredential('11111111-1111-1111-1111-111111111111', '22222222-2222-2222-2222-222222222222', "{$dir}/c.crt", "{$dir}/c.key", http: $entra);
    $auth        = new BearerTokenAuth('service_principal_certificate', $credential, Cache::store('azure_teste'), app('encrypter'));
    $this->azure = FakeAzureBlob::install([
        'auth_mode'               => 'certificate', 'key' => '', 'endpoint' => 'https://contateste.blob.core.windows.net', 'token_cache_store' => 'azure_teste',
        'client_certificate_path' => "{$dir}/c.crt", 'client_private_key_path' => "{$dir}/c.key",
    ], auth: $auth);
    $this->azure->put('arquivos/a.pdf', PROBE_PDF);
    Storage::disk('local')->put('arquivos/a.pdf', PROBE_PDF);
    fileRecord('arquivos/a.pdf');

    try {
        [$exit, $out] = probe(['--discover' => true, '--azure-only' => true]);
        expect($out)->toContain('a chave privada corresponde a ele', 'token obtido (service_principal_certificate)', 'guardado no cache: sim', 'listagem autorizada', 'modo proxy, sem SAS')
            ->not->toContain('TOKEN-SECRETO')->not->toContain($sent[0]['client_assertion'])
            ->and($exit)->toBe(0)
            ->and(count($sent))->toBe(1)
            ->and(json_decode(base64_decode(explode('.', $sent[0]['client_assertion'])[0]), true)['alg'])->toBe('PS256')
            ->and($this->azure->writes())->toBe([]);
    } finally {
        Illuminate\Support\Facades\File::deleteDirectory($dir);
    }
});

it('rota proxy: exige login, dono e validade; entrega PDF em fluxo e por faixa, sem expor o Azure', function () {
    $this->azure->put('arquivos/a.pdf', PROBE_PDF);
    $user = User::factory()->create();
    $this->actingAs($user);
    $url = Storage::disk('azure_local')->temporaryUrl('arquivos/a.pdf', now()->addMinutes(5));
    expect($url)->not->toContain('blob.core')->not->toContain('sig=');

    $response = $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->streamedContent())->toBe(PROBE_PDF)->and($response->headers->get('Content-Disposition'))->toStartWith('inline');
    $part = $this->get($url, ['Range' => 'bytes=0-3'])->assertStatus(206);
    expect($part->streamedContent())->toBe('%PDF');
    $this->flushHeaders();

    $download = Storage::disk('azure_local')->temporaryUrl('arquivos/a.pdf', now()->addMinutes(5), ['ResponseContentDisposition' => 'attachment; filename="Relatório.pdf"']);
    expect($this->get($download)->assertOk()->headers->get('Content-Disposition'))->toStartWith('attachment');

    $this->get(str_replace('a.pdf', 'b.pdf', $url))->assertForbidden(); // endereço alterado
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    $this->actingAs($user)->travel(6)->minutes();
    $this->get($url)->assertForbidden();
    auth()->logout();
    $this->travelBack();
    $this->get($url)->assertRedirect();
});
