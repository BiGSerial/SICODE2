<?php

namespace App\Observers;

use App\Models\Closure\ClosureOrderState;
use App\Services\Closure\ClosureInternalReturnService;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Ordem do Encerramento ganhou responsável (despacho, auto atribuição, transferência ou troca): os RIs que antecipam a obra passam para o
 * acompanhamento dele. Roda após o commit e nunca quebra a atribuição.
 */
class ClosureOrderStateObserver
{
    public function saved(ClosureOrderState $state): void
    {
        if (!$state->assigned_user_id || !($state->wasRecentlyCreated || $state->wasChanged('assigned_user_id'))) {
            return;
        }

        DB::afterCommit(function () use ($state) {
            try {
                app(ClosureInternalReturnService::class)->adoptAnticipated($state);
            } catch (Throwable $exception) {
                report($exception);
            }
        });
    }
}
