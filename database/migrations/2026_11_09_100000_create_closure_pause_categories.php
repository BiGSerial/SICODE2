<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

/*
 * Causa da pausa do Encerramento. Toda pausa passa a ter uma categoria (cadastro em Administração → Catálogos), gravada no estado
 * da Ordem (pausa em curso) e no período de status (para somar o tempo parado por causa). MIGRATION ADITIVA: as tabelas
 * closure_order_states / closure_order_state_periods nunca são recriadas; pausas antigas ficam sem categoria ("Sem categoria").
 * A semente é idempotente (por slug) e nunca altera categorias já editadas.
 */
return new class () extends Migration {
    /** @var array<int, array{0: string, 1: string}> nome => descrição */
    private array $seed = [
        ['Problema de comparação no EO', 'A Ordem não avança porque a comparação no EO não fecha e não há como resolvê-la por aqui.'],
        ['Aguardando informação ou documento', 'Falta dado, documento ou retorno de quem não é a parceira (para a parceira, use Enviar à parceira).'],
        ['Dependência de outra área', 'A Ordem depende de uma ação de outra equipe interna.'],
        ['Instabilidade ou indisponibilidade do SAP', 'O sistema impede o avanço da atividade.'],
        ['Outro motivo', 'Use só quando nenhuma das causas acima serve; descreva no motivo.'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('closure_pause_categories')) {
            Schema::create('closure_pause_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('slug')->unique();
                $table->string('description')->nullable();
                $table->boolean('active')->default(true);
                $table->unsignedInteger('display_order')->default(0);
                $table->timestamps();
            });
        }

        foreach (['closure_order_states', 'closure_order_state_periods'] as $tableName) {
            if (Schema::hasTable($tableName) && !Schema::hasColumn($tableName, 'pause_category_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $table->foreignId('pause_category_id')->nullable()->constrained('closure_pause_categories')->nullOnDelete();
                    $table->index('pause_category_id', "{$tableName}_pause_category_index");
                });
            }
        }

        foreach ($this->seed as $i => [$name, $description]) {
            DB::table('closure_pause_categories')->insertOrIgnore([
                'name'          => $name,
                'slug'          => Str::slug($name),
                'description'   => $description,
                'active'        => true,
                'display_order' => $i + 1,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);
        }
    }

    public function down(): void
    {
        foreach (['closure_order_state_periods', 'closure_order_states'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'pause_category_id')) {
                Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                    $table->dropForeign(['pause_category_id']);
                    $table->dropIndex("{$tableName}_pause_category_index");
                    $table->dropColumn('pause_category_id');
                });
            }
        }

        Schema::dropIfExists('closure_pause_categories');
    }
};
