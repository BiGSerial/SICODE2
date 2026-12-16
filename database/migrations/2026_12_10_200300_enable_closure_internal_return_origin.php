<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Encerramento passa a abrir RI pelo módulo (docs/ri/PLANO_RI.md §3.10): origem ligada, validação em 2 dias úteis
 * e rota para o Desenho (que precisa receber RI). Mantém o que o administrador já tiver configurado.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('internal_return_origin_settings')) {
            return;
        }

        $now    = now();
        $design = DB::table('services')->where('folder', 'desenho')->value('uuid');

        DB::table('internal_return_origin_settings')->insertOrIgnore([
            'origin_key' => 'closure', 'enabled' => true, 'validation_days' => 2, 'validation_business_days' => true, 'created_at' => $now, 'updated_at' => $now,
        ]);

        if ($design) {
            DB::table('internal_return_routes')->insertOrIgnore(['origin_key' => 'closure', 'service_id' => $design, 'created_at' => $now, 'updated_at' => $now]);
            DB::table('internal_return_destination_settings')->insertOrIgnore([
                'service_id' => $design, 'enabled' => true, 'deadline_days' => 2, 'business_days' => true, 'active_window_days' => 21, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Configuração: não se desfaz (pode ter sido ajustada pelo administrador).
    }
};
