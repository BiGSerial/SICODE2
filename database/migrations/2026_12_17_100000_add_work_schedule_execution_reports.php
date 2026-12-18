<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retorno da execução pela parceira (docs/programacao/README.md, "Fluxo", passo 5): passada a data, a parceira informa quanto executou
 * e, abaixo do programado, explica; o programador confirma (aí vale `executed_percent`) ou devolve o informe com o motivo.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->unsignedTinyInteger('reported_percent')->nullable()->after('executed_by');
            $table->timestamp('reported_at')->nullable()->after('reported_percent');
            $table->foreignUuid('reported_by')->nullable()->after('reported_at')->constrained('users')->nullOnDelete();
            $table->text('report_note')->nullable()->after('reported_by');
            $table->timestamp('report_returned_at')->nullable()->after('report_note');
            $table->foreignUuid('report_returned_by')->nullable()->after('report_returned_at')->constrained('users')->nullOnDelete();
            $table->text('report_return_reason')->nullable()->after('report_returned_by');
        });
    }

    public function down(): void
    {
        Schema::table('work_schedules', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reported_by');
            $table->dropConstrainedForeignId('report_returned_by');
            $table->dropColumn(['reported_percent', 'reported_at', 'report_note', 'report_returned_at', 'report_return_reason']);
        });
    }
};
