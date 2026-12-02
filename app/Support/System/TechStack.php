<?php

namespace App\Support\System;

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\{Cache, DB};
use Throwable;

/**
 * Tecnologias e versões do servidor, para a página Administração → Sistema → Tecnologias e versões (só superadm,
 * `config.system.technologies`). Saiu do rodapé: versão de componente não fica exposta a qualquer usuário.
 *
 * Cada versão vem da identificação oficial do próprio componente, nunca de texto fixo: PHP_VERSION,
 * Application::VERSION, o registro do Composer (InstalledVersions), VERSION() do banco, phpversion() das extensões
 * e o package-lock.json para o que o Vite empacota. As bibliotecas carregadas no navegador são lidas no front
 * (resources/js/layout/tech-stack.js). Nada de credencial: só nomes de driver, modo e versão.
 */
class TechStack
{
    /** Pacotes PHP de destaque (os demais aparecem na lista completa). */
    private const MAIN_PACKAGES = [
        'laravel/framework'        => 'Laravel',
        'livewire/livewire'        => 'Livewire',
        'nesbot/carbon'            => 'Carbon',
        'guzzlehttp/guzzle'        => 'Guzzle',
        'league/flysystem'         => 'Flysystem',
        'maatwebsite/excel'        => 'Laravel Excel',
        'phpoffice/phpspreadsheet' => 'PhpSpreadsheet',
        'barryvdh/laravel-dompdf'  => 'Laravel DomPDF',
        'dompdf/dompdf'            => 'Dompdf',
        'laravel/sanctum'          => 'Sanctum',
        'symfony/http-foundation'  => 'Symfony HttpFoundation',
        'monolog/monolog'          => 'Monolog',
        'pestphp/pest'             => 'Pest (desenvolvimento)',
        'phpunit/phpunit'          => 'PHPUnit (desenvolvimento)',
    ];

    /** Dependências do front-end empacotadas pelo Vite, lidas do package-lock.json. */
    private const MAIN_FRONTEND = ['vite', 'laravel-vite-plugin', 'vue', 'bootstrap', 'sass', 'axios', '@popperjs/core', 'chart.js', 'apexcharts', 'sweetalert2'];

    /** @return array<int, array{key: string, name: string, version: string}> */
    public static function server(): array
    {
        $items = [
            ['key' => 'php', 'name' => 'PHP', 'version' => PHP_VERSION],
            ['key' => 'laravel', 'name' => 'Laravel', 'version' => Application::VERSION],
            ['key' => 'livewire', 'name' => 'Livewire', 'version' => self::package('livewire/livewire')],
        ];

        if ($database = self::database()) {
            $items[] = ['key' => 'database'] + $database;
        }

        return array_values(array_filter($items, fn ($item) => filled($item['version'])));
    }

    public static function package(string $name): ?string
    {
        try {
            $version = InstalledVersions::getPrettyVersion($name);
        } catch (Throwable) {
            return null;
        }

        return $version ? ltrim($version, 'v') : null;
    }

    /**
     * "10.5.16-MariaDB-log" -> MariaDB 10.5.16. Cacheado por 1 h; a chave leva a conexão para ES e SP não se
     * misturarem num cache compartilhado.
     *
     * @return array{name: string, version: string}|null
     */
    public static function database(?string $connectionName = null): ?array
    {
        try {
            $connection = DB::connection($connectionName);
            $raw        = Cache::remember(
                'tech-stack:db-version:' . $connection->getName() . ':' . $connection->getDatabaseName(),
                now()->addHour(),
                fn () => (string) $connection->selectOne('select version() as v')->v,
            );
        } catch (Throwable) {
            return null;
        }

        $isMaria = stripos($raw, 'mariadb') !== false;
        preg_match('/^\d+(\.\d+)*/', $raw, $m);

        return [
            'name'    => $isMaria ? 'MariaDB' : ($connection->getDriverName() === 'mysql' ? 'MySQL' : $connection->getDriverName()),
            'version' => $m[0] ?? $raw,
        ];
    }

