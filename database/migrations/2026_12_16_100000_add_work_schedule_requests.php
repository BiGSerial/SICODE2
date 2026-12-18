<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Programação de obras, fatia 3 (docs/programacao/README.md, "Fluxo"): o programador envia a obra à parceira, ela propõe as datas no
 * SICODE e o programador aprova ou devolve. Só tabelas e colunas novas do módulo; nada fora dele é alterado.
 */
return new class () extends Migration {
    public function up(): void
    {
        // Pedido de programação: a obra enviada à parceira. Fica aberto até o programador aprovar uma proposta ou retirar o pedido.
        if (!Schema::hasTable('work_schedule_requests')) {
            Schema::create('work_schedule_requests', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('note_id')->constrained('notes')->restrictOnDelete();
                $table->foreignUuid('company_id')->constrained('companies')->restrictOnDelete();
                $table->string('status', 20);
                $table->text('message')->nullable();
                $table->foreignUuid('sent_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('answered_at')->nullable();
                $table->timestamp('closed_at')->nullable();
                $table->foreignUuid('closed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('close_reason')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status'], 'work_schedule_requests_company_index');
                $table->index(['note_id', 'status'], 'work_schedule_requests_note_index');
            });
        }

        // A proposta da parceira é uma programação PROPOSED ligada ao pedido; aprovada vira OFFICIAL, devolvida vira RETURNED.
        if (!Schema::hasColumn('work_schedules', 'work_schedule_request_id')) {
            Schema::table('work_schedules', function (Blueprint $table): void {
                $table->foreignId('work_schedule_request_id')->nullable()->after('company_id')->constrained('work_schedule_requests')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignUuid('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('returned_at')->nullable();
                $table->foreignUuid('returned_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('return_reason')->nullable();
            });
        }

        // O envio e a retirada do pedido entram no histórico da obra sem programação ligada.
        if (!Schema::hasColumn('work_schedule_events', 'work_schedule_request_id')) {
            Schema::table('work_schedule_events', function (Blueprint $table): void {
                $table->foreignId('work_schedule_request_id')->nullable()->after('work_schedule_id')->constrained('work_schedule_requests')->nullOnDelete();
            });

            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
                DB::statement('ALTER TABLE work_schedule_events MODIFY work_schedule_id BIGINT UNSIGNED NULL');
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('work_schedule_events', 'work_schedule_request_id')) {
            Schema::table('work_schedule_events', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('work_schedule_request_id');
            });
        }

        if (Schema::hasColumn('work_schedules', 'work_schedule_request_id')) {
            Schema::table('work_schedules', function (Blueprint $table): void {
                foreach (['work_schedule_request_id', 'approved_by', 'returned_by'] as $foreign) {
                    $table->dropConstrainedForeignId($foreign);
                }

                $table->dropColumn(['approved_at', 'returned_at', 'return_reason']);
            });
        }

        Schema::dropIfExists('work_schedule_requests');
    }
};
