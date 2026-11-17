<?php

namespace App\Providers;

use App\Models\{CancellationRequest, Form, Production, ProtestJob, Reclaim};
use App\Notifications\Channels\IdempotentDatabaseChannel;
use App\Observers\{AuditObserver, ClosureReclaimObserver, FormObserver, ProtestJobObserver};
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

        $this->configureLivewireBaseUrl();
    }

    /**
     * Quando o app roda em subpasta (ex.: /es_qa, /sp), o Livewire precisa da raiz real da requisição
     * para achar livewire.js; sem isso ele usa a raiz do domínio (404). Valor explícito em config/livewire.php
     * tem prioridade.
     *
     * Livewire 3: `livewire.asset_url` é a URL COMPLETA do script (no v2 era só a base). O endpoint de atualização
     * não precisa de ajuste: o v3 gera `data-update-uri` com url()->toRoute(..., false), que já inclui a subpasta.
     */
    private function configureLivewireBaseUrl(): void
    {
        if ($this->app->runningInConsole()) {
            return;
        }

        $root = rtrim($this->app['request']->root(), '/');

        config([
            'livewire.asset_url' => config('livewire.asset_url') ?: $root . '/livewire/livewire.js',
        ]);
    }
}
