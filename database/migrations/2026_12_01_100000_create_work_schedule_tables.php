<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programação de obras (docs/programacao/README.md): base da primeira fatia.
 * Só tabelas novas; nada do que já existe é alterado.
 */
return new class () extends Migration {
    public function up(): void
    {
        // Uma linha por programação da obra (Nota/OV). As colunas da grade (horário, equipes, % etc.) entram com a importação.
        if (!Schema::hasTable('work_schedules')) {
            Schema::create('work_schedules', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('note_id')->constrained('notes')->restrictOnDelete();
                $table->foreignUuid('company_id')->nullable()->constrained('companies')->nullOnDelete();
                $table->string('status', 20);
                $table->date('planned_date');
                $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['note_id', 'status'], 'work_schedules_note_status_index');
                $table->index(['planned_date', 'status'], 'work_schedules_date_status_index');
            });
        }

        // Ordens que a programação cobre.
        if (!Schema::hasTable('order_work_schedule')) {
            Schema::create('order_work_schedule', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
                $table->foreignId('work_schedule_id')->constrained('work_schedules')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['order_id', 'work_schedule_id'], 'order_work_schedule_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('order_work_schedule');
        Schema::dropIfExists('work_schedules');
    }
};
