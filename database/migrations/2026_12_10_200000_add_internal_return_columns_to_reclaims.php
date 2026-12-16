<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Módulo de Retorno Interno (docs/ri/PLANO_RI.md §3.3): colunas aditivas em `reclaims`.
 * Linha sem `status` = RI legado (antes do módulo); nada existente muda de significado.
 */
return new class () extends Migration {
    private const ACTIVE = "'REQUESTED','ASSIGNED','IN_PROGRESS','DELIVERED','UNATTENDED'";

    public function up(): void
    {
        Schema::table('reclaims', function (Blueprint $table) {
            if (!Schema::hasColumn('reclaims', 'status')) {
                $table->string('status', 16)->nullable()->after('completed_at');
                $table->string('closure_mode', 20)->nullable()->after('status');
                $table->string('origin_key', 40)->nullable()->after('closure_mode');
                $table->string('origin_type', 191)->nullable()->after('origin_key');
                $table->string('origin_id', 36)->nullable()->after('origin_type');
                $table->unsignedBigInteger('origin_production_id')->nullable()->after('origin_id');
                $table->uuid('requested_by')->nullable()->after('origin_production_id');
                $table->unsignedBigInteger('request_type_id')->nullable()->after('requested_by');
                $table->text('request_message')->nullable()->after('request_type_id');
                $table->unsignedBigInteger('faulty_production_id')->nullable()->after('request_message');
                $table->uuid('faulty_user_id')->nullable()->after('faulty_production_id');
                $table->uuid('executor_user_id')->nullable()->after('faulty_user_id');
                $table->timestamp('assigned_at')->nullable()->after('executor_user_id');
                $table->timestamp('started_at')->nullable()->after('assigned_at');
                $table->timestamp('delivered_at')->nullable()->after('started_at');
                $table->timestamp('closed_at')->nullable()->after('delivered_at');
                $table->uuid('stage_holder_user_id')->nullable()->after('closed_at');
                $table->timestamp('stage_entered_at')->nullable()->after('stage_holder_user_id');
                $table->unsignedSmallInteger('cycle')->default(1)->after('stage_entered_at');
                $table->unsignedSmallInteger('deadline_days')->nullable()->after('cycle');
                $table->boolean('business_days')->nullable()->after('deadline_days');
                $table->timestamp('due_at')->nullable()->after('business_days');
                $table->timestamp('breached_at')->nullable()->after('due_at');
                $table->timestamp('validation_due_at')->nullable()->after('breached_at');
                $table->unsignedBigInteger('conflict_with_id')->nullable()->after('validation_due_at');
                $table->string('requeue_reason', 40)->nullable()->after('conflict_with_id');
                $table->uuid('cancelled_by')->nullable()->after('requeue_reason');
                $table->string('cancelled_as', 12)->nullable()->after('cancelled_by');
                $table->text('cancel_reason')->nullable()->after('cancelled_as');
                $table->unsignedSmallInteger('complement_count')->default(0)->after('cancel_reason');
                $table->timestamp('last_complemented_at')->nullable()->after('complement_count');
            }
        });

        if (!Schema::hasColumn('reclaims', 'active_slot')) {
            Schema::table('reclaims', function (Blueprint $table) {
                // 1 enquanto ativo, nulo depois: com o índice único abaixo, um RI ativo por
                // Nota × atividade de origem × solicitante × destino (decisões 2, 17 e 19). Nulos não colidem.
                $table->unsignedTinyInteger('active_slot')->nullable()
                    ->storedAs("IF(status IN (" . self::ACTIVE . "), 1, NULL)")
                    ->after('last_complemented_at');
            });
        }

        $indexes = [
            'uq_reclaims_active_key'    => fn (Blueprint $t) => $t->unique(['note_id', 'origin_key', 'requested_by', 'service_id', 'active_slot'], 'uq_reclaims_active_key'),
            'idx_reclaims_status_svc'   => fn (Blueprint $t) => $t->index(['status', 'service_id'], 'idx_reclaims_status_svc'),
            'idx_reclaims_holder'       => fn (Blueprint $t) => $t->index(['stage_holder_user_id', 'status'], 'idx_reclaims_holder'),
            'idx_reclaims_origin'       => fn (Blueprint $t) => $t->index(['origin_key', 'status'], 'idx_reclaims_origin'),
            'idx_reclaims_requested_by' => fn (Blueprint $t) => $t->index(['requested_by', 'status'], 'idx_reclaims_requested_by'),
            'idx_reclaims_due'          => fn (Blueprint $t) => $t->index(['status', 'due_at'], 'idx_reclaims_due'),
            'idx_reclaims_note_svc'     => fn (Blueprint $t) => $t->index(['note_id', 'service_id', 'status'], 'idx_reclaims_note_svc'),
        ];

        foreach ($indexes as $name => $add) {
            if (!$this->indexExists('reclaims', $name)) {
                Schema::table('reclaims', $add);
            }
        }
    }

    public function down(): void
    {
        foreach (['uq_reclaims_active_key', 'idx_reclaims_status_svc', 'idx_reclaims_holder', 'idx_reclaims_origin', 'idx_reclaims_requested_by', 'idx_reclaims_due', 'idx_reclaims_note_svc'] as $name) {
            if ($this->indexExists('reclaims', $name)) {
                Schema::table('reclaims', fn (Blueprint $t) => $t->dropIndex($name));
            }
        }

        $columns = array_filter([
            'active_slot', 'last_complemented_at', 'complement_count', 'cancel_reason', 'cancelled_as', 'cancelled_by', 'requeue_reason',
            'conflict_with_id', 'validation_due_at', 'breached_at', 'due_at', 'business_days', 'deadline_days', 'cycle', 'stage_entered_at',
            'stage_holder_user_id', 'closed_at', 'delivered_at', 'started_at', 'assigned_at', 'executor_user_id', 'faulty_user_id',
            'faulty_production_id', 'request_message', 'request_type_id', 'requested_by', 'origin_production_id', 'origin_id', 'origin_type',
            'origin_key', 'closure_mode', 'status',
        ], fn ($c) => Schema::hasColumn('reclaims', $c));

        if ($columns) {
            Schema::table('reclaims', fn (Blueprint $t) => $t->dropColumn(array_values($columns)));
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        return (bool) DB::selectOne(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ? LIMIT 1',
            [$table, $index],
        );
    }
};
