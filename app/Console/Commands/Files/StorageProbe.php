<?php

namespace App\Console\Commands\Files;

use App\Models\{EvidenceFile, File};
use App\Models\Legal\LegalDemandFile;
use App\Services\Files\Azure\Auth\BearerTokenAuth;
use App\Services\Files\Azure\{AzureBlobAdapter, AzureBlobClient, AzureCertificateMonitor, AzureFailure, AzureFileVerifier, AzureNetworkCheck, MigratedPath, ProbeTally};
use App\Services\Files\{EvidenceFileService, FileResponder, FileStorageService, StorageContextResolver};
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\{Collection, Str};
use Illuminate\Support\Facades\{Schema, Storage, URL};
use Throwable;

/**
 * Diagnóstico e homologação do Azure Blob (docs/storage/AZURE_BLOB.md). NÃO DESTRUTIVO por padrão: só lê. Não muda
 * configuração, `.env` nem registro do banco, e só consulta o container configurado para a instância.
 *
 *  (sem opção)         tudo: configuração, rede/TLS, credencial, container, amostra do banco e URL temporária
 *  --certificate       só o certificado (validade, par com a chave), sem rede
 *  --auth              configuração, rede, certificado e token do Entra ID
 *  --path=…            lê UM arquivo inteiro do Blob e confere tamanho, tipo e SHA-256
 *  --verify            o mesmo para a amostra do banco, variando os formatos (PDF, JPG, PNG, XLSX, DOCX…)
 *  --discover          em que pasta do container estão os arquivos que faltam
 *  --write-test        cria, atualiza e apaga um blob próprio em `_sicode_storage_probe/{uuid}/`
 *
 * São três perguntas separadas, nunca misturadas:
 *  1. o arquivo está no Azure? (sempre; direto no container, sem depender dos apelidos nem usar o servidor)
 *  2. de onde o SICODE o abre hoje? (omitida com --azure-only)
 *  3. de onde abriria na leitura híbrida? (só com --simulate-aliases)
 *
 * Saída: 0 = sem problemas, 1 = há pontos a conferir, 2 = configuração inválida.
 * Nunca imprime chave, token, senha ou a assinatura de URL.
 */
class StorageProbe extends Command
{
    private const MAX_SAMPLE = 500;

    private const COLUMNS = ['id', 'path', 'disk', 'size', 'sha256'];

    protected $signature = 'sicode:storage-probe
        {--disk=azure : Disco Azure para conexão, credencial e URL}
        {--auth : Só configuração, rede, certificado e token}
        {--certificate : Só o certificado (sem rede)}
        {--azure-only : Só o Azure: não avalia de onde o SICODE abre os arquivos hoje}
        {--simulate-aliases : Simula a leitura híbrida (fase 2) para os mesmos registros, sem mudar a configuração}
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

    private ProbeTally $tally;

    public function handle(FileStorageService $storage, EvidenceFileService $evidences, AzureFileVerifier $verifier, AzureNetworkCheck $network): int
    {
        $this->problems = 0;
        $this->tally    = new ProbeTally();
        $diskName       = (string) $this->option('disk');
        $config         = (array) config("filesystems.disks.{$diskName}", []);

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
        $this->network($network, $client->endpoint(), 'Storage');

        if (AzureCertificateMonitor::applies($config)) {
            $this->network($network, (string) ($config['authority_host'] ?? 'https://login.microsoftonline.com'), 'Entra ID');
        }

        $this->section('Credencial');

        if (!$this->credential($client, $config) || $this->option('auth')) {
            return $this->finish();
        }

        if ((string) $this->option('path') !== '') {
            $this->section('Arquivo');
            $this->verifyPath($verifier, (string) $this->option('path'));

            return $this->finish();
        }

        $this->section('Autorização no container');

        if (!$this->container($client)) {
            return $this->finish();
        }

        if ($this->option('verify')) {
            $this->section('Leitura completa por formato (só do Azure)');
            $this->verifyByType($verifier);
        } else {
            $this->section('1. Arquivos do banco, direto no Azure');
            [$records, $missing, $served] = $this->sampleAzure($verifier);

            if ($missing && $this->option('discover')) {
                $this->section('Onde estão os que faltam');
                $this->discover($client, $missing);
            }

            if (!$this->option('azure-only')) {
                $this->section('2. De onde o SICODE abre hoje (configuração atual)');
                $this->resolution($records, $storage, $evidences);
            }

            if ($this->option('simulate-aliases')) {
                $this->section('3. Simulação da leitura híbrida (fase 2), sem mudar nada');
                $hybrid = $storage->simulating(['local' => 'azure_local', 'public' => 'azure_public'], true);
                $this->resolution($records, $hybrid, new EvidenceFileService($hybrid, app(StorageContextResolver::class)));
            }

            $this->section('URL temporária');
            $this->temporaryUrl($disk, $adapter, $config, $served);
        }

        if ($this->option('write-test') || $this->option('write')) {
            $this->section('Escrita (blob próprio do teste)');
            $adapter->isReadOnly()
                ? $this->bad('Azure em modo somente leitura (AZURE_STORAGE_READ_ONLY=true): o teste de escrita não foi feito.')
                : $this->writeTest($disk);
        }

        return $this->finish();
    }

