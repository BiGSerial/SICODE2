<?php

namespace App\Support\System;

use Composer\InstalledVersions;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\{Cache, DB};
use Throwable;

/**
 * Versões das principais tecnologias do servidor, exibidas no rodapé (<x-layout.tech-stack />).
 *
 * Cada versão vem da identificação oficial do próprio componente, nunca de texto fixo:
 * PHP_VERSION, Application::VERSION (Laravel), o registro do Composer (InstalledVersions) para pacotes sem
 * constante de versão e VERSION() do próprio servidor de banco. As bibliotecas do navegador (Alpine, Bootstrap,
 * Chart.js) são lidas no front pela constante de cada uma (resources/js/layout/tech-stack.js).
 */
class TechStack
{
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
     * "10.5.16-MariaDB-log" -> MariaDB 10.5.16. A consulta é cacheada (o rodapé aparece em toda tela);
     * a chave leva a conexão para ES e SP não se misturarem num cache compartilhado.
     *
     * @return array{name: string, version: string}|null
     */
    public static function database(): ?array
    {
        try {
            $connection = DB::connection();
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
}
