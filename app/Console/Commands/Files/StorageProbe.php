<?php

namespace App\Console\Commands\Files;

use App\Models\{EvidenceFile, File};
use App\Models\Legal\LegalDemandFile;
use App\Services\Files\Azure\Auth\BearerTokenAuth;
use App\Services\Files\Azure\{AzureBlobClient, AzureCertificateMonitor, AzureFileVerifier};
use App\Services\Files\{EvidenceFileService, FileStorageService, StorageContextResolver};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Schema, Storage};
use Illuminate\Support\Str;
use Throwable;

/**
 * Diagnóstico e homologação do Azure Blob (docs/storage/AZURE_BLOB.md). NÃO DESTRUTIVO por padrão: só lê.
 *
 *  (sem opção)      tudo: configuração, rede/TLS, credencial, container, amostra do banco e URL temporária
 *  --certificate    só o certificado (validade, par com a chave), sem rede
 *  --auth           configuração, rede, certificado e token do Entra ID
 *  --path=…         lê UM arquivo inteiro do Blob e confere tamanho, tipo e SHA-256
 *  --verify         o mesmo para arquivos do banco, variando os formatos (PDF, JPG, PNG, XLSX, DOCX…)
 *  --discover       em que pasta do container estão os arquivos que faltam
 *  --write-test     cria, atualiza e apaga um blob próprio em `_sicode_storage_probe/{uuid}/`
 *
 * A leitura conta como "do Azure" só quando veio do Blob: o disco do servidor serve apenas para comparar.
 * Saída: 0 = sem problemas, 1 = há pontos a conferir, 2 = configuração inválida.
 * Nunca imprime chave, token, senha ou a assinatura de URL.
 */
class StorageProbe extends Command
{
    private const DEFAULT_READ = 3;

    private const MAX_SAMPLE = 500;

    protected $signature = 'sicode:storage-probe
        {--disk=azure : Disco Azure para conexão, credencial e URL}
        {--auth : Só configuração, rede, certificado e token}
        {--certificate : Só o certificado (sem rede)}
        {--sample=30 : Registros por tabela (metade mais recentes, metade mais antigos; máx. 500)}
        {--read=3 : Quantos arquivos achados ler do Blob (primeiros bytes)}
        {--path= : Lê e confere um arquivo, pelo caminho gravado no banco}
        {--verify : Lê arquivos inteiros do Blob e confere tamanho, tipo e SHA-256, por formato}
        {--per-type=2 : Com --verify, quantos arquivos de cada formato}
        {--discover : Para os que faltam, procura o caminho em outras pastas do container}
        {--prefixes= : Prefixos extras para o --discover, separados por vírgula}
        {--write-test : Cria, atualiza e apaga um blob de teste (só no prefixo do probe)}
        {--write : O mesmo que --write-test}
        {--write-prefix=_sicode_storage_probe : Pasta isolada para o teste de escrita}';

    protected $description = 'Diagnóstico do Azure Blob: rede, TLS, certificado, autorização, leitura dos arquivos migrados e URLs (não destrutivo)';

    private int $problems = 0;

    public function handle(FileStorageService $storage, EvidenceFileService $evidences, AzureFileVerifier $verifier): int
    {
        $diskName = (string) $this->option('disk');
        $config   = (array) config("filesystems.disks.{$diskName}", []);

        $this->section('Configuração');

        if (($config['driver'] ?? null) !== 'azure-blob') {
            $this->bad("O disco '{$diskName}' não existe ou não usa o driver azure-blob.");

            return self::INVALID;
        }
        $this->configuration($storage, $config);

        if ($this->option('certificate')) {
            $this->section('Certificado');
            $this->certificate($config);

            return $this->finish();
        }

        try {
            $disk    = Storage::disk($diskName);
            $adapter = $disk->getAdapter();
            $client  = $adapter->client();
        } catch (Throwable $e) {
            $this->bad('Configuração inválida: ' . $e->getMessage());

            return self::INVALID;
        }

        $this->section('Rede e TLS');
        $this->network($client->endpoint(), 'Storage');

        if (AzureCertificateMonitor::applies($config)) {
            $this->network((string) ($config['authority_host'] ?? 'https://login.microsoftonline.com'), 'Entra ID');
        }

        $this->section('Credencial');

        if (!$this->credential($client, $config) || $this->option('auth')) {
            return $this->finish();
        }

        if ((string) $this->option('path') !== '') {
            $this->section('Arquivo');
            $this->verifyPath($verifier, $storage, (string) $this->option('path'));

            return $this->finish();
        }

        $this->section('Autorização no container');

        if (!$this->container($client)) {
            return $this->finish();
        }

        if ($this->option('verify')) {
            $this->section('Leitura completa por formato (só do Blob)');
            $this->verifyByType($verifier, $storage);
        } else {
            $this->section('Arquivos do banco (amostra)');
            $missing = $this->sampleDatabase($verifier, $storage, $evidences);

            if ($missing && $this->option('discover')) {
                $this->section('Onde estão os que faltam');
                $this->discover($client, $missing);
            }

            $this->section('URL temporária');
            $this->temporaryUrl($disk, $adapter, $config);
        }

        if ($this->option('write-test') || $this->option('write')) {
            $this->section('Escrita (blob próprio do teste)');
            $this->writeTest($disk);
        }

        return $this->finish();
    }

