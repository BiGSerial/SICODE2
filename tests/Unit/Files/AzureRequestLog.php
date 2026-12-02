<?php

declare(strict_types = 1);

namespace Tests\Unit\Files;

use Psr\Http\Message\RequestInterface;

/** Registro das requisições enviadas ao MockHandler (AzureRestAuthTest). Arquivo próprio para o autoload PSR-4. */
final class AzureRequestLog
{
    /** @var list<RequestInterface> */
    public array $requests = [];
}
