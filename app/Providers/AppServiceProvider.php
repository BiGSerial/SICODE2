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

        $this->configureLivewireBaseUrl();
    }

    /**
     * Quando o app roda em subpasta (ex.: /es_qa, /sp), o Livewire precisa da raiz real da requisição
     * para achar livewire.js e para enviar as atualizações; sem isso ele usa a raiz do domínio (404).
     * Valores explícitos em config/livewire.php têm prioridade.
     */
    private function configureLivewireBaseUrl(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        $root = rtrim($this->app['request']->root(), '/');

        config([
            'livewire.asset_url' => config('livewire.asset_url') ?: $root,
            'livewire.app_url'   => config('livewire.app_url') ?: $root,
        ]);
    }
}
