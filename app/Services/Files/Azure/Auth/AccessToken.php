<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

use SensitiveParameter;

/** Token de acesso do Entra ID. Nunca serializado em log: __debugInfo esconde o valor. */
final class AccessToken
{
    public function __construct(#[SensitiveParameter] public readonly string $token, public readonly int $expiresAt)
    {
    }

    public function secondsLeft(?int $now = null): int
    {
        return $this->expiresAt - ($now ?? time());
    }

    public function __debugInfo(): array
    {
        return ['token' => '***', 'expiresAt' => $this->expiresAt];
    }
}
