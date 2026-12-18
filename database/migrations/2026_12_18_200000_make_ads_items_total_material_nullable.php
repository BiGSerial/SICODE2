<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADS: linha cuja "Valor" vem com erro na planilha (#VALUE!, #N/A) e sem preço unitário para calcular fica sem valor (NULL),
 * em vez de zero (docs/ads/COMPONENTES_ADS.md). A tabela já está em produção: muda por migration nova.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('ads_items', function (Blueprint $table) {
            $table->decimal('total_material', 14, 2)->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        \Illuminate\Support\Facades\DB::table('ads_items')->whereNull('total_material')->update(['total_material' => 0]);

        Schema::table('ads_items', function (Blueprint $table) {
            $table->decimal('total_material', 14, 2)->default(0)->change();
        });
    }
};
