<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Medição abre RI para a Fiscalização (docs/ri/PLANO_RI.md §8): origem ligada, validação em 2 dias úteis (aceite tácito),
 * rota só para a Fiscalização, e a Fiscalização recebendo RI (2 dias úteis). Mantém o que o administrador já configurou.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('internal_return_origin_settings')) {
            return;
        }

        $now         = now();
        $supervision = DB::table('services')->where('folder', 'fiscalizacao')->value('uuid');

        DB::table('internal_return_origin_settings')->insertOrIgnore([
            'origin_key' => 'payment', 'enabled' => true, 'validation_days' => 2, 'validation_business_days' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        if ($supervision) {
            DB::table('internal_return_routes')->insertOrIgnore(['origin_key' => 'payment', 'service_id' => $supervision, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('internal_return_destination_settings')->insertOrIgnore([
                'service_id' => $supervision, 'enabled' => true, 'deadline_days' => 2, 'business_days' => true, 'active_window_days' => 21, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Configuração: não se desfaz (pode ter sido ajustada pelo administrador).
    }
};