    private function configuration(FileStorageService $storage, array $config): void
    {
        $context  = app(StorageContextResolver::class);
        $local    = $this->safe(fn () => $storage->diskName('local'));
        $public   = $this->safe(fn () => $storage->diskName('public'));
        $fallback = (bool) config('sicode.storage.local_fallback', true);
        $readOnly = (bool) ($config['read_only'] ?? false);
        $prefix   = fn (string $disk) => ((string) config("filesystems.disks.{$disk}.prefix")) ?: '(raiz)';

        $this->line('  região: <comment>' . strtoupper($context->state()) . '</comment> · container: <comment>' . ($config['container'] ?: '(vazio)') . '</comment> · conta: ' . ($config['account'] ?: '(vazia)'));
        $this->line('  endpoint: ' . (($config['endpoint'] ?? '') ?: 'https://' . ($config['account'] ?? '') . '.blob.core.windows.net (padrão)'));
        $this->line('  autenticação: <comment>' . ($config['auth_mode'] ?: 'shared_key') . '</comment> · assinatura: ' . (($config['openssl_binary'] ?? '') ?: 'PHP') . ' · cache do token: ' . (($config['token_cache_store'] ?? '') ?: config('cache.default')));
        $this->line('  URL: ' . ($config['url_mode'] ?? 'proxy') . ' · somente leitura: ' . ($readOnly ? 'sim' : 'não') . ' · configuração do Laravel em cache: ' . (app()->configurationIsCached() ? 'sim' : 'não'));
        $this->line('  prefixos: azure → ' . $prefix('azure') . ' · azure_local → ' . $prefix('azure_local') . ' · azure_public → ' . $prefix('azure_public'));
        $this->line("  apelidos: local → {$local} · public → {$public} · fallback local: " . ($fallback ? 'sim' : 'não') . ' · arquivos novos: ' . $this->safe(fn () => $context->filesDisk()));

        if ($context->state() !== strtolower((string) config('sicode.ruleset', 'es'))) {
            $this->bad('SICODE_STORAGE_STATE (' . $context->state() . ') e SICODE_RULESET (' . config('sicode.ruleset') . ') apontam regiões diferentes.');
        }

        if ($readOnly && !$fallback) {
            $this->bad('Somente leitura com SICODE_STORAGE_LOCAL_FALLBACK=false: upload novo vai dar erro. Na fase de leitura use fallback true.');
        }

        if ($readOnly && $storage->isReadOnly($this->safe(fn () => $context->filesDisk()))) {
            $this->bad('Somente leitura com SICODE_FILES_DISK no Azure: upload novo vai dar erro. Na fase de leitura use SICODE_FILES_DISK=local.');
        }
    }

    private function network(string $url, string $label): void
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $port = (int) (parse_url($url, PHP_URL_PORT) ?: (str_starts_with($url, 'https') ? 443 : 80));
        $ips  = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (gethostbynamel($host) ?: []);

