<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Avisos do sistema (docs/admin/MANUTENCAO_PROGRAMADA.md): janela para todos, uma vez de manhã e uma à tarde, no período escolhido. */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('system_notices')) {
            Schema::create('system_notices', function (Blueprint $table) {
                $table->id();
                $table->string('title', 120);
                $table->text('message');
                $table->string('link_url', 500)->nullable();
                $table->string('link_label', 60)->nullable();
                $table->json('profiles')->nullable(); // perfis que veem (SystemNotice::PROFILES); vazio = todos
                $table->dateTime('starts_at');
                $table->dateTime('ends_at');
                $table->foreignUuid('created_by')->constrained('users');
                $table->foreignUuid('canceled_by')->nullable()->constrained('users');
                $table->dateTime('canceled_at')->nullable();
                $table->timestamps();

                $table->index(['starts_at', 'ends_at']);
            });
        }

        if (!Schema::hasTable('system_notice_views')) {
            Schema::create('system_notice_views', function (Blueprint $table) {
                $table->id();
                $table->foreignId('system_notice_id')->constrained('system_notices')->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('period', 16); // 2026-12-18-manha | 2026-12-18-tarde
                $table->dateTime('seen_at');

                $table->unique(['system_notice_id', 'user_id', 'period'], 'system_notice_views_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_notice_views');
        Schema::dropIfExists('system_notices');
    }
};