    /**
     * Tudo o que a página mostra, por seção.
     *
     * @return array<string, mixed>
     */
    public static function report(?string $webServer = null): array
    {
        return [
            'application' => self::application(),
            'runtime'     => self::runtime($webServer),
            'main'        => self::mainPackages(),
            'databases'   => self::databases(),
            'services'    => self::services(),
            'frontend'    => self::frontend(),
            'extensions'  => self::extensions(),
            'packages'    => self::allPackages(),
        ];
    }

    /** @return array<int, array{label: string, value: string, tone?: string, hint?: string}> */
    private static function application(): array
    {
        $debug = (bool) config('app.debug');

        return [
            ['label' => 'SICODE', 'value' => self::appVersion() ?? '—'],
            ['label' => 'Ambiente', 'value' => (string) config('app.env')],
            ['label' => 'Modo de depuração', 'value' => $debug ? 'Ligado' : 'Desligado', 'tone' => $debug && app()->isProduction() ? 'red' : ($debug ? 'amber' : 'green'), 'hint' => 'Em produção deve ficar desligado (APP_DEBUG=false): ligado, mostra detalhes internos nas telas de erro.'],
            ['label' => 'Região', 'value' => strtoupper((string) config('sicode.ruleset'))],
            ['label' => 'Fuso horário', 'value' => (string) config('app.timezone')],
            ['label' => 'Idioma', 'value' => (string) config('app.locale')],
            ['label' => 'Cache de configuração', 'value' => app()->configurationIsCached() ? 'Sim' : 'Não'],
            ['label' => 'Cache de rotas', 'value' => app()->routesAreCached() ? 'Sim' : 'Não'],
        ];
    }

    /** @return array<int, array{label: string, value: string, tone?: string, hint?: string}> */
    private static function runtime(?string $webServer): array
    {
        $opcache = function_exists('opcache_get_status') ? (@opcache_get_status(false) ?: null) : null;

        return array_values(array_filter([
            ['label' => 'Sistema operacional', 'value' => php_uname('s') . ' ' . php_uname('r') . ' (' . php_uname('m') . ')'],
            $webServer ? ['label' => 'Servidor web', 'value' => $webServer] : null,
            ['label' => 'PHP', 'value' => PHP_VERSION . ' (' . PHP_SAPI . ')'],
            ['label' => 'OPcache', 'value' => $opcache && ($opcache['opcache_enabled'] ?? false) ? 'Ligado' . (function_exists('phpversion') && phpversion('Zend OPcache') ? ' · ' . phpversion('Zend OPcache') : '') : 'Desligado', 'tone' => $opcache && ($opcache['opcache_enabled'] ?? false) ? 'green' : 'amber'],
            ['label' => 'OpenSSL', 'value' => OPENSSL_VERSION_TEXT],
            ['label' => 'cURL', 'value' => function_exists('curl_version') ? (curl_version()['version'] ?? '—') : '—'],
            ['label' => 'Limite de memória', 'value' => (string) ini_get('memory_limit')],
            ['label' => 'Tempo máximo de execução', 'value' => ini_get('max_execution_time') . ' s'],
            ['label' => 'Upload máximo', 'value' => ini_get('upload_max_filesize') . ' (POST ' . ini_get('post_max_size') . ')'],
        ]));
    }

    /** @return array<int, array{name: string, package: string, version: string}> */
    private static function mainPackages(): array
    {
        $rows = [];

        foreach (self::MAIN_PACKAGES as $package => $name) {
            if ($version = self::package($package)) {
                $rows[] = ['name' => $name, 'package' => $package, 'version' => $version];
            }
        }

        return $rows;
    }

