<?php

namespace App\Console\Commands\Files;

use App\Models\{EvidenceFile, File};
use App\Models\Legal\LegalDemandFile;
use App\Services\Files\Azure\Auth\{BearerTokenAuth, ClientCertificateCredential};
use App\Services\Files\Azure\{AzureBlobAdapter, AzureBlobClient};
use App\Services\Files\{EvidenceFileService, FileStorageService};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Schema, Storage};
use Throwable;

/**
 * Diagnóstico e homologação do Azure Blob (docs/storage/AZURE_BLOB.md). NÃO DESTRUTIVO por padrão: só lê.
 *  1. configuração: modo de autenticação, conta, container, modo de URL, apelidos e fallback;
 *  2. rede: DNS (IP privado = Private Endpoint), conexão HTTPS e certificado TLS do Storage (e do Entra ID);
 *  3. credencial: token do Entra ID / identidade gerenciada (validade, nunca o valor) ou Shared Key;
 *  4. autorização no container (listagem) e raiz do container;
 *  5. amostra do banco (files, evidências, Jurídico): onde cada arquivo foi achado e leitura do conteúdo;
 *  6. --discover: em que pasta do container estão os que faltam;
 *  7. URL temporária (proxy ou SAS; com Entra ID, a SAS usa a User Delegation Key);
 *  8. --write: grava, lê e apaga um arquivo SÓ no prefixo de homologação (padrão `_sicode-homologacao/`).
 * Nunca imprime chave, token, senha ou a assinatura de URL.
 */
class StorageProbe extends Command
{
    protected $signature = 'sicode:storage-probe
        {--disk=azure : Disco Azure para conexão, credencial e URL}
        {--sample=30 : Registros por tabela (metade mais recentes, metade mais antigos)}
        {--read=3 : Quantos arquivos achados ler de verdade (conteúdo)}
        {--discover : Para os que faltam, procura o caminho em outras pastas do container}
        {--prefixes= : Prefixos extras para o --discover, separados por vírgula}
        {--write : Grava, lê e apaga um arquivo de teste (só no prefixo de homologação)}
        {--write-prefix=_sicode-homologacao : Pasta isolada para o --write}';

    protected $description = 'Diagnóstico do Azure Blob: rede, TLS, credencial, autorização, arquivos migrados e URLs (não destrutivo)';

    private int $problems = 0;

