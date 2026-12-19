<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md): aviso com contagem regressiva e down automático. Uma por região (banco). */
return new class () extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('scheduled_maintenances')) {
            return;
        }

        Schema::create('scheduled_maintenances', function (Blueprint $table) {
            $table->id();
            $table->dateTime('starts_at');
            $table->unsignedSmallInteger('expected_minutes');
            $table->text('message');
            $table->string('status', 12)->default('scheduled'); // scheduled | active | released | canceled | missed
            $table->string('secret', 64);                      // link de entrada do superadm durante o down
            $table->foreignUuid('created_by')->constrained('users');
            $table->dateTime('activated_at')->nullable();
            $table->foreignUuid('released_by')->nullable()->constrained('users');
            $table->dateTime('released_at')->nullable();
            $table->foreignUuid('canceled_by')->nullable()->constrained('users');
            $table->dateTime('canceled_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_maintenances');
    }
};
