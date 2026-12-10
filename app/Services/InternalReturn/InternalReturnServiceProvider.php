<?php

namespace App\Services\InternalReturn;

use App\Services\InternalReturn\Support\InternalReturnOrigins;
use Illuminate\Support\ServiceProvider;

/**
 * Módulo de Retorno Interno (docs/ri/PLANO_RI.md).
 *
 * Fase 0: só o registro de origens. As implementações de InternalReturns/InternalReturnQuery
 * entram na Fase 2; até lá, nada no sistema muda de comportamento.
 */
class InternalReturnServiceProvider extends ServiceProvider
{
    /**
     * Origens existentes no código. Cada origem migrada (Fase 3) entra aqui com a sua classe
     * InternalReturnOrigin, que mora no módulo dela.
     *
     * @var list<class-string<\App\Services\InternalReturn\Contracts\InternalReturnOrigin>>
     */
    public const ORIGINS = [];

    public function register(): void
    {
        $this->app->singleton(InternalReturnOrigins::class, fn ($app) => new InternalReturnOrigins($app, self::ORIGINS));
    }
}
