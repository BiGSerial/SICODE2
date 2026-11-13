<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('note_inform_flows', function (Blueprint $table): void {
            // Tipo da nota (1 = Nota, 2 = OV) e atribuicao da Medicao: measurement_entered_at passa a ser
            // o despacho (dispatch_at) e a atribuicao (att_at) ganha coluna propria, como na Fiscalizacao.
            $table->unsignedTinyInteger('note_type')->nullable()->after('ovi');
            $table->timestamp('measurement_assigned_at')->nullable()->after('measurement_entered_at');
        });
    }

    public function down(): void
    {
        Schema::table('note_inform_flows', function (Blueprint $table): void {
            $table->dropColumn(['note_type', 'measurement_assigned_at']);
        });
    }
};
