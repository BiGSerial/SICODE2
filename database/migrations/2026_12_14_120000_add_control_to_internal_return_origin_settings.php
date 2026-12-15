<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quem acompanha o RI pedido pela atividade de origem (Administração → Configurações → Retorno interno):
 * o despacho da atividade sempre vê todos os pedidos dela; `both` = no serviço cada usuário também vê os que pediu; `dispatch` = só o despacho.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('internal_return_origin_settings', 'control')) {
            Schema::table('internal_return_origin_settings', function (Blueprint $table) {
                $table->string('control', 16)->default('both')->after('validation_business_days');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('internal_return_origin_settings', 'control')) {
            Schema::table('internal_return_origin_settings', function (Blueprint $table) {
                $table->dropColumn('control');
            });
        }
    }
};