        if (!$ips) {
            $this->bad("{$label}: DNS não resolveu {$host}. Com Private Endpoint, o DNS do servidor precisa resolver o nome para o IP privado (zona privatelink).");

            return;
        }
        $private = array_filter($ips, fn ($ip) => !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));
        $this->ok("{$label}: {$host} → " . implode(', ', $ips) . ($private ? ' (IP privado: Private Endpoint/rede interna)' : ' (IP público)'));

        if (!str_starts_with($url, 'https')) {
            $this->line("  {$label}: http (emulador local), sem TLS.");

            return;
        }
        $context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'capture_peer_cert' => true, 'SNI_enabled' => true]]);
        $socket  = @stream_socket_client("ssl://{$host}:{$port}", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);

        if ($socket === false) {
            $this->bad("{$label}: HTTPS/TLS falhou em {$host}:{$port} ({$error}). Confira firewall/proxy e a cadeia de certificados do servidor (CA).");

            return;
        }
        $cert = openssl_x509_parse(stream_context_get_params($socket)['options']['ssl']['peer_certificate'] ?? '') ?: [];
        fclose($socket);
        $days = isset($cert['validTo_time_t']) ? (int) floor(($cert['validTo_time_t'] - time()) / 86400) : null;
        $this->ok("{$label}: TLS válido (certificado de " . ($cert['subject']['CN'] ?? '?') . ', emitido por ' . ($cert['issuer']['CN'] ?? '?') . ($days !== null ? ", vence em {$days} dias" : '') . ')');
    }

    private function credential(AzureBlobClient $client, array $config): bool
    {
        $auth = $client->auth();

        if (!$auth instanceof BearerTokenAuth) {
            $this->ok('Shared Key (chave da conta). Recomendado só para desenvolvimento/Azurite; em produção use Entra ID.');

            return true;
        }

        if (AzureCertificateMonitor::applies($config) && !$this->certificate($config)) {
            return false;
        }

        try {
            $token = $auth->token();
            $this->ok('token obtido (' . $auth->mode() . '), válido por mais ' . (int) floor($token->secondsLeft() / 60) . ' min · guardado no cache: ' . ($auth->isCached() ? 'sim' : 'não'));

            if (!$auth->isCached()) {
                $this->bad('O cache do token não está guardando: cada requisição pediria um token novo. Confira AZURE_TOKEN_CACHE_STORE/Redis.');
            }

            return true;
        } catch (Throwable $e) {
            $this->bad('token: ' . $e->getMessage());

            return false;
        }
    }

    private function certificate(array $config): bool
    {
        if (!AzureCertificateMonitor::applies($config)) {
            $this->line('  A autenticação configurada não usa certificado.');

            return true;
        }

        try {
            $certificate = AzureCertificateMonitor::load($config);
        } catch (Throwable $e) {
            $this->bad('certificado: ' . $e->getMessage());

            return false;
        }
        $status = AzureCertificateMonitor::status($certificate);
        $this->ok("certificado lido; a chave privada corresponde a ele. CN: {$certificate->commonName}");
        $this->line('  validade: ' . gmdate('d/m/Y H:i', $certificate->validFrom) . ' a ' . gmdate('d/m/Y H:i', $certificate->validTo) . " UTC · {$status['days']} dias restantes · situação: {$status['state']}");
        $this->line("  SHA-1 (portal do Azure): {$certificate->fingerprintSha1()} · x5t#S256: {$certificate->thumbprintSha256()}");

        if (str_starts_with(realpath((string) $config['client_certificate_path']) ?: '', base_path() . '/')) {
            $this->warn('  O certificado está dentro da pasta da aplicação. Mova para fora (ex.: /etc/sicode/certs/).');
        }

        if (!$status['ok']) {
            $this->bad("certificado {$status['state']}: o Entra ID vai recusar a autenticação.");
        } elseif ($status['state'] !== 'válido') {
            $this->warn('  Renove e cadastre o novo no App Registration antes do vencimento.');
        }

        return $status['ok'];
    }

    private function container(AzureBlobClient $client): bool
    {
        try {
            $top = [];

            foreach ($client->list('', '/', 50) as $item) {
                $top[] = ($item['type'] === 'dir' ? $item['name'] . '/' : $item['name']);

                if (count($top) >= 20) {
                    break;
                }
            }
            $this->ok('listagem autorizada. Raiz do container: ' . ($top ? implode(' ', $top) : '(vazio)'));

            return true;
        } catch (Throwable $e) {
            $this->bad($e->getMessage());

            return false;
        }
    }

    /**
     * Cada registro é procurado SÓ no Blob (mesmo com os apelidos desligados) e, à parte, mostra-se de onde o SICODE o
     * leria hoje.
     *
     * @return list<array{table: string, id: int, disk: ?string, path: string}> os que não estão no Blob
     */
    private function sampleDatabase(AzureFileVerifier $verifier, FileStorageService $storage, EvidenceFileService $evidences): array
    {
        $sample  = min(self::MAX_SAMPLE, max(2, (int) $this->option('sample')));
        $toRead  = max(0, (int) ($this->option('read') ?? self::DEFAULT_READ));
        $missing = [];

        foreach ($this->tables($storage, $evidences) as $table => [$query, $origin, $disk]) {
            $azure = $app = $absent = [];
            $total = 0;

            foreach ($this->sampleOf($query, $sample) as $record) {
                $total++;

                try {
                    $location = $verifier->locate($disk($record), (string) $record->path);
                    $source   = $origin($record) ?? 'não acha';

                    if ($location && $toRead > 0) {
                        $toRead--;
                        $stream = Storage::disk($location['disk'])->readStream($location['path']);
                        $bytes  = strlen((string) fread($stream, 1024));
                        fclose($stream);
                        $this->line("    leu {$table}#{$record->id} do Blob: {$bytes} de {$location['size']} bytes, container {$location['container']}");
                    }
                } catch (Throwable $e) {
                    $this->bad("{$table}#{$record->id}: " . $e->getMessage());

                    continue;
                }
                $app[$source] = ($app[$source] ?? 0) + 1;

                if ($location) {
                    $azure[$location['disk']] = ($azure[$location['disk']] ?? 0) + 1;
                } else {
                    $absent[] = ['table' => $table, 'id' => $record->id, 'disk' => $disk($record), 'path' => ltrim((string) $record->path, '/'), 'source' => $source];
                }
            }
            $count = fn (array $by) => collect($by)->map(fn ($n, $name) => "{$name}: {$n}")->implode(' · ') ?: '0';
            $line  = "{$table}: {$total} conferidos · no Blob " . $count($azure) . ' · fora do Blob ' . count($absent) . ' | o SICODE lê hoje de ' . $count($app);
            $lost  = array_filter($absent, fn ($m) => $m['source'] === 'não acha');
            $lost ? $this->bad($line) : ($absent ? $this->warn('  ' . $line) : $this->ok($line));

            foreach (array_slice($absent, 0, 10) as $m) {
                $this->line("    fora do Blob: #{$m['id']} disk=" . ($m['disk'] ?? 'null') . " {$m['path']} (hoje: {$m['source']})");
            }
            $missing = array_merge($missing, $absent);
        }

        return $missing;
    }

    /**
     * Tabelas com arquivo: consulta, de onde o SICODE lê hoje (null = não acha) e disco gravado no registro.
     *
     * @return array<string, array{0: \Illuminate\Database\Eloquent\Builder, 1: callable, 2: callable}>
     */
    private function tables(FileStorageService $storage, EvidenceFileService $evidences): array
    {
        $tables = ['files' => [File::query(), fn (File $f) => $storage->exists($f) ? $storage->resolvedDiskName($f) : null, fn (File $f) => $f->disk]];

        if (Schema::hasTable('evidence_files')) {
            $tables['evidence_files'] = [EvidenceFile::query(), fn (EvidenceFile $f) => $evidences->location($f)[0] ?? null, fn (EvidenceFile $f) => $f->disk];
        }

        if (Schema::hasTable('legal_demand_files')) {
            $tables['legal_demand_files'] = [LegalDemandFile::query(), function (LegalDemandFile $f) use ($storage) {
                $file = new File(['path' => $f->path, 'disk' => $f->storageDisk()]);

                return $storage->exists($file) ? $storage->resolvedDiskName($file) : null;
            }, fn (LegalDemandFile $f) => $f->storageDisk()];
        }

        return $tables;
    }

    private function verifyPath(AzureFileVerifier $verifier, FileStorageService $storage, string $path): void
    {
        foreach ($this->tables($storage, app(EvidenceFileService::class)) as $table => [$query, $origin, $disk]) {
            if ($record = $query->where('path', $path)->first()) {
                $this->verifyOne($verifier, "{$table}#{$record->id}", $disk($record), $path, $record, $origin);

                return;
            }
        }
        $this->line('  Sem registro no banco com esse caminho: conferindo só o Blob.');
        $this->verifyOne($verifier, 'caminho informado', 'local', $path);
    }

    private function verifyByType(AzureFileVerifier $verifier, FileStorageService $storage): void
    {
        $perType = min(20, max(1, (int) $this->option('per-type')));
        $sample  = self::MAX_SAMPLE;
        $checked = 0;

        foreach ($this->tables($storage, app(EvidenceFileService::class)) as $table => [$query, $origin, $disk]) {
            $byType = $this->sampleOf($query, $sample)->groupBy(fn ($f) => strtolower(pathinfo((string) $f->path, PATHINFO_EXTENSION)) ?: 'sem extensão')->take(20);

            foreach ($byType as $records) {
                foreach ($records->take($perType) as $record) {
                    $this->verifyOne($verifier, "{$table}#{$record->id}", $disk($record), (string) $record->path, $record, $origin);
                    $checked++;
                }
            }
        }
        $checked === 0 ? $this->warn('  Nenhum arquivo no banco para conferir.') : $this->line("  {$checked} arquivo(s) conferidos, até {$perType} por formato.");
    }

    private function verifyOne(AzureFileVerifier $verifier, string $label, ?string $disk, string $path, $record = null, ?callable $origin = null): void
    {
        try {
            $location = $verifier->locate($disk, $path);

            if ($location === null) {
                $this->bad("{$label} (disk=" . ($disk ?? 'null') . ") não está no Blob: {$path}");

                return;
            }
            $size   = $record?->getRawOriginal('size');
            $result = $verifier->verify($location, $disk, $path, $record?->getRawOriginal('sha256'), is_numeric($size) ? (int) $size : null);
            $today  = $origin ? ($origin($record) ?? 'não acha') : null;
        } catch (Throwable $e) {
            $this->bad("{$label}: " . $e->getMessage());

            return;
        }
        $checks = collect($result['checks'])->map(fn (?bool $ok, string $name) => $name . ': ' . match ($ok) {
            true    => 'ok',
            false   => 'DIVERGE',
            default => 'sem referência',
        })->implode(' · ');

        $result['ok'] ? $this->ok("{$label} lido do Azure") : $this->bad("{$label} lido do Azure, com divergência");
        $this->line('    registro: disk=' . ($disk ?? 'null') . " {$path}");
        $this->line("    blob: {$location['container']}/{$location['key']} (disco {$location['disk']})");
        $this->line("    {$result['bytes']} bytes · tipo no Blob: " . ($location['mime'] ?: '—') . " · tipo pelo conteúdo: {$result['mime']}");
        $this->line("    SHA-256: {$result['sha256']}");
        $this->line("    {$checks}" . ($today ? " · o SICODE entrega hoje de: {$today}" : ''));
    }

    private function sampleOf($query, int $sample)
    {
        $half = intdiv($sample, 2);
        $base = (clone $query)->whereNotNull('path')->where('path', '!=', '');

        return (clone $base)->latest('id')->limit($half)->get()
            ->merge((clone $base)->oldest('id')->limit($sample - $half)->get())
            ->unique('id')->values();
    }

    /** @param list<array{table: string, id: int, disk: ?string, path: string}> $missing */
    private function discover(AzureBlobClient $client, array $missing): void
    {
        $prefixes = array_values(array_unique(array_merge(
            ['', 'public', 'app', 'app/public', 'private', 'app/private', 'storage', 'storage/app', 'storage/app/public'],
            array_filter(array_map('trim', explode(',', (string) $this->option('prefixes')))),
        )));
        $this->line('  procurando em: ' . implode(', ', array_map(fn ($p) => $p === '' ? '(raiz)' : $p, $prefixes)));

        $hits = [];

        foreach (array_slice($missing, 0, 40) as $m) {
            $paths = array_unique(array_filter([
                $m['path'],
                str_starts_with($m['path'], 'storage/') ? substr($m['path'], 8) : null,
                str_starts_with($m['path'], 'public/') ? substr($m['path'], 7) : null,
            ]));

            foreach ($prefixes as $prefix) {
                foreach ($paths as $path) {
                    $key = ($prefix === '' ? '' : trim($prefix, '/') . '/') . $path;

                    if ($client->properties($key) !== null) {
                        $hits[$prefix][($m['disk'] ?? 'null')][] = "{$m['table']}#{$m['id']}";

                        continue 3;
                    }
                }
            }
        }

        if (!$hits) {
            $this->warn('  Nenhum achado nesses prefixos. Veja a raiz do container acima e rode de novo com --prefixes=pasta1,pasta2.');

            return;
        }

        foreach ($hits as $prefix => $byDisk) {
            foreach ($byDisk as $disk => $ids) {
                $var = $disk === 'public' ? 'AZURE_STORAGE_PUBLIC_PREFIX' : 'AZURE_STORAGE_LOCAL_PREFIX';
                $this->line('  ' . count($ids) . " registro(s) com disk={$disk} estão em " . ($prefix === '' ? '(raiz)' : "'{$prefix}'") . " → {$var}=" . $prefix . ' (' . implode(', ', array_slice($ids, 0, 5)) . ')');
            }
        }
    }

    private function temporaryUrl($disk, AzureBlobAdapter $adapter, array $config): void
    {
        $path = '_sicode-probe-url-inexistente.txt';

        try {
            $url = $disk->temporaryUrl($path, now()->addMinutes(5));
            $this->ok(($config['url_mode'] ?? 'proxy') === 'sas'
                ? 'SAS direta gerada (só leitura, sp=r): ' . $this->redact($url)
                : 'rota autenticada do SICODE (modo proxy): ' . $this->redact($url));
        } catch (Throwable $e) {
            $this->bad('URL temporária: ' . $e->getMessage());
        }

        if (($config['url_mode'] ?? 'proxy') !== 'sas') {
            try {
                $adapter->sasUrl($path, 300);
                $this->line('  SAS direta (opcional) também disponível' . (($config['auth_mode'] ?? '') !== 'shared_key' ? ' (User Delegation Key obtida).' : '.'));
            } catch (Throwable $e) {
                $this->line('  SAS direta indisponível (não é necessária no modo proxy): ' . $e->getMessage());
            }
        }
    }

    /** Só mexe no blob que ele mesmo criou (nome único + criação condicional). Nunca roda sem a opção explícita. */
    private function writeTest($disk): void
    {
        $prefix  = trim((string) $this->option('write-prefix'), '/') ?: '_sicode_storage_probe';
        $path    = $prefix . '/' . Str::uuid() . '/probe.bin';
        $first   = random_bytes(2048);
        $second  = random_bytes(3072);
        $created = false;

        try {
            $disk->put($path, $first, ['only_if_absent' => true]);
            $created = true;
            $this->ok("criado: {$path}");
            $this->check('metadados (tamanho)', $disk->size($path) === strlen($first));
            $this->check('download com o mesmo SHA-256', hash_equals(hash('sha256', $first), hash('sha256', (string) $disk->get($path))));

            try {
                $disk->put($path, $second, ['only_if_absent' => true]);
                $this->bad('a criação condicional sobrescreveu um blob existente');
            } catch (Throwable) {
                $this->ok('criação condicional recusa sobrescrever');
            }
            $disk->put($path, $second);
            $this->check('atualizado, com o SHA-256 novo', hash_equals(hash('sha256', $second), hash('sha256', (string) $disk->get($path))));
            $disk->delete($path);
            $created = $disk->exists($path);
            $this->check('apagado', !$created);
            $this->line('  Com soft delete ou versionamento na conta, as versões deste blob de teste ficam retidas pelo prazo da política.');
        } catch (Throwable $e) {
            $this->bad('escrita: ' . $e->getMessage() . ($e->getPrevious() ? ' ' . $e->getPrevious()->getMessage() : ''));
        } finally {
            if ($created) {
                try {
                    $disk->delete($path);
                    $this->line('  Limpeza: blob de teste apagado.');
                } catch (Throwable) {
                    $this->warn("  Limpeza não concluída. Apague manualmente só este blob: {$path}");
                }
            }
        }
    }

    private function check(string $label, bool $ok): void
    {
        $ok ? $this->ok($label) : $this->bad("{$label}: falhou");
    }

    private function section(string $title): void
    {
        $this->newLine();
        $this->line("<info>{$title}</info>");
    }

    private function ok(string $message): void
    {
        $this->line('  <fg=green>✓</> ' . $message);
    }

    private function bad(string $message): void
    {
        $this->problems++;
        $this->line('  <fg=red>✗</> ' . $message);
    }

    private function finish(): int
    {
        $this->newLine();
        $this->problems === 0 ? $this->line('<fg=green>Sem problemas.</>') : $this->line("<fg=yellow>{$this->problems} ponto(s) a conferir acima.</>");

        return $this->problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function safe(callable $fn): string
    {
        try {
            return (string) $fn();
        } catch (Throwable) {
            return '(erro: fallback desligado sem apelido)';
        }
    }

    /** Esconde a assinatura (sig/signature) da URL. */
    private function redact(string $url): string
    {
        return (string) preg_replace('/((?:sig|signature)=)[^&]+/', '$1***', $url);
    }
}
