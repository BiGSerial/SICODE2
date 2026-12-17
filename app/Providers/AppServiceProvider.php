<?php

namespace App\Providers;

use App\Models\{CancellationRequest, Form, Production, ProtestJob, Reclaim};
use App\Notifications\Channels\IdempotentDatabaseChannel;
use App\Observers\{AuditObserver, ClosureOrderStateObserver, ClosureReclaimObserver, FormObserver, ProtestJobObserver};
use App\Repositories\SurveyRepository;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DatabaseChannel::class, IdempotentDatabaseChannel::class);

        $this->app->bind(SurveyRepository::class, function ($app) {
            return new SurveyRepository();
        });

        // Por requisição: a primeira falha do armazenamento vale para as consultas seguintes da mesma página.
        $this->app->scoped(\App\Services\Files\StorageOutage::class);

        // Uma instância por requisição: a regra de auto-atribuição é consultada a cada render da lista (memo da liberação individual).
        $this->app->scoped(\App\Services\SelfAssign\SelfAssignPolicy::class);

        // Trava da Qualidade nas listas de despacho: memo das Notas com processo aberto, por requisição.
        $this->app->scoped(\App\Services\Quality\QualityDispatchLock::class);

        // Pedido de RI nas listas de atividade: uma consulta por página.
        $this->app->scoped(\App\Services\Production\ActivityInternalReturns::class);

        // Conclusões das atividades: uma consulta por requisição.
        $this->app->scoped(\App\Support\Conclusions\Conclusions::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Production::observe(AuditObserver::class);
        CancellationRequest::observe(AuditObserver::class);
        Form::observe(FormObserver::class);
        ProtestJob::observe(ProtestJobObserver::class);
        Reclaim::observe(ClosureReclaimObserver::class);
        \App\Models\Closure\ClosureOrderState::observe(ClosureOrderStateObserver::class);

    }
}
