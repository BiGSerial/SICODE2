<?php

namespace App\Providers;

use App\Services\Files\Azure\{AzureBlobAdapter, AzureBlobClient};
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use League\Flysystem\Filesystem;

/**
 * Driver `azure-blob` dos discos do Laravel (config/filesystems.php: `azure`, `azure_local`, `azure_public`), pela API
 * REST do Blob, sem SDK. O cliente só é montado quando o disco é usado: sem as variáveis AZURE_STORAGE_* o sistema
 * sobe normalmente e só o disco Azure falha. Ver docs/storage/AZURE_BLOB.md.
 */
class AzureBlobStorageServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Storage::extend('azure-blob', function ($app, array $config) {
            $client = new AzureBlobClient(
                (string) ($config['account'] ?? ''),
                (string) ($config['key'] ?? ''),
                (string) ($config['container'] ?? ''),
                (string) (($config['endpoint'] ?? '') ?: 'https://' . ($config['account'] ?? '') . '.blob.core.windows.net'),
            );

            $adapter = new AzureBlobAdapter($client, (string) ($config['prefix'] ?? ''), (int) ($config['url_ttl'] ?? 3600));

            // `prefix` já é tratado pelo adaptador; não repassar ao Flysystem (o Laravel tentaria o PathPrefixedAdapter).
            unset($config['prefix']);

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }
}
