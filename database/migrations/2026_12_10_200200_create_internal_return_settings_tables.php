<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Configuração do RI (Administração → Configurações → Retorno interno, docs/ri/PLANO_RI.md §3.6).
 * Sem chave de região: cada região é um deployment com o seu banco. Alterações auditadas (AuditObserver).
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('internal_return_origin_settings')) {
            Schema::create('internal_return_origin_settings', function (Blueprint $table) {
                $table->id();
                $table->string('origin_key', 40)->unique();
                $table->boolean('enabled')->default(false);
                $table->unsignedSmallInteger('validation_days')->nullable(); // null = sem prazo (sem aceite tácito)
                $table->boolean('validation_business_days')->default(true);
                $table->uuid('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('internal_return_destination_settings')) {
            Schema::create('internal_return_destination_settings', function (Blueprint $table) {
                $table->id();
                $table->uuid('service_id')->unique();
                $table->boolean('enabled')->default(false);
                $table->unsignedSmallInteger('deadline_days')->default(2);
                $table->boolean('business_days')->default(true);
                $table->unsignedSmallInteger('active_window_days')->default(21);
                $table->uuid('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('internal_return_routes')) {
            Schema::create('internal_return_routes', function (Blueprint $table) {
                $table->id();
                $table->string('origin_key', 40);
                $table->uuid('service_id');
                $table->uuid('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['origin_key', 'service_id'], 'uq_ir_routes');
            });
        }

        if (!Schema::hasTable('internal_return_request_types')) {
            Schema::create('internal_return_request_types', function (Blueprint $table) {
                $table->id();
                $table->uuid('service_id');
                $table->string('name', 120);
                $table->boolean('requires_file')->default(false);
                $table->boolean('requires_comment')->default(true);
                $table->boolean('active')->default(true);
                $table->unsignedSmallInteger('sort')->default(0);
                $table->uuid('updated_by')->nullable();
                $table->timestamps();

                $table->index(['service_id', 'active', 'sort'], 'idx_ir_types_service');
            });
        }

        // Destinos de hoje: os serviços marcados "pode receber RI" (services.canReturn), com o prazo padrão de 2 dias úteis.
        if (DB::table('internal_return_destination_settings')->doesntExist()) {
            DB::statement('INSERT INTO internal_return_destination_settings (service_id, enabled, deadline_days, business_days, active_window_days, created_at, updated_at)
                SELECT uuid, 1, 2, 1, 21, NOW(), NOW() FROM services WHERE canReturn = 1 AND uuid IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_return_request_types');
        Schema::dropIfExists('internal_return_routes');
        Schema::dropIfExists('internal_return_destination_settings');
        Schema::dropIfExists('internal_return_origin_settings');
    }
};
