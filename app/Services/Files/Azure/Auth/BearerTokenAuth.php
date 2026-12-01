<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use Closure;
use Illuminate\Contracts\Cache\{LockProvider, Repository as Cache};
use Illuminate\Contracts\Encryption\Encrypter;
use Throwable;

/**
 * Autorização `Bearer` (Entra ID: service principal com certificado ou identidade gerenciada).
 *
 * Cache do token, em três camadas:
 *  1. memória do processo (um job/requisição não pede o token duas vezes);
 *  2. cache do Laravel (qualquer store: file, database, redis...), com o token CRIPTOGRAFADO pela APP_KEY e só
 *     array/escalar (regra do projeto para cache);
 *  3. trava (`Cache::lock`) enquanto busca um token novo, para vários workers não pedirem ao mesmo tempo. Store sem
 *     trava: busca sem ela (só custa pedidos a mais, nunca erro).
 * Renovação antecipada: o token é trocado `refreshBefore` segundos antes de vencer (padrão 5 min).
 */
final class BearerTokenAuth implements AzureBlobAuth
{
    private ?AccessToken $memory = null;

    /** @var Closure(): int */
    private readonly Closure $clock;

    public function __construct(
        private readonly string $mode,
        private readonly TokenProvider $provider,
        private readonly ?Cache $cache = null,
        private readonly ?Encrypter $encrypter = null,
        private readonly int $refreshBefore = 300,
        ?Closure $clock = null,
    ) {
        $this->clock = $clock ?? static fn (): int => time();
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function authorize(string $method, string $url, array $headers, int $contentLength): array
    {
        return ['Authorization' => 'Bearer ' . $this->token()->token];
    }

    public function invalidate(): bool
    {
        $this->memory = null;
        $this->cache?->forget($this->key());

        return true;
    }

    /** Token válido por pelo menos `refreshBefore` segundos (do cache ou novo). */
    public function token(): AccessToken
    {
        if ($this->fresh($this->memory)) {
            return $this->memory;
        }

        if ($this->fresh($cached = $this->fromCache())) {
            return $this->memory = $cached;
        }

        $fetch = function (): AccessToken {
            // outro processo pode ter renovado enquanto esperávamos a trava
            if ($this->fresh($cached = $this->fromCache())) {
                return $cached;
            }
            $token = $this->provider->fetch();
            $this->toCache($token);

            return $token;
        };

        $store = $this->cache?->getStore();

        if ($store instanceof LockProvider) {
            try {
                return $this->memory = $store->lock($this->key() . ':lock', 30)->block(15, $fetch);
            } catch (AzureAuthException $e) {
                throw $e;
            } catch (Throwable) {
                // trava indisponível ou tempo esgotado: segue sem ela
            }
        }

        return $this->memory = $fetch();
    }

    private function fresh(?AccessToken $token): bool
    {
        return $token !== null && $token->secondsLeft(($this->clock)()) > $this->refreshBefore;
    }

    private function key(): string
    {
        return 'azure-blob:token:' . hash('sha256', $this->mode . '|' . $this->provider->cacheKey());
    }

    private function fromCache(): ?AccessToken
    {
        if (!$this->cache) {
            return null;
        }

        try {
            $raw = $this->cache->get($this->key());

            if (!is_string($raw) || $raw === '') {
                return null;
            }
            $data = json_decode($this->encrypter ? $this->encrypter->decryptString($raw) : $raw, true, 3, JSON_THROW_ON_ERROR);

            return is_array($data) && is_string($data['t'] ?? null) && is_int($data['e'] ?? null) ? new AccessToken($data['t'], $data['e']) : null;
        } catch (Throwable) {
            return null; // valor corrompido ou APP_KEY trocada: busca de novo
        }
    }

    private function toCache(AccessToken $token): void
    {
        if (!$this->cache) {
            return;
        }
        $ttl = $token->secondsLeft(($this->clock)()) - $this->refreshBefore;

        if ($ttl <= 0) {
            return;
        }
        $json = json_encode(['t' => $token->token, 'e' => $token->expiresAt], JSON_THROW_ON_ERROR);

        try {
            $this->cache->put($this->key(), $this->encrypter ? $this->encrypter->encryptString($json) : $json, $ttl);
        } catch (Throwable) {
            // cache indisponível não impede o uso do token
        }
    }

    public function __debugInfo(): array
    {
        return ['mode' => $this->mode, 'cached' => $this->memory !== null];
    }
}
