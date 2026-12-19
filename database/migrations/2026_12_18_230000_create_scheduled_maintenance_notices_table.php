<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Janela de aviso da manutenção agendada (docs/admin/MANUTENCAO_PROGRAMADA.md): quem já fechou, em cada período (manhã/tarde). */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('scheduled_maintenance_notices')) {
            return;
        }

        Schema::create('scheduled_maintenance_notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('scheduled_maintenance_id')->constrained('scheduled_maintenances')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('period', 16); // 2026-12-18-manha | 2026-12-18-tarde
            $table->dateTime('seen_at');

            $table->unique(['scheduled_maintenance_id', 'user_id', 'period'], 'sm_notices_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_maintenance_notices');
    }
};
