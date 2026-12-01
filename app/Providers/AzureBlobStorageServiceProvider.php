<?php

namespace App\Providers;

use App\Services\Files\Azure\Auth\AzureBlobAuthFactory;
use App\Services\Files\Azure\{AzureBlobAdapter, AzureBlobClient, UserDelegationKeys};
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\{Cache, Storage, URL};
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use League\Flysystem\Filesystem;

/**
 * Driver `azure-blob` dos discos do Laravel (config/filesystems.php: `azure`, `azure_local`, `azure_public`), pela API
 * REST do Blob, sem SDK. Autenticação por AZURE_STORAGE_AUTH_MODE (shared_key | service_principal_certificate |
 * managed_identity), sem fallback entre modos. O cliente só é montado quando o disco é usado: sem as variáveis o
 * sistema sobe normalmente e só o disco Azure falha. Ver docs/storage/AZURE_BLOB.md.
 */
class AzureBlobStorageServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Storage::extend('azure-blob', function ($app, array $config) {
            $account = (string) ($config['account'] ?? '');
            $auth    = (new AzureBlobAuthFactory(Cache::store(), $app['encrypter'], public_path()))->make($config);

            $client = new AzureBlobClient(
                $account,
                $auth,
                (string) ($config['container'] ?? ''),
                (string) (($config['endpoint'] ?? '') ?: 'https://' . $account . '.blob.core.windows.net'),
                delegationKeys: new UserDelegationKeys(Cache::store(), $app['encrypter'], (int) ($config['delegation_key_ttl'] ?? 86400)),
            );

            $adapter = new AzureBlobAdapter(
                $client,
                (string) ($config['prefix'] ?? ''),
                (int) ($config['url_ttl'] ?? 3600),
                proxyUrl: AzureBlobStorageServiceProvider::proxyUrl($config),
            );

            // `prefix` já é tratado pelo adaptador; não repassar ao Flysystem (o Laravel tentaria o PathPrefixedAdapter).
            unset($config['prefix']);

            return new FilesystemAdapter(new Filesystem($adapter, $config), $adapter, $config);
        });
    }

    /** Modo `proxy`: URL assinada e autenticada do SICODE (FilesController::blob) no lugar da SAS direta. */
    public static function proxyUrl(array $config): ?\Closure
    {
        $mode = strtolower((string) ($config['url_mode'] ?? 'proxy'));

        if ($mode === 'sas') {
            return null;
        }

        if ($mode !== 'proxy') {
            throw new InvalidArgumentException("Azure: AZURE_STORAGE_URL_MODE='{$mode}' inválido (proxy ou sas).");
        }
        $disk = (string) ($config['name'] ?? '');

        if ($disk === '') {
            throw new InvalidArgumentException('Azure: o disco azure-blob precisa da chave `name` (nome do disco) para o modo proxy.');
        }

        return static function (string $path, int $ttl, array $options) use ($disk): string {
            $params = ['disk' => $disk, 'path' => $path];

            if (preg_match('/^\s*attachment\b/i', (string) ($options['ResponseContentDisposition'] ?? ''))) {
                $params['dl'] = 1;
            }

            if (preg_match('/filename="([^"]+)"/', (string) ($options['ResponseContentDisposition'] ?? ''), $m)) {
                $params['name'] = $m[1];
            }

            return URL::temporarySignedRoute('files.blob', now()->addSeconds($ttl), $params);
        };
    }
}
