<?php

use App\Support\Conclusions\ConclusionDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Conclusões das atividades no cadastro (antes fixas no código), semeadas com as listas em uso na região, inclusive as da Análise
 * e Pré-análise editadas em Configurações. O valor gravado em `analises.conclusion` não muda; o `down` volta às listas do código.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('conclusion_lists', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('name', 120);
            $table->string('description')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('activity_conclusions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conclusion_list_id')->constrained('conclusion_lists')->cascadeOnDelete();
            $table->string('value', 191);
            $table->string('name', 191);
            $table->boolean('active')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
            $table->unique(['conclusion_list_id', 'value']);
        });

        $now   = now();
        $order = 0;

        foreach (ConclusionDefaults::all() as $slug => $list) {
            $id = DB::table('conclusion_lists')->insertGetId([
                'slug'          => $slug, 'name' => $list['name'], 'description' => $list['description'],
                'display_order' => ++$order, 'created_at' => $now, 'updated_at' => $now,
            ]);

            $position = 0;

            foreach ($list['options'] as $value => $label) {
                DB::table('activity_conclusions')->insert([
                    'conclusion_list_id' => $id, 'value' => (string) $value, 'name' => $label, 'active' => true,
                    'display_order'      => ++$position, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_conclusions');
        Schema::dropIfExists('conclusion_lists');
    }
};
