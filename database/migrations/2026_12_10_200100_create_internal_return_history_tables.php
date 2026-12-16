<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Rastreabilidade do RI (docs/ri/PLANO_RI.md §3.3): histórico só de inserção, produção por ciclo e chat.
 * Backfill: cada RI existente ganha `requested` (e `delivered`, se concluído) marcados `legacy` e a produção do ciclo 1.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('internal_return_events')) {
            Schema::create('internal_return_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reclaim_id')->constrained('reclaims')->cascadeOnDelete();
                $table->unsignedSmallInteger('cycle')->default(1);
                $table->string('event', 32);
                $table->uuid('actor_id')->nullable();          // null = sistema
                $table->uuid('holder_user_id')->nullable();    // com quem ficou
                $table->string('from_status', 16)->nullable();
                $table->string('to_status', 16)->nullable();
                $table->json('payload')->nullable();
                $table->boolean('legacy')->default(false);
                $table->timestamp('created_at')->useCurrent();

                $table->index(['reclaim_id', 'id'], 'idx_ir_events_reclaim');
                $table->index(['event', 'created_at'], 'idx_ir_events_event');
            });
        }

        if (!Schema::hasTable('internal_return_productions')) {
            Schema::create('internal_return_productions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reclaim_id')->constrained('reclaims')->cascadeOnDelete();
                $table->unsignedSmallInteger('cycle');
                $table->unsignedBigInteger('production_id');
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['reclaim_id', 'cycle'], 'uq_ir_productions_cycle');
                $table->index('production_id', 'idx_ir_productions_production');
            });
        }

        if (!Schema::hasTable('internal_return_messages')) {
            Schema::create('internal_return_messages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('reclaim_id')->constrained('reclaims')->cascadeOnDelete();
                $table->unsignedSmallInteger('cycle')->default(1);
                $table->uuid('author_id');
                $table->string('kind', 16)->default('message'); // message | request | complement | delivery | return
                $table->text('message');
                $table->timestamp('created_at')->useCurrent();

                $table->index(['reclaim_id', 'id'], 'idx_ir_messages_reclaim');
            });
        }

        if (DB::table('internal_return_events')->where('legacy', true)->doesntExist()) {
            DB::statement("INSERT INTO internal_return_events (reclaim_id, cycle, event, legacy, created_at)
                SELECT id, 1, 'requested', 1, COALESCE(created_at, NOW()) FROM reclaims");
            DB::statement("INSERT INTO internal_return_events (reclaim_id, cycle, event, legacy, created_at)
                SELECT id, 1, 'delivered', 1, COALESCE(completed_at, updated_at, NOW()) FROM reclaims WHERE completed = 1");
        }

        if (DB::table('internal_return_productions')->doesntExist()) {
            DB::statement('INSERT INTO internal_return_productions (reclaim_id, cycle, production_id, created_at)
                SELECT id, 1, production_id, COALESCE(created_at, NOW()) FROM reclaims WHERE production_id IS NOT NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_return_messages');
        Schema::dropIfExists('internal_return_productions');
        Schema::dropIfExists('internal_return_events');
    }
};
