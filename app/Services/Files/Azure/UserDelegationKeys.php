<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Encryption\Encrypter;
use Throwable;

/**
 * Cache da User Delegation Key (usada para assinar SAS quando a autenticação é Entra ID).
 * A chave é um segredo: no cache do Laravel ela fica CRIPTOGRAFADA pela APP_KEY. Validade pedida = `validity`
 * (padrão 1 dia; o Azure aceita até 7), sempre cobrindo o fim da SAS pedida; reaproveitada enquanto cobrir.
 */
final class UserDelegationKeys
{
    /** @var array{oid: string, tid: string, start: string, expiry: string, service: string, version: string, value: string}|null */
    private ?array $memory = null;

    /** @var Closure(): int */
    private readonly Closure $clock;

    public function __construct(
        private readonly ?Cache $cache = null,
        private readonly ?Encrypter $encrypter = null,
        private readonly int $validity = 86400,
        ?Closure $clock = null,
        private readonly string $cacheScope = '',
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    /**
     * Chave que vale até pelo menos `$until` (epoch). `$fetch(startEpoch, expiryEpoch)` chama a API.
     *
     * @param  Closure(int, int): array{oid: string, tid: string, start: string, expiry: string, service: string, version: string, value: string}  $fetch
     * @return array{oid: string, tid: string, start: string, expiry: string, service: string, version: string, value: string}
     */
    public function get(string $scope, int $until, Closure $fetch): array
    {
        if ($this->covers($this->memory, $until)) {
            return $this->memory;
        }
        $cacheKey = 'azure-blob:udk:' . hash('sha256', $this->cacheScope . '|' . $scope);

        if ($this->covers($cached = $this->fromCache($cacheKey), $until)) {
            return $this->memory = $cached;
        }

        $now    = ($this->clock)();
        $expiry = min(max($now + $this->validity, $until + 300), $now + 7 * 86400 - 300);
        $key    = $fetch($now - 300, $expiry);
        $this->toCache($cacheKey, $key);

        return $this->memory = $key;
    }

    private function covers(?array $key, int $until): bool
    {
        return $key !== null && (strtotime($key['expiry']) ?: 0) >= $until + 60;
    }

    private function fromCache(string $cacheKey): ?array
    {
        if (!$this->cache) {
            return null;
        }

        try {
            $raw = $this->cache->get($cacheKey);

            if (!is_string($raw) || $raw === '') {
                return null;
            }
            $key = json_decode($this->encrypter ? $this->encrypter->decryptString($raw) : $raw, true, 3, JSON_THROW_ON_ERROR);

            return is_array($key) && isset($key['oid'], $key['tid'], $key['start'], $key['expiry'], $key['service'], $key['version'], $key['value']) ? $key : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function toCache(string $cacheKey, array $key): void
    {
        $ttl = (strtotime($key['expiry']) ?: 0) - ($this->clock)() - 120;

        if (!$this->cache || $ttl <= 0) {
            return;
        }

        try {
            $json = json_encode($key, JSON_THROW_ON_ERROR);
            $this->cache->put($cacheKey, $this->encrypter ? $this->encrypter->encryptString($json) : $json, $ttl);
        } catch (Throwable) {
        }
    }
}
