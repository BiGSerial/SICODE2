<?php

// Base dos discos Azure Blob. AZURE_STORAGE_AUTH_MODE: shared_key | service_principal_certificate (ou `certificate`) |
// managed_identity. Nomes curtos aceitos: AZURE_STORAGE_AUTH_METHOD, AZURE_CERT_PATH, AZURE_KEY_PATH, AZURE_TOKEN_REFRESH_MARGIN.
// (sem fallback entre modos). AZURE_STORAGE_URL_MODE: proxy (rota autenticada do SICODE) | sas (URL direta do Blob).
$azureBlob = [
    'driver'    => 'azure-blob',
    'auth_mode' => env('AZURE_STORAGE_AUTH_METHOD') ?: env('AZURE_STORAGE_AUTH_MODE', 'shared_key'),
    'account'   => env('AZURE_STORAGE_ACCOUNT'),
    'container' => env('AZURE_STORAGE_CONTAINER'),
    'endpoint'  => env('AZURE_STORAGE_ENDPOINT'),
    // shared_key
    'key' => env('AZURE_STORAGE_KEY'),
    // service_principal_certificate
    'tenant_id'                     => env('AZURE_TENANT_ID'),
    'client_id'                     => env('AZURE_CLIENT_ID'),
    'client_certificate_path'       => env('AZURE_CLIENT_CERTIFICATE_PATH') ?: env('AZURE_CERT_PATH'),
    'client_private_key_path'       => env('AZURE_CLIENT_PRIVATE_KEY_PATH') ?: env('AZURE_KEY_PATH'),
    'client_private_key_passphrase' => env('AZURE_CLIENT_PRIVATE_KEY_PASSPHRASE'),
    'client_assertion_alg'          => env('AZURE_CLIENT_ASSERTION_ALG', 'PS256'),
    // vazio = PS256 no próprio PHP; preenchido = assina com este executável (o homologado: /usr/local/ssl/bin/openssl)
    'openssl_binary' => env('AZURE_OPENSSL_BINARY'),
    'authority_host' => env('AZURE_AUTHORITY_HOST', 'https://login.microsoftonline.com'),
    // managed_identity (App Service define IDENTITY_ENDPOINT/IDENTITY_HEADER; sem eles, IMDS da VM)
    'managed_identity_client_id' => env('AZURE_MANAGED_IDENTITY_CLIENT_ID'),
    'identity_endpoint'          => env('IDENTITY_ENDPOINT'),
    'identity_header'            => env('IDENTITY_HEADER'),
    // URLs
    'url_mode'           => env('AZURE_STORAGE_URL_MODE', 'proxy'),
    'url_ttl'            => (int) env('AZURE_STORAGE_URL_TTL', 3600),
    'delegation_key_ttl' => (int) env('AZURE_STORAGE_DELEGATION_KEY_TTL', 86400),
    // token em cache: vazio = cache padrão do Laravel
    'token_cache_store'    => env('AZURE_TOKEN_CACHE_STORE'),
    'token_refresh_before' => (int) (env('AZURE_TOKEN_REFRESH_MARGIN') ?: 300),
    'connect_timeout'      => (int) (env('AZURE_STORAGE_CONNECT_TIMEOUT') ?: 10),
    'timeout'              => (int) (env('AZURE_STORAGE_TIMEOUT') ?: 60),
    // true = nada é gravado, movido ou apagado no Blob (fase só de leitura); arquivo novo vai para o disco do servidor
    'read_only' => (bool) env('AZURE_STORAGE_READ_ONLY', false),
    // falha ao gravar/ler vira exceção: com false, o Laravel devolveria false/null e o upload se perderia em silêncio
    'throw' => true,
];

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application. Just store away!
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    // Exportações são privadas e sempre são entregues por rota assinada. Ao
    // migrar o storage, aponte EXPORTS_DISK para o disco configurado (S3/Azure).
    'exports_disk' => env('EXPORTS_DISK', env('FILESYSTEM_DISK', 'local')),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Here you may configure as many filesystem "disks" as you wish, and you
    | may even configure multiple disks of the same driver. Defaults have
    | been set up for each driver as an example of the required values.
    |
    | Supported Drivers: "local", "ftp", "sftp", "s3", "azure-blob" (próprio)
    |
    */

    'disks' => [

        // 'local' => [
        //     'driver' => 'local',
        //     'root'   => storage_path('app'),
        //     'throw'  => false,
        // ],

        'local' => [
            'driver' => 'local',
            'root'   => storage_path('app'),
            'throw'  => false,

            'permissions' => [
                'file' => [
                    'public'  => 0664,
                    'private' => 0664,
                ],
                'dir' => [
                    'public'  => 02775,
                    'private' => 02775,
                ],
            ],
        ],

        'public' => [
            'driver'     => 'local',
            'root'       => storage_path('app/public'),
            'url'        => env('APP_URL') . '/storage',
            'visibility' => 'public',
            'throw'      => false,
        ],

        // Azure Blob pela API REST (driver próprio: App\Providers\AzureBlobStorageServiceProvider; docs/storage/AZURE_BLOB.md).
        // `azure`: arquivos novos (SICODE_FILES_DISK=azure). `azure_local`/`azure_public`: onde foram parar os arquivos que
        // estavam em storage/app e storage/app/public; o FileStorageService usa estes no lugar de `local`/`public` quando
        // SICODE_STORAGE_ALIAS_LOCAL/PUBLIC apontam para eles. O prefixo é a pasta dentro do container.
        'azure'        => $azureBlob + ['name' => 'azure', 'prefix' => env('AZURE_STORAGE_PREFIX', '')],
        'azure_local'  => $azureBlob + ['name' => 'azure_local', 'prefix' => env('AZURE_STORAGE_LOCAL_PREFIX', '')],
        'azure_public' => $azureBlob + ['name' => 'azure_public', 'prefix' => env('AZURE_STORAGE_PUBLIC_PREFIX', 'public')],

        // Documentos esperando o Azure voltar (App\Services\Files\PendingUploads). Faz parte dos dados: não limpar nem apagar no deploy.
        'azure_pending' => [
            'driver'      => 'local',
            'root'        => storage_path('app/azure-pending'),
            'throw'       => false,
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0664],
                'dir'  => ['public' => 02775, 'private' => 02775],
            ],
        ],

        's3' => [
            'driver'                  => 's3',
            'key'                     => env('AWS_ACCESS_KEY_ID'),
            'secret'                  => env('AWS_SECRET_ACCESS_KEY'),
            'region'                  => env('AWS_DEFAULT_REGION'),
            'bucket'                  => env('AWS_BUCKET'),
            'url'                     => env('AWS_URL'),
            'endpoint'                => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw'                   => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

    'download_batch_ttl_hours' => env('FILES_DOWNLOAD_BATCH_TTL_HOURS', 24),

];
