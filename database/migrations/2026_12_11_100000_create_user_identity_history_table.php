<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Histórico de identidade do usuário: e-mail, matrícula, empresa e nome que a pessoa já teve.
 * Gravado automaticamente quando esses campos mudam (App\Models\User::booted), para que a busca por contexto
 * (App\Services\Users\UserIdentityMatcher) continue achando a pessoa pelo dado antigo depois de uma reativação.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('user_identity_history', function (Blueprint $table) {
            $table->id();
            $table->uuid('user_id');
            $table->string('field', 20); // email | registration | company | name
            $table->string('old_value')->nullable();
            $table->string('new_value')->nullable();
            $table->uuid('changed_by')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index('user_id', 'uih_user_idx');
            $table->index(['field', 'old_value'], 'uih_field_old_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_identity_history');
    }
};