    /**
     * Conexões configuradas. Só a padrão é consultada (versão); as do SQL Server são externas e têm tela própria
     * (Saúde do SQL Server): consultá-las aqui travaria a página quando um servidor estiver fora.
     *
     * @return array<int, array{connection: string, driver: string, server: string, default: bool}>
     */
    private static function databases(): array
    {
        $default = (string) config('database.default');
        $rows    = [];

        foreach ((array) config('database.connections') as $name => $config) {
            $driver = (string) ($config['driver'] ?? '');

            if ($name !== $default && !in_array($driver, ['sqlsrv'], true)) {
                continue;
            }
            $db     = $name === $default ? self::database($name) : null;
            $rows[] = [
                'connection' => (string) $name,
                'driver'     => $driver,
                'server'     => $db ? "{$db['name']} {$db['version']}" : ($name === $default ? 'indisponível' : 'externo (ver Saúde do SQL Server)'),
                'default'    => $name === $default,
            ];
        }

        return $rows;
    }

    /** @return array<int, array{label: string, value: string}> */
    private static function services(): array
    {
        $files = (string) config('sicode.storage.files_disk_by_state.' . strtolower((string) config('sicode.storage.state', 'es')), 'local');
        $azure = (array) config('filesystems.disks.azure', []);
        $rows  = [
            ['label' => 'Cache', 'value' => (string) config('cache.default')],
            ['label' => 'Fila', 'value' => (string) config('queue.default')],
            ['label' => 'Sessão', 'value' => (string) config('session.driver')],
            ['label' => 'E-mail', 'value' => (string) config('mail.default')],
            ['label' => 'Disco padrão', 'value' => (string) config('filesystems.default')],
            ['label' => 'Arquivos (documentos)', 'value' => $files . ' (driver ' . (string) config("filesystems.disks.{$files}.driver", '?') . ')'],
        ];

        if (($azure['account'] ?? null) || str_starts_with($files, 'azure') || config('sicode.storage.disk_aliases')) {
            $rows[] = ['label' => 'Azure Blob', 'value' => 'autenticação ' . ($azure['auth_mode'] ?? 'shared_key') . ' · URL ' . ($azure['url_mode'] ?? 'proxy') . ' · fallback local ' . (config('sicode.storage.local_fallback', true) ? 'sim' : 'não')];
        }

        return $rows;
    }

    /** @return array<int, array{name: string, version: string}> */
    private static function frontend(): array
    {
        $lock = base_path('package-lock.json');
        $data = is_file($lock) ? json_decode((string) file_get_contents($lock), true) : null;
        $rows = [];

        foreach (self::MAIN_FRONTEND as $name) {
            $version = $data['packages']["node_modules/{$name}"]['version'] ?? $data['dependencies'][$name]['version'] ?? null;

            if ($version) {
                $rows[] = ['name' => $name, 'version' => (string) $version];
            }
        }

        return $rows;
    }

    /** @return array<int, array{name: string, version: string}> */
    private static function extensions(): array
    {
        $rows = array_map(fn (string $ext) => ['name' => $ext, 'version' => (string) (phpversion($ext) ?: '—')], get_loaded_extensions());
        usort($rows, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

        return $rows;
    }

    /** @return array<int, array{package: string, version: string, dev: bool}> */
    private static function allPackages(): array
    {
        $rows = [];

        try {
            foreach (InstalledVersions::getAllRawData() as $data) {
                foreach ($data['versions'] ?? [] as $package => $info) {
                    if (isset($rows[$package]) || !isset($info['pretty_version']) || ($info['type'] ?? '') === 'metapackage' || $package === ($data['root']['name'] ?? null)) {
                        continue;
                    }
                    $rows[$package] = ['package' => $package, 'version' => ltrim((string) $info['pretty_version'], 'v'), 'dev' => (bool) ($info['dev_requirement'] ?? false)];
                }
            }
        } catch (Throwable) {
            return [];
        }
        ksort($rows);

        return array_values($rows);
    }

    private static function appVersion(): ?string
    {
        $file = base_path('appver.json');
        $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($data) && isset($data['appver']) ? (string) $data['appver'] : null;
    }
}
