<?php

declare(strict_types = 1);

namespace App\Services\Files\Azure\Auth;

/** Fonte de tokens do Entra ID para o recurso https://storage.azure.com/. */
interface TokenProvider
{
    /** @throws AzureAuthException */
    public function fetch(): AccessToken;

    /** Identifica a credencial no cache (sem segredo: tenant/cliente/modo). */
    public function cacheKey(): string;
}
