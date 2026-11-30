<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Liberação individual da auto-atribuição ("Atribuir a mim"): vale quando a atividade está com a auto-atribuição bloqueada
// (Administração → Configurações → Auto-atribuição). Padrão falso: sem bloqueio na atividade, todo usuário do serviço continua podendo.
return new class extends Migration {
    public function up(): void
    {
        Schema::table('service_users', function (Blueprint $table) {
            $table->boolean('self_assign')->default(false)->after('dispatch');
        });
    }

    public function down(): void
    {
        Schema::table('service_users', function (Blueprint $table) {
            $table->dropColumn('self_assign');
        });
    }
};
