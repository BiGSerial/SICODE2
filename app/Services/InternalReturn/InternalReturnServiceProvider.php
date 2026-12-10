<?php

namespace App\Services\InternalReturn;

use App\Observers\AuditObserver;
use App\Services\InternalReturn\Contracts\{InternalReturnQuery, InternalReturns};
use App\Services\InternalReturn\Models\{DestinationSetting, OriginSetting, RequestType, RouteRule};
use App\Services\InternalReturn\Support\{InternalReturnOrigins, InternalReturnSettings};
use Illuminate\Support\ServiceProvider;

/**
 * Módulo de Retorno Interno (docs/ri/PLANO_RI.md).
 */
class InternalReturnServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(InternalReturnOrigins::class, fn ($app) => new InternalReturnOrigins($app, (array) config('internal_returns.origins', [])));
        // Memo de leitura por requisição/job (o worker de fila é longo: singleton ficaria velho).
        $this->app->scoped(InternalReturnSettings::class);
        $this->app->bind(InternalReturns::class, InternalReturnService::class);
        $this->app->bind(InternalReturnQuery::class, InternalReturnQueryService::class);
    }

    public function boot(): void
    {
        // Toda alteração da configuração fica na auditoria (autor, antes e depois).
        foreach ([OriginSetting::class, DestinationSetting::class, RouteRule::class, RequestType::class] as $model) {
            $model::observe(AuditObserver::class);
        }
    }
}