    private function configuration(FileStorageService $storage, array $config): void
    {
        $context  = app(StorageContextResolver::class);
        $aliases  = (array) config('sicode.storage.disk_aliases', []);
        $fallback = (bool) config('sicode.storage.local_fallback', true);
        $readOnly = (bool) ($config['read_only'] ?? false);
        $prefix   = fn (string $disk) => ((string) config("filesystems.disks.{$disk}.prefix")) ?: '(raiz)';
        $reads    = fn (string $name) => $this->safe(fn () => $storage->diskName($name));

        $this->line('  região: <comment>' . strtoupper($context->state()) . '</comment> · container: <comment>' . ($config['container'] ?: '(vazio)') . '</comment> · conta: ' . ($config['account'] ?: '(vazia)'));
        $this->line('  endpoint: ' . (($config['endpoint'] ?? '') ?: 'https://' . ($config['account'] ?? '') . '.blob.core.windows.net (padrão)'));
        $this->line('  autenticação: <comment>' . ($config['auth_mode'] ?: 'shared_key') . '</comment> · assinatura: ' . (($config['openssl_binary'] ?? '') ?: 'PHP') . ' · cache do token: ' . (($config['token_cache_store'] ?? '') ?: config('cache.default')));
        $this->line('  URL: ' . ($config['url_mode'] ?? 'proxy') . ' · somente leitura: ' . ($readOnly ? 'sim' : 'não') . ' · configuração do Laravel em cache: ' . (app()->configurationIsCached() ? 'sim' : 'não'));
        $this->line('  prefixos: azure → ' . $prefix('azure') . ' · azure_local → ' . $prefix('azure_local') . ' · azure_public → ' . $prefix('azure_public'));
        $this->line('  apelidos: ' . ($aliases ? 'local → ' . $reads('local') . ' · public → ' . $reads('public') : 'desligados') . ' · fallback local: ' . ($fallback ? 'sim' : 'não') . ' · arquivos novos: ' . $context->filesDisk() . ' · evidências novas: ' . $context->evidenceDisk());
        $this->line('  fase: <comment>' . $this->phase($aliases, $fallback, $readOnly, [$context->filesDisk(), $context->evidenceDisk()]) . '</comment>');

        if ($context->state() !== strtolower((string) config('sicode.ruleset', 'es'))) {
            $this->bad('SICODE_STORAGE_STATE (' . $context->state() . ') e SICODE_RULESET (' . config('sicode.ruleset') . ') apontam regiões diferentes.');
        }

        if (($folder = $context->pathPrefix()) !== '' && in_array($folder, array_map(fn (string $d) => basename((string) config("filesystems.disks.{$d}.prefix")), ['azure', 'azure_local']), true)) {
            $this->bad("AZURE_STORAGE_PREFIX/AZURE_STORAGE_LOCAL_PREFIX termina em '{$folder}', que já faz parte do caminho no banco: formaria {$folder}/{$folder}/. Deixe vazio.");
        }

        // Daqui em diante é a aplicação, não o Azure: com --azure-only vira só aviso.
        $app = fn (string $message) => $this->option('azure-only') ? $this->warn('  ' . $message) : $this->bad($message);

        if (!$fallback && count($aliases) < 2) {
            $app('SICODE_STORAGE_LOCAL_FALLBACK=false sem os dois apelidos: com esta configuração o SICODE se recusa a abrir e a salvar documentos. Na fase 1 use SICODE_STORAGE_LOCAL_FALLBACK=true.');
        } elseif (!$fallback && $readOnly) {
            $app('Somente leitura com SICODE_STORAGE_LOCAL_FALLBACK=false: upload novo vai dar erro. Na fase de leitura use SICODE_STORAGE_LOCAL_FALLBACK=true.');
        }

        if ($readOnly && ($storage->isReadOnly($context->filesDisk()) || $storage->isReadOnly($context->evidenceDisk()))) {
            $app('Somente leitura com SICODE_FILES_DISK/SICODE_EVIDENCE_DISK no Azure: upload novo vai dar erro. Na fase de leitura use local.');
        }

        if (!$readOnly && isset($aliases['local']) && in_array('local', [$context->filesDisk(), $context->evidenceDisk()], true)) {
            $app('Apelido ligado sem AZURE_STORAGE_READ_ONLY=true: arquivo novo com disco local será gravado no Azure.');
        }
    }

