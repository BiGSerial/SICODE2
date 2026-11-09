<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('partials', function (Blueprint $table) {
            $table->timestamp('informed_at')->nullable()->after('decision_at');
            $table->index('informed_at', 'partials_informed_at_idx');
        });

        // Retrofill: parcial aprovada recebe a data da aprovação (decision_at); as demais (pendentes, rejeitadas ou sem decision_at) ficam com a entrega (created_at).
        DB::table('partials')->whereNull('informed_at')->where('allow', true)->whereNotNull('decision_at')->update(['informed_at' => DB::raw('decision_at')]);
        DB::table('partials')->whereNull('informed_at')->update(['informed_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('partials', function (Blueprint $table) {
            $table->dropIndex('partials_informed_at_idx');
            $table->dropColumn('informed_at');
        });
    }
};