    public function handle(FileStorageService $storage, EvidenceFileService $evidences): int
    {
        $diskName = (string) $this->option('disk');
        $config   = (array) config("filesystems.disks.{$diskName}", []);

        $this->section('1. Configuração');

        if (($config['driver'] ?? null) !== 'azure-blob') {
            $this->bad("O disco '{$diskName}' não existe ou não usa o driver azure-blob.");

            return self::FAILURE;
        }
        $this->line('  autenticação: <comment>' . ($config['auth_mode'] ?: 'shared_key') . '</comment> · conta ' . ($config['account'] ?: '(vazia)') . ' · container ' . ($config['container'] ?: '(vazio)') . ' · URL: ' . ($config['url_mode'] ?? 'proxy'));
        $this->line('  endpoint: ' . (($config['endpoint'] ?? '') ?: 'https://' . ($config['account'] ?? '') . '.blob.core.windows.net (padrão)'));
        $this->line('  apelidos: local → ' . $this->safe(fn () => $storage->diskName('local')) . ' · public → ' . $this->safe(fn () => $storage->diskName('public'))
            . ' · fallback local: ' . (config('sicode.storage.local_fallback', true) ? 'sim' : 'não') . ' · arquivos novos: ' . $this->safe(fn () => app(\App\Services\Files\StorageContextResolver::class)->filesDisk()));

        try {
            $disk    = Storage::disk($diskName);
            $adapter = $disk->getAdapter();
            $client  = $adapter instanceof AzureBlobAdapter ? $adapter->client() : null;
        } catch (Throwable $e) {
            $this->bad('Configuração inválida: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->section('2. Rede e TLS');
        $this->network($client->endpoint(), 'Storage');
        $auth = $client->auth();

        if ($auth instanceof BearerTokenAuth && ($config['auth_mode'] ?? '') === 'service_principal_certificate') {
            $this->network((string) ($config['authority_host'] ?? 'https://login.microsoftonline.com'), 'Entra ID');
        }

        $this->section('3. Credencial');

        if (!$this->credential($client, $config)) {
            return $this->finish();
        }

        $this->section('4. Autorização no container');

        if (!$this->container($client)) {
            return $this->finish();
        }

        $this->section('5. Arquivos do banco (amostra)');
        $missing = $this->sampleDatabase($storage, $evidences);

        if ($missing && $this->option('discover')) {
            $this->section('6. Onde estão os que faltam');
            $this->discover($client, $missing);
        }

        $this->section('7. URL temporária');
        $this->temporaryUrl($disk, $adapter, $config);

        if ($this->option('write')) {
            $this->section('8. Escrita (homologação)');
            $this->writeTest($disk);
        }

        return $this->finish();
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

        if (($config['auth_mode'] ?? '') === 'service_principal_certificate') {
            try {
                $sp   = new ClientCertificateCredential((string) $config['tenant_id'], (string) $config['client_id'], (string) $config['client_certificate_path'], (string) ($config['client_private_key_path'] ?? ''), (string) ($config['client_private_key_passphrase'] ?? ''), publicDir: public_path());
                $cert = $sp->certificate();
                $days = (int) floor(($cert->validTo - time()) / 86400);
                $this->ok("certificado: {$cert->subject} · vence em {$days} dias · x5t#S256 {$cert->thumbprintSha256()}");

                if ($days < 30) {
                    $this->warn("  O certificado vence em {$days} dias: renove e cadastre o novo no App Registration antes.");
                }
                $real = realpath((string) $config['client_certificate_path']) ?: '';

                if (str_starts_with($real, base_path() . '/')) {
                    $this->warn('  O certificado está dentro da pasta da aplicação. Mova para fora (ex.: /etc/sicode/azure/), longe do deploy e do Git.');
                }
            } catch (Throwable $e) {
                $this->bad('certificado: ' . $e->getMessage());

                return false;
            }
        }

        try {
            $token = $auth->token();
            $this->ok('token obtido (' . $auth->mode() . '), válido por mais ' . (int) floor($token->secondsLeft() / 60) . ' min; em cache para os próximos pedidos.');

            return true;
        } catch (Throwable $e) {
            $this->bad('token: ' . $e->getMessage());

            return false;
        }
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

    /** @return list<array{table: string, id: int, disk: ?string, path: string}> */
    private function sampleDatabase(FileStorageService $storage, EvidenceFileService $evidences): array
    {
        $sample  = max(2, (int) $this->option('sample'));
        $toRead  = max(0, (int) $this->option('read'));
        $missing = [];

        $missing = array_merge($missing, $this->probe('files', $this->sampleOf(File::query(), $sample), function (File $f) use ($storage, &$toRead) {
            if (!$storage->exists($f)) {
                return null;
            }

            if ($toRead > 0) {
                $toRead--;
                $stream = $storage->stream($f);
                $bytes  = strlen((string) fread($stream, 1024));
                fclose($stream);
                $this->line("    leu #{$f->id} ({$bytes} bytes iniciais) de " . $storage->resolvedDiskName($f));
            }

            return $storage->resolvedDiskName($f);
        }));

        if (Schema::hasTable('evidence_files')) {
            $missing = array_merge($missing, $this->probe('evidence_files', $this->sampleOf(EvidenceFile::query(), $sample), fn (EvidenceFile $f) => $evidences->location($f)[0] ?? null));
        }

        if (Schema::hasTable('legal_demand_files')) {
            $missing = array_merge($missing, $this->probe('legal_demand_files', $this->sampleOf(LegalDemandFile::query(), $sample), function (LegalDemandFile $f) use ($storage) {
                $file = new File(['path' => $f->path, 'disk' => $f->storageDisk()]);

                return $storage->exists($file) ? $storage->resolvedDiskName($file) : null;
            }));
        }

        return $missing;
    }

    private function sampleOf($query, int $sample)
    {
        $half = intdiv($sample, 2);
        $base = (clone $query)->whereNotNull('path')->where('path', '!=', '');

        return (clone $base)->latest('id')->limit($half)->get()
            ->merge((clone $base)->oldest('id')->limit($sample - $half)->get())
            ->unique('id')->values();
    }

    /** @return list<array{table: string, id: int, disk: ?string, path: string}> */
    private function probe(string $table, $records, callable $locate): array
    {
        $found   = [];
        $missing = [];

        foreach ($records as $record) {
            try {
                $disk = $locate($record);
            } catch (Throwable $e) {
                $disk = null;
                $this->warn("  {$table}#{$record->id}: " . $e->getMessage());
                $this->problems++;
            }

            if ($disk !== null) {
                $found[$disk] = ($found[$disk] ?? 0) + 1;
            } else {
                $missing[] = ['table' => $table, 'id' => $record->id, 'disk' => $record->disk, 'path' => ltrim((string) $record->path, '/')];
            }
        }

        $summary = collect($found)->map(fn ($n, $disk) => "{$disk}: {$n}")->implode(' · ');
        $line    = sprintf('%s: %d conferidos · achados %s · faltando %d', $table, count($records), $summary ?: '0', count($missing));
        $missing ? $this->warn('  ' . $line) : $this->ok($line);
        $this->problems += $missing ? 1 : 0;

        foreach (array_slice($missing, 0, 10) as $m) {
            $this->line("    falta #{$m['id']} disk=" . ($m['disk'] ?? 'null') . " {$m['path']}");
        }

        return $missing;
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

    private function writeTest($disk): void
    {
        $prefix = trim((string) $this->option('write-prefix'), '/') ?: '_sicode-homologacao';
        $path   = $prefix . '/' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.txt';
        $body   = 'sicode homologacao ' . now()->toIso8601String();

        try {
            $disk->put($path, $body);
            $ok = $disk->get($path) === $body && $disk->size($path) === strlen($body);
            $disk->delete($path);
            $ok && !$disk->exists($path) ? $this->ok("gravar/ler/apagar em {$prefix}/: ok") : $this->bad("gravar/ler/apagar em {$prefix}/: conteúdo divergente");
        } catch (Throwable $e) {
            $this->bad("escrita em {$prefix}/: " . $e->getMessage());
        }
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
