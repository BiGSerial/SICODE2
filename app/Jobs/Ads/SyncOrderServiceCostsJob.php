<?php

namespace App\Jobs\Ads;

use App\Services\Ads\OrderServiceCostResolver;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\{InteractsWithQueue, SerializesModels};

/** Grava `orders.service_cost` das ordens ainda sem custo (base da multa da ADS), fora da requisição da tela. */
class SyncOrderServiceCostsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public $tries = 2;

    public $backoff = [60, 300];

    public int $timeout = 600;

    /** @param array<int, int> $orderIds */
    public function __construct(public array $orderIds)
    {
    }

    public function handle(OrderServiceCostResolver $resolver): void
    {
        $resolver->fillMissing($this->orderIds);
    }
}
