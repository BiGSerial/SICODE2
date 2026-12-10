<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Origens migradas para o módulo de RI na Fase 3 (docs/ri/PLANO_RI.md §4): ligadas, com as rotas de hoje
 * (os serviços marcados "pode receber RI", `services.canReturn`). Mantém o que o administrador já configurou.
 *
 * validation_days nulo = sem prazo de validação (a origem precisa do retorno para concluir a própria atividade).
 */
return new class () extends Migration {
    /** origem => [prazo de validação em dias úteis ou null] */
    private const ORIGINS = [
        'external_organ'   => 2,
        'engineering'      => 2,
        'responsible'      => 2,
        'hiring'           => null, // decisão 10: Contratação sem prazo, como hoje
        'partner_reply'    => null,
        'project_analysis' => 2,
    ];

    public function up(): void
    {
        if (!Schema::hasTable('internal_return_origin_settings')) {
            return;
        }

        $now      = now();
        $services = DB::table('services')->where('canReturn', 1)->whereNotNull('uuid')->pluck('uuid');

        foreach (self::ORIGINS as $key => $days) {
            DB::table('internal_return_origin_settings')->insertOrIgnore([
                'origin_key' => $key, 'enabled' => true, 'validation_days' => $days, 'validation_business_days' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);

            if (DB::table('internal_return_routes')->where('origin_key', $key)->exists()) {
                continue;
            }

            foreach ($services as $uuid) {
                DB::table('internal_return_routes')->insertOrIgnore(['origin_key' => $key, 'service_id' => $uuid, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        // Configuração: não se desfaz (pode ter sido ajustada pelo administrador).
    }
};