    /** @param list<string> $newFiles discos dos arquivos novos */
    private function phase(array $aliases, bool $fallback, bool $readOnly, array $newFiles): string
    {
        $both  = ($aliases['local'] ?? null) === 'azure_local' && ($aliases['public'] ?? null) === 'azure_public';
        $local = array_unique($newFiles) === ['local'];
        $azure = array_unique($newFiles) === ['azure'];

        return match (true) {
            !$aliases && $local && $fallback            => '1 (homologação isolada: o SICODE só usa o servidor)',
            $both && $local && $fallback && $readOnly   => '2 (leitura híbrida)',
            $both && $azure && $fallback && !$readOnly  => '3 (escrita no Azure, fallback local ligado)',
            $both && $azure && !$fallback && !$readOnly => '4 (documentos só no Azure)',
            default                                     => 'nenhuma das quatro fases documentadas',
        };
    }

    private function network(AzureNetworkCheck $check, string $url, string $label): void
    {
        foreach ($check->run($url) as [$ok, $message]) {
            $this->check("{$label}: {$message}", $ok, false);
        }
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
     * Cada registro é procurado SÓ no container, pelo disco e caminho gravados no banco.
     *
     * @return array{0: array<string, Collection>, 1: list<array{table: string, id: int, disk: ?string, path: string}>, 2: ?array} registros, os que não estão no Azure e um achado para testar a URL
     */
    private function sampleAzure(AzureFileVerifier $verifier): array
    {
        $toRead = max(0, (int) $this->option('read'));
        $all    = $missing = [];
        $served = null;

        foreach ($this->tables() as $table => $query) {
            $records     = $all[$table] = $this->sampleOf($query, $this->sampleSize());
            $tally       = new ProbeTally();
            $disks       = $absent = [];
            $tableErrors = 0;
            $this->count($tally, 'selected', $records->count());

            foreach ($records as $record) {
                $label = "{$table}#{$record->id}";

                if ($this->tally->broken()) {
                    $this->count($tally, 'unverified');

                    continue;
                }

                try {
                    $location = $verifier->locate($record->disk, (string) $record->path);
                    $this->count($tally, 'verified');
                } catch (Throwable $e) {
                    $this->tally->error($e, $label);
                    $tableErrors++;
                    $this->count($tally, 'unverified');

                    continue;
                }

                if ($location === null) {
                    $local = $verifier->localOriginal($record->disk, (string) $record->path);
                    $this->count($tally, 'missing');
                    $this->count($tally, $local ? 'local_only' : 'nowhere');
                    $absent[] = ['table' => $table, 'id' => $record->id, 'disk' => $record->disk, 'path' => ltrim((string) $record->path, '/'), 'local' => $local !== null];

                    continue;
                }
                $this->count($tally, 'found');
                $disks[$location['disk']] = ($disks[$location['disk']] ?? 0) + 1;
                $served ??= $location;

                if ($toRead > 0) {
                    $toRead--;

                    try {
                        $stream = Storage::disk($location['disk'])->readStream($location['path']);
                        $bytes  = strlen((string) fread($stream, 1024));
                        fclose($stream);
                        $this->count($tally, 'read');
                        $this->line("    leu {$label} do Azure: {$bytes} de {$location['size']} bytes, container {$location['container']}");
                    } catch (Throwable $e) {
                        $this->tally->error($e, "{$label} (leitura)");
                        $tableErrors++;
                    }
                }
            }
            $this->tableLine($table, $tally, $disks, $tableErrors);

            foreach (array_slice($absent, 0, 10) as $m) {
                $this->line("    ausente no Azure: #{$m['id']} disk=" . ($m['disk'] ?? 'null') . " {$m['path']} (" . ($m['local'] ? 'existe no servidor' : 'também não está no servidor') . ')');
            }
            $missing = array_merge($missing, $absent);
        }

        return [$all, $missing, $served];
    }

    private function tableLine(string $table, ProbeTally $tally, array $disks, int $errors): void
    {
        if ($tally->count('selected') === 0) {
            $this->line("  <fg=gray>–</> {$table}: nenhum registro com arquivo");

            return;
        }
        $line = "{$table}: {$tally->count('selected')} selecionados · {$tally->count('verified')} verificados no Azure · {$tally->count('found')} encontrados"
            . ($disks ? ' (' . $this->pairs($disks) . ')' : '') . " · {$tally->count('missing')} ausentes · {$errors} com erro · {$tally->count('unverified')} não verificados";

        // Nenhum achado, erro ou arquivo perdido nunca é sucesso; ausente que ainda está no servidor é só aviso.
        $failed = $errors > 0 || $tally->count('unverified') > 0 || $tally->count('found') === 0 || $tally->count('nowhere') > 0;
        $failed ? $this->bad($line) : ($tally->count('missing') > 0 ? $this->line('  <fg=yellow>!</> ' . $line) : $this->ok($line));
    }

    /**
     * De onde o SICODE abriria cada registro com o serviço recebido (o real ou o simulado). Não conta como leitura do Azure.
     *
     * @param array<string, Collection> $all
     */
    private function resolution(array $all, FileStorageService $storage, EvidenceFileService $evidences): void
    {
        $names = [
            FileStorageService::FROM_REMOTE      => 'Azure',
            FileStorageService::FROM_LOCAL       => 'servidor',
            FileStorageService::FROM_FALLBACK    => 'servidor, por fallback (ausente no Azure)',
            FileStorageService::FROM_NEWER_LOCAL => 'servidor, por ser mais novo que o do Azure',
            FileStorageService::FROM_PENDING     => 'servidor, aguardando envio ao Azure',
        ];
        $tally = new ProbeTally();

        foreach ($all as $table => $records) {
            if ($records->isEmpty()) {
                continue;
            }
            $sources = [];
            $bad     = 0;
            $skipped = 0;

            foreach ($records as $record) {
                if ($tally->broken()) {
                    $skipped++;

                    continue;
                }

                try {
                    $location = $record instanceof EvidenceFile ? $evidences->location($record) : $storage->location(new File(['path' => $record->path, 'disk' => $record->disk]));
                    $tally->add('verified');
                    $source           = $location ? $names[$location[2]] : 'não abre (não existe)';
                    $sources[$source] = ($sources[$source] ?? 0) + 1;
                    $bad += $location ? 0 : 1;
                } catch (Throwable $e) {
                    $tally->error($e, "{$table}#{$record->id}");
                    $sources['erro'] = ($sources['erro'] ?? 0) + 1;
                    $bad++;
                }
            }

            if ($skipped > 0) {
                $sources['não avaliados'] = $skipped;
            }
            $bad + $skipped > 0 ? $this->bad("{$table}: " . $this->pairs($sources)) : $this->ok("{$table}: " . $this->pairs($sources));
        }
        $this->errorGroups($tally);
    }

    /**
     * Tabelas com arquivo, só com as colunas usadas. O Jurídico trata disco vazio como `public`.
     *
     * @return array<string, \Illuminate\Database\Eloquent\Builder>
     */
    private function tables(): array
    {
        $tables = ['files' => File::query(), 'evidence_files' => EvidenceFile::query(), 'legal_demand_files' => LegalDemandFile::query()];

        return array_filter($tables, fn ($query, string $table) => $table === 'files' || Schema::hasTable($table), ARRAY_FILTER_USE_BOTH);
    }

    private function verifyPath(AzureFileVerifier $verifier, string $path): void
    {
        foreach ($this->tables() as $table => $query) {
            if ($record = $query->select(self::COLUMNS)->where('path', $path)->first()) {
                $this->verifyOne($verifier, "{$table}#{$record->id}", $this->originalDisk($record), $path, $record);

                return;
            }
        }
        $this->line('  Sem registro no banco com esse caminho: conferindo só o Azure.');
        $this->verifyOne($verifier, 'caminho informado', 'local', $path);
    }

    private function verifyByType(AzureFileVerifier $verifier): void
    {
        $perType = min(20, max(1, (int) $this->option('per-type')));
        $checked = 0;

        foreach ($this->tables() as $table => $query) {
            $byType = $this->sampleOf($query, $this->sampleSize())->groupBy(fn ($f) => strtolower(pathinfo((string) $f->path, PATHINFO_EXTENSION)) ?: 'sem extensão');

            foreach ($byType as $records) {
                foreach ($this->spread($records, $perType) as $record) {
                    $this->verifyOne($verifier, "{$table}#{$record->id}", $record->disk, (string) $record->path, $record);
                    $checked++;
                }
            }
        }
        $checked === 0
            ? $this->warn('  Nenhum arquivo no banco para conferir.')
            : $this->line("  {$checked} arquivo(s) escolhidos: até {$perType} por formato, de uma amostra de {$this->sampleSize()} por tabela.");
    }

    private function verifyOne(AzureFileVerifier $verifier, string $label, ?string $disk, string $path, $record = null): void
    {
        $this->tally->add('selected');

        if ($this->tally->broken()) {
            $this->tally->add('unverified');

            return;
        }

        try {
            $location = $verifier->locate($disk, $path);
        } catch (Throwable $e) {
            $this->tally->error($e, $label);
            $this->tally->add('unverified');
            $this->bad("{$label}: não verificado, erro de " . AzureFailure::describe($e)[0]);

            return;
        }
        $this->tally->add('verified');

        if ($location === null) {
            $local = $verifier->localOriginal($disk, $path);
            $this->tally->add('missing');
            $this->tally->add($local ? 'local_only' : 'nowhere');
            $this->bad("{$label} (disk=" . ($disk ?? 'null') . ") não está no Azure: {$path} (" . ($local ? "existe no servidor, disco {$local['disk']}" : 'também não está no servidor') . ')');

            return;
        }
        $this->tally->add('found');

        try {
            $size   = $record?->getRawOriginal('size');
            $result = $verifier->verify($location, $disk, $path, $record?->getRawOriginal('sha256'), is_numeric($size) ? (int) $size : null);
        } catch (Throwable $e) {
            $this->tally->error($e, "{$label} (leitura)");
            $this->bad("{$label}: está no Azure, mas a leitura falhou por erro de " . AzureFailure::describe($e)[0]);

            return;
        }
        $this->tally->add('read');
        $this->tally->add([AzureFileVerifier::INTACT => 'intact', AzureFileVerifier::DIVERGENT => 'divergent', AzureFileVerifier::NO_REFERENCE => 'no_reference'][$result['state']]);

        match ($result['state']) {
            AzureFileVerifier::INTACT    => $this->ok("{$label} lido do Azure: íntegro"),
            AzureFileVerifier::DIVERGENT => $this->bad("{$label} lido do Azure, com divergência"),
            default                      => $this->line("  <fg=yellow>!</> {$label} lido do Azure, sem referência: não há SHA-256 no banco nem original no servidor para comparar"),
        };
        $checks = collect($result['checks'])->map(fn (?bool $ok, string $name) => $name . ': ' . match ($ok) {
            true    => 'ok',
            false   => 'DIVERGE',
            default => 'sem referência',
        })->implode(' · ');
        $this->line('    registro: disk=' . ($disk ?? 'null') . " {$path}");
        $this->line("    origem: Azure, {$location['container']}/{$location['key']} (disco {$location['disk']}, prefixo " . (config("filesystems.disks.{$location['disk']}.prefix") ?: '(raiz)') . ')');
        $this->line('    original no servidor: ' . ($result['local'] ? "disco {$result['local']['disk']}" : 'não existe mais'));
        $this->line("    {$result['bytes']} bytes · tipo no Azure: " . ($location['mime'] ?: '—') . " · tipo pelo conteúdo: {$result['mime']}");
        $this->line("    SHA-256: {$result['sha256']}");
        $this->line("    {$checks}");

        if ($result['state'] === AzureFileVerifier::DIVERGENT && $result['local'] && $result['local']['modified'] > $location['modified']) {
            $this->line('    O arquivo do servidor foi alterado depois da cópia para o Azure: copie-o de novo (na leitura híbrida o SICODE abre o do servidor).');
        }
    }

    /** Disco gravado no registro; no Jurídico, vazio vale `public`. */
    private function originalDisk($record): ?string
    {
        return $record instanceof LegalDemandFile ? $record->storageDisk() : $record->disk;
    }

    private function sampleSize(): int
    {
        return min(self::MAX_SAMPLE, max(2, (int) $this->option('sample')));
    }

    /** Soma na tabela e no total. */
    private function count(ProbeTally $tally, string $counter, int $by = 1): void
    {
        $tally->add($counter, $by);
        $this->tally->add($counter, $by);
    }

    /** @param array<string, int> $counts */
    private function pairs(array $counts): string
    {
        return implode(' · ', array_map(fn (string $name, int $n) => "{$name}: {$n}", array_keys($counts), $counts));
    }

    /** Do mais antigo ao mais novo, em intervalos iguais: os mais novos podem ser posteriores à cópia para o Azure. */
    private function spread(Collection $records, int $take): Collection
    {
        $sorted = $records->sortBy('id')->values();
        $last   = $sorted->count() - 1;

        return $last < $take ? $sorted->take($take) : collect(range(0, $take - 1))->map(fn (int $i) => $sorted[$take === 1 ? 0 : intdiv($i * $last, $take - 1)]);
    }

    private function sampleOf($query, int $sample): Collection
    {
        $half = intdiv($sample, 2);
        $base = (clone $query)->select(self::COLUMNS)->whereNotNull('path')->where('path', '!=', '');

        return (clone $base)->latest('id')->limit($half)->get()
            ->merge((clone $base)->oldest('id')->limit($sample - $half)->get())
            ->unique('id')->values()->each(fn ($record) => $record->disk = $this->originalDisk($record));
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
            foreach ($prefixes as $prefix) {
                foreach (MigratedPath::variants($m['path']) as $path) {
                    $folder = $prefix === '' ? '' : trim($prefix, '/') . '/';

                    if ($folder !== '' && str_starts_with($path, $folder)) {
                        continue; // formaria public/public/…
                    }

                    try {
                        $exists = $client->properties($folder . $path) !== null;
                    } catch (Throwable $e) {
                        $this->bad('procura interrompida: ' . $e->getMessage());

                        break 3;
                    }

                    if ($exists) {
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

    /**
     * Gerar o endereço e servir o conteúdo são provas diferentes: aqui se gera a URL, confere-se a assinatura e, se houver
     * arquivo achado na amostra, pede-se a primeira faixa ao mesmo código que atende a rota.
     *
     * @param array{disk: string, path: string, size: int}|null $served
     */
    private function temporaryUrl($disk, AzureBlobAdapter $adapter, array $config, ?array $served): void
    {
        $sas  = ($config['url_mode'] ?? 'proxy') === 'sas';
        $disk = $served ? Storage::disk($served['disk']) : $disk;
        $path = $served['path'] ?? '_sicode-probe-url-inexistente.txt';

        try {
            $url = $disk->temporaryUrl($path, now()->addMinutes(5));
        } catch (Throwable $e) {
            $this->bad('URL temporária não gerada: ' . $e->getMessage());

            return;
        }
        $this->ok(($sas ? 'endereço gerado, SAS direta só de leitura (sp=r): ' : 'endereço gerado, rota autenticada do SICODE (modo proxy, sem SAS): ') . $this->redact($url));

        if (!$sas) {
            $this->check('assinatura e validade do endereço', URL::hasValidSignature(Request::create($url)));
        }

        if (!$served) {
            $this->line('  Conteúdo não conferido: nenhum arquivo da amostra foi achado no Azure.');

            return;
        }

        try {
            $this->check('conteúdo servido pelo SICODE em fluxo, com Range (206)', $this->serves($disk, $served));
        } catch (Throwable $e) {
            $this->bad('conteúdo não servido: ' . $e->getMessage());
        }
        $this->line('  Login, permissões, PHP-FPM e Apache só se conferem no navegador.');
    }

    private function serves($disk, array $served): bool
    {
        $length = min(1024, (int) $served['size']);

        if ($length === 0) {
            return true;
        }
        $response = FileResponder::make($disk, $served['path'], basename($served['path']), request: Request::create('/', 'GET', server: ['HTTP_RANGE' => 'bytes=0-' . ($length - 1)]));
        ob_start();

        try {
            $response->sendContent();
        } finally {
            $body = (string) ob_get_clean();
        }

        return $response->getStatusCode() === 206 && strlen($body) === $length && $response->headers->get('Content-Type') !== null && $response->headers->get('Content-Disposition') !== null;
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

    private function check(string $label, bool $ok, bool $explain = true): void
    {
        $ok ? $this->ok($label) : $this->bad($label . ($explain ? ': falhou' : ''));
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
        if ($this->tally->count('selected') > 0) {
            $this->section('Resumo (Azure)');
            $rows = [];

            foreach (ProbeTally::LABELS as $counter => $label) {
                $rows[] = [$label, $this->tally->count($counter)];
            }

            foreach (AzureFailure::KINDS as $kind) {
                $rows[] = [$kind === AzureFailure::UNEXPECTED ? 'Erros inesperados' : "Erros de {$kind}", $this->tally->errorCount($kind)];
            }
            $this->table(['Métrica', 'Total'], $rows);
            $this->errorGroups($this->tally);
        }
        $this->newLine();

        if ($this->tally->blockedByConfiguration()) {
            $this->line('<fg=red>Configuração inválida: nenhum registro pôde ser verificado.</>');

            return self::INVALID;
        }
        $this->problems === 0 ? $this->line('<fg=green>Sem problemas.</>') : $this->line("<fg=yellow>{$this->problems} ponto(s) a conferir acima.</>");

        return $this->problems === 0 ? self::SUCCESS : self::FAILURE;
    }

    /** Erros iguais aparecem uma vez, com a quantidade e alguns exemplos. */
    private function errorGroups(ProbeTally $tally): void
    {
        foreach ($tally->groups() as $group) {
            $this->bad('erro ' . ($group['kind'] === AzureFailure::UNEXPECTED ? '' : 'de ') . "{$group['kind']} ({$group['count']}×): {$group['message']}");
            $this->line('    exemplos: ' . implode(', ', $group['examples']));
        }

        if ($tally->broken()) {
            $this->line('  Parou após falhas seguidas de credencial, permissão ou rede: os demais registros ficaram sem verificar.');
        }
    }

    private function safe(callable $fn): string
    {
        try {
            return (string) $fn();
        } catch (Throwable) {
            return 'bloqueado (fallback desligado sem apelido)';
        }
    }

    /** Esconde a assinatura (sig/signature) da URL. */
    private function redact(string $url): string
    {
        return (string) preg_replace('/((?:sig|signature)=)[^&]+/', '$1***', $url);
    }
}
