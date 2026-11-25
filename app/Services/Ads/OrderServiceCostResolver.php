<?php

namespace App\Services\Ads;

use App\Models\Edp_depc\BaseCosts;
use Illuminate\Support\Facades\DB;

/**
 * Custo orçado da ordem, base da multa da ADS tácita: SUM(qtdNecessaria * preco) da base de custos (SQL Server, `tbld_usr_baseCustos`),
 * gravado em `orders.service_cost` para as telas lerem sem consultar o SQL Server. Ordem ausente da base fica com custo 0.
 * Só Jobs e ações explícitas chamam esta classe: a conexão externa pode demorar (timeout de login de 60 s), então nunca no render.
 */
class OrderServiceCostResolver
{
    private const CHUNK = 500;

    /** Busca só as ordens ainda sem custo gravado. Retorna quantas foram gravadas. */
    public function fillMissing(array $orderIds): int
    {
        return $this->store(
            DB::table('orders')->whereIn('id', array_values(array_unique($orderIds)))->whereNull('service_cost')->pluck('ordem', 'id')->all()
        );
    }

    /** Busca de novo o custo das ordens (orçamento mudou no SAP). Retorna quantas foram gravadas. */
    public function refresh(array $orderIds): int
    {
        return $this->store(
            DB::table('orders')->whereIn('id', array_values(array_unique($orderIds)))->pluck('ordem', 'id')->all()
        );
    }

    /** @param array<int, string|null> $ordersById id => número da ordem */
    private function store(array $ordersById): int
    {
        $ordersById = array_filter($ordersById, fn ($ordem) => filled($ordem));

        if ($ordersById === []) {
            return 0;
        }

        $costs = [];

        foreach (array_chunk(array_values(array_unique($ordersById)), self::CHUNK) as $chunk) {
            $costs += BaseCosts::query()
                ->whereIn('ordem', $chunk)
                ->select('ordem', DB::raw('SUM(qtdNecessaria * preco) as base_cost'))
                ->groupBy('ordem')
                ->pluck('base_cost', 'ordem')
                ->all();
        }

        foreach ($ordersById as $id => $ordem) {
            DB::table('orders')->where('id', $id)->update([
                'service_cost' => round((float) ($costs[$ordem] ?? 0), 2),
                'updated_at'   => now(),
            ]);
        }

        return count($ordersById);
    }
}
