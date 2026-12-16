<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

/**
 * Caminho gravado no banco → caminhos possíveis num disco. O registro manda: nenhuma pasta de região (`sp/`, `es/`) é
 * acrescentada, porque o acervo antigo fica em `arquivos/…` na raiz e só o mais novo em `sp/…`.
 */
final class MigratedPath
{
    /** @return list<string> o caminho como está e, para registros antigos, sem `storage/` ou `public/` na frente */
    public static function variants(string $path): array
    {
        $path = ltrim($path, '/');

        return array_values(array_unique(array_filter([
            $path,
            str_starts_with($path, 'storage/') ? substr($path, strlen('storage/')) : null,
            str_starts_with($path, 'public/') ? substr($path, strlen('public/')) : null,
        ], static fn (?string $p) => $p !== null && $p !== '')));
    }

    /** Tira do caminho a pasta que o disco já acrescenta, para nunca formar `public/public/…` ou `sp/sp/…`. */
    public static function withoutPrefix(string $disk, string $path): string
    {
        $prefix = trim((string) config("filesystems.disks.{$disk}.prefix"), '/');

        return $prefix !== '' && str_starts_with($path, $prefix . '/') ? substr($path, strlen($prefix) + 1) : $path;
    }
}
