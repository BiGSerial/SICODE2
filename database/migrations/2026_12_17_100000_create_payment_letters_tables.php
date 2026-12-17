<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Carta de pagamento (docs/pagamento/CARTA_DE_PAGAMENTO.md): anexada ao encerrar a Medição/Pagamento, retida enquanto houver D5,
 * liberada para a parceira dona do informe e recebida por ela com aceite assinado. Tabelas novas.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('payment_letters')) {
            Schema::create('payment_letters', function (Blueprint $table) {
                $table->id();
                $table->string('kind', 10);   // final | partial
                $table->string('status', 10); // retained | released | missing
                $table->foreignId('note_id')->constrained('notes');
                $table->foreignId('work_report_id')->nullable()->constrained('work_reports')->nullOnDelete();
                $table->foreignId('partial_id')->nullable()->constrained('partials')->nullOnDelete();
                $table->foreignId('five_note_id')->nullable()->constrained('five_notes')->nullOnDelete();
                $table->uuid('company_id')->nullable()->index();
                $table->string('scope_label', 120)->nullable();
                $table->foreignId('production_id')->constrained('productions');
                $table->foreignId('release_production_id')->nullable()->constrained('productions')->nullOnDelete();

                // Arquivo (nulo quando a medição foi encerrada sem carta, com motivo).
                $table->string('original_name')->nullable();
                $table->string('disk', 40)->nullable();
                $table->string('path')->nullable();
                $table->string('mime', 120)->nullable();
                $table->string('extension', 12)->nullable();
                $table->unsignedBigInteger('size')->nullable();
                $table->char('sha256', 64)->nullable();
                $table->text('missing_reason')->nullable();

                $table->foreignUuid('attached_by')->constrained('users');
                $table->timestamp('attached_at');
                $table->foreignUuid('released_by')->nullable()->constrained('users');
                $table->timestamp('released_at')->nullable();
                $table->timestamp('first_received_at')->nullable();

                // Assinatura do registro: sha256 do conteúdo gravado (arquivo + quem + quando + vínculo).
                $table->char('signature', 64);
                $table->json('signature_payload');
                $table->timestamps();

                $table->index(['kind', 'status', 'company_id']);
            });
        }

        if (!Schema::hasTable('payment_letter_receipts')) {
            Schema::create('payment_letter_receipts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('payment_letter_id')->constrained('payment_letters')->cascadeOnDelete();
                $table->foreignUuid('user_id')->constrained('users');
                $table->uuid('company_id')->nullable();
                $table->string('signed_name');
                $table->text('statement_text');
                $table->string('statement_version', 60);
                $table->char('file_sha256', 64);
                $table->boolean('integrity_ok');
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->timestamp('accepted_at');
                $table->char('signature', 64);
                $table->json('signature_payload');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_letter_receipts');
        Schema::dropIfExists('payment_letters');
    }
};
