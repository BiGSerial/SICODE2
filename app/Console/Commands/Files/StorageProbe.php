<?php

namespace App\Console\Commands\Files;

use App\Models\{EvidenceFile, File};
use App\Models\Legal\LegalDemandFile;
use App\Services\Files\Azure\AzureBlobAdapter;
use App\Services\Files\{EvidenceFileService, FileStorageService};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{Schema, Storage};
use Throwable;

/**
 * Confere se o SICODE acha os arquivos no Azure Blob (docs/storage/AZURE_BLOB.md):
 *  1. conexão: lista o container e, com --write, grava/lê/apaga um arquivo de teste;
 *  2. amostra do banco (files, evidências, Jurídico): onde cada arquivo foi achado (disco real) e quais faltam;
 *  3. --discover: para os que faltam, procura o mesmo caminho em outras pastas do container e diz qual prefixo usar.
 * Só lê (o --write mexe apenas em `_sicode-probe/` do container).
 */
class StorageProbe extends Command
{
    protected $signature = 'sicode:storage-probe
        {--disk=azure : Disco Azure para o teste de conexão}
        {--sample=30 : Registros por tabela (metade mais recentes, metade mais antigos)}
        {--write : Grava, lê e apaga um arquivo de teste no container}
        {--discover : Para os que faltam, procura o caminho em outras pastas do container}
        {--prefixes= : Prefixos extras para o --discover, separados por vírgula}';

    protected $description = 'Confere a conexão com o Azure Blob e se os arquivos gravados no banco são achados pelo SICODE';

    public function handle(FileStorageService $storage, EvidenceFileService $evidences): int
    {
        $diskName = (string) $this->option('disk');

        if (!$this->connection($diskName)) {
            return self::FAILURE;
        }

        $this->newLine();
        $this->line('<info>Apelidos</info> local → ' . $storage->diskName('local') . ' · public → ' . $storage->diskName('public')
            . ' · fallback local: ' . (config('sicode.storage.local_fallback', true) ? 'sim' : 'não'));

        $missing = [];
        $sample  = max(2, (int) $this->option('sample'));

        $missing = array_merge($missing, $this->probe('files', $this->sampleOf(File::query(), $sample), fn (File $f) => $storage->exists($f) ? $storage->resolvedDiskName($f) : null));

        if (Schema::hasTable('evidence_files')) {
            $missing = array_merge($missing, $this->probe('evidence_files', $this->sampleOf(EvidenceFile::query(), $sample), fn (EvidenceFile $f) => $evidences->location($f)[0] ?? null));
        }

        if (Schema::hasTable('legal_demand_files')) {
            $missing = array_merge($missing, $this->probe('legal_demand_files', $this->sampleOf(LegalDemandFile::query(), $sample), function (LegalDemandFile $f) use ($storage) {
                $file = new File(['path' => $f->path, 'disk' => $f->storageDisk()]);

                return $storage->exists($file) ? $storage->resolvedDiskName($file) : null;
            }));
        }

        if ($missing && $this->option('discover')) {
            $this->discover($diskName, $missing);
        }

        return self::SUCCESS;
    }

    private function connection(string $diskName): bool
    {
        $this->line("<info>Conexão</info> disco '{$diskName}'");

        try {
            $disk    = Storage::disk($diskName);
            $adapter = $disk->getAdapter();

            if (!$adapter instanceof AzureBlobAdapter) {
                $this->error("O disco '{$diskName}' não usa o driver azure-blob.");

                return false;
            }

            $client = $adapter->client();
            $this->line("  conta {$client->account()} · container {$client->container()} · prefixo '" . $adapter->prefix() . "'");

            $top = [];

            foreach ($client->list('', '/', 50) as $item) {
                $top[] = ($item['type'] === 'dir' ? '[pasta] ' : '') . $item['name'];

                if (count($top) >= 15) {
                    break;
                }
            }
            $this->line('  raiz do container: ' . ($top ? implode(', ', $top) : '(vazio)'));

            if ($this->option('write')) {
                $path = '_sicode-probe/' . now()->format('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.txt';
                $body = 'sicode probe ' . now()->toIso8601String();
                $disk->put($path, $body);
                $ok  = $disk->get($path) === $body && $disk->size($path) === strlen($body);
                $url = $disk->temporaryUrl($path, now()->addMinutes(5));
                $disk->delete($path);
                $this->line('  gravar/ler/apagar: ' . ($ok && !$disk->exists($path) ? '<info>ok</info>' : '<error>falhou</error>') . ' · SAS gerada (' . strlen($url) . ' caracteres)');
            }

            return true;
        } catch (Throwable $e) {
            $this->error('  falha: ' . $e->getMessage());
            $this->line('  Confira AZURE_STORAGE_ACCOUNT, AZURE_STORAGE_KEY, AZURE_STORAGE_CONTAINER e AZURE_STORAGE_ENDPOINT (docs/storage/AZURE_BLOB.md).');

            return false;
        }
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
                $this->warn("  {$table}#{$record->id}: erro {$e->getMessage()}");
            }

            if ($disk !== null) {
                $found[$disk] = ($found[$disk] ?? 0) + 1;
            } else {
                $missing[] = ['table' => $table, 'id' => $record->id, 'disk' => $record->disk, 'path' => ltrim((string) $record->path, '/')];
            }
        }

        $summary = collect($found)->map(fn ($n, $disk) => "{$disk}: {$n}")->implode(' · ');
        $this->line(sprintf('<info>%s</info> %d conferidos · achados %s · faltando %d', $table, count($records), $summary ?: '0', count($missing)));

        foreach (array_slice($missing, 0, 10) as $m) {
            $this->line("    falta #{$m['id']} disk=" . ($m['disk'] ?? 'null') . " {$m['path']}");
        }

        return $missing;
    }

    /** @param list<array{table: string, id: int, disk: ?string, path: string}> $missing */
    private function discover(string $diskName, array $missing): void
    {
        $client   = Storage::disk($diskName)->getAdapter()->client();
        $prefixes = array_values(array_unique(array_merge(
            ['', 'public', 'app', 'app/public', 'private', 'app/private', 'storage', 'storage/app', 'storage/app/public'],
            array_filter(array_map('trim', explode(',', (string) $this->option('prefixes')))),
        )));

        $this->newLine();
        $this->line('<info>Procurando os que faltam</info> em: ' . implode(', ', array_map(fn ($p) => $p === '' ? '(raiz)' : $p, $prefixes)));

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
                        $hits[$prefix][] = "{$m['table']}#{$m['id']}";

                        continue 3;
                    }
                }
            }
        }

        if (!$hits) {
            $this->warn('  Nenhum achado nesses prefixos. Veja a raiz do container acima e rode de novo com --prefixes=pasta1,pasta2.');

            return;
        }

        foreach ($hits as $prefix => $ids) {
            $this->line('  prefixo ' . ($prefix === '' ? '(raiz)' : "'{$prefix}'") . ': ' . count($ids) . ' arquivo(s) (' . implode(', ', array_slice($ids, 0, 5)) . ')');
        }
        $this->line('  Ajuste AZURE_STORAGE_LOCAL_PREFIX / AZURE_STORAGE_PUBLIC_PREFIX conforme o disco (disk) desses registros.');
    }
}
