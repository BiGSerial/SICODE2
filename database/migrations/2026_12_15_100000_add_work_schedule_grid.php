<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programação de obras (docs/programacao/README.md): grade da tela da obra, catálogos e histórico.
 * Só tabelas e colunas novas do próprio módulo.
 */
return new class () extends Migration {
    public function up(): void
    {
        // Catálogos mantidos em Administração → Catálogos (CatalogRegistry).
        foreach (['work_schedule_service_types', 'work_schedule_restriction_reasons'] as $catalog) {
            if (!Schema::hasTable($catalog)) {
                Schema::create($catalog, function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->boolean('active')->default(true);
                    $table->unsignedInteger('display_order')->nullable();
                    $table->timestamps();
                });
            }
        }

        if (!Schema::hasColumn('work_schedules', 'planned_percent')) {
            Schema::table('work_schedules', function (Blueprint $table): void {
                $table->date('first_planned_date')->nullable()->after('planned_date');
                $table->time('start_time')->nullable()->after('first_planned_date');
                $table->time('end_time')->nullable()->after('start_time');
                $table->foreignId('service_type_id')->nullable()->after('end_time')->constrained('work_schedule_service_types')->restrictOnDelete();
                $table->unsignedTinyInteger('planned_percent')->default(100)->after('service_type_id');
                $table->unsignedSmallInteger('teams_lm')->default(0)->after('planned_percent');
                $table->unsignedSmallInteger('teams_regularization')->default(0)->after('teams_lm');
                $table->unsignedSmallInteger('teams_lv')->default(0)->after('teams_regularization');
                $table->unsignedTinyInteger('executed_percent')->nullable()->after('teams_lv');
                $table->timestamp('executed_at')->nullable()->after('executed_percent');
                $table->foreignUuid('executed_by')->nullable()->after('executed_at')->constrained('users')->nullOnDelete();
                $table->foreignId('restriction_reason_id')->nullable()->after('executed_by')->constrained('work_schedule_restriction_reasons')->restrictOnDelete();
                $table->string('restriction_responsibility', 20)->nullable()->after('restriction_reason_id');
                $table->text('restriction_note')->nullable()->after('restriction_responsibility');
                $table->text('note')->nullable()->after('restriction_note');
                $table->unsignedSmallInteger('reschedules')->default(0)->after('note');
                $table->timestamp('canceled_at')->nullable()->after('reschedules');
                $table->foreignUuid('canceled_by')->nullable()->after('canceled_at')->constrained('users')->nullOnDelete();
                $table->text('cancel_reason')->nullable()->after('canceled_by');
                $table->foreignUuid('updated_by')->nullable()->after('created_by')->constrained('users')->nullOnDelete();
            });
        }

        // Nada é sobrescrito sem rastro (RN05): cada mudança vira um evento com o antes e o depois.
        if (!Schema::hasTable('work_schedule_events')) {
            Schema::create('work_schedule_events', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('work_schedule_id')->constrained('work_schedules')->restrictOnDelete();
                $table->foreignId('note_id')->constrained('notes')->restrictOnDelete();
                $table->foreignUuid('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action', 30);
                $table->date('from_date')->nullable();
                $table->date('to_date')->nullable();
                $table->json('changes')->nullable();
                $table->text('reason')->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['note_id', 'created_at'], 'work_schedule_events_note_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_schedule_events');

        if (Schema::hasColumn('work_schedules', 'planned_percent')) {
            Schema::table('work_schedules', function (Blueprint $table): void {
                foreach (['service_type_id', 'executed_by', 'restriction_reason_id', 'canceled_by', 'updated_by'] as $foreign) {
                    $table->dropConstrainedForeignId($foreign);
                }

                $table->dropColumn([
                    'first_planned_date', 'start_time', 'end_time', 'planned_percent', 'teams_lm', 'teams_regularization', 'teams_lv',
                    'executed_percent', 'executed_at', 'restriction_responsibility', 'restriction_note', 'note', 'reschedules',
                    'canceled_at', 'cancel_reason',
                ]);
            });
        }

        Schema::dropIfExists('work_schedule_restriction_reasons');
        Schema::dropIfExists('work_schedule_service_types');
    }
};
