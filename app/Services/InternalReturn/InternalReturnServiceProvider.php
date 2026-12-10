<?php

namespace App\Services\InternalReturn;

use App\Observers\AuditObserver;
use App\Services\InternalReturn\Models\{DestinationSetting, OriginSetting, RequestType, RouteRule};
use App\Services\InternalReturn\Support\{InternalReturnOrigins, InternalReturnSettings};
use Illuminate\Support\ServiceProvider;

/**
 * Módulo de Retorno Interno (docs/ri/PLANO_RI.md).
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
        // Memo de leitura por requisição/job (o worker de fila é longo: singleton ficaria velho).
        $this->app->scoped(InternalReturnSettings::class);
    }

    public function boot(): void
    {
        // Toda alteração da configuração fica na auditoria (autor, antes e depois).
        foreach ([OriginSetting::class, DestinationSetting::class, RouteRule::class, RequestType::class] as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}
