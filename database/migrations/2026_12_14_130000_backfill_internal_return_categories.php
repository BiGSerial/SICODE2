<?php

use App\Services\InternalReturn\Support\RiCategoryCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};

/**
 * Backfill da categoria/subcategoria dos RIs antigos: o motivo era texto livre em `reclaims.category` (LIBERAR EO, ANEXAR PDF…).
 * Cria no catálogo o que faltar (LIBERAÇÃO, VIABILIDADE, LEVANTAMENTO) e liga cada RI à subcategoria. O texto antigo fica em
 * `category` (Desenho/Publicação ainda o usam como conclusão da D5); a tela mostra a categoria pelo catálogo.
 * Só toca RI sem subcategoria; casa por nome (vale para SP e ES, cada um no seu banco). Idempotente.
 *
 * Rollback exato: `internal_return_category_backfill` guarda cada RI ligado e cada linha criada no catálogo (kind = reclaim |
 * category | subcategory). O down() só desfaz o que está lá: RI reclassificado depois e catálogo já em uso ficam como estão.
 */
return new class () extends Migration {
    private const LOG = 'internal_return_category_backfill';

    public function up(): void
    {
        if (!Schema::hasTable(self::LOG)) {
            Schema::create(self::LOG, function (Blueprint $table) {
                $table->id();
                $table->string('kind', 12);
                $table->unsignedBigInteger('row_id');
                $table->unsignedBigInteger('subcategory_id')->nullable();
                $table->unique(['kind', 'row_id'], 'uq_ir_category_backfill');
            });
        }

        // Tudo ou nada: falhou no meio, nenhum RI nem categoria muda.
        DB::transaction(function () {
            $before = ['category' => DB::table('categories')->pluck('id')->all(), 'subcategory' => DB::table('subcategories')->pluck('id')->all()];

            foreach (array_keys(RiCategoryCatalog::LEGACY) as $text) {
                $pending = fn () => DB::table('reclaims')->whereNull('subcategory_id')->whereRaw('UPPER(TRIM(category)) = ?', [$text]);

                // Só cria no catálogo o que algum RI antigo usa (banco sem esse motivo não ganha categoria à toa).
                if (!$pending()->exists() || !($sub = RiCategoryCatalog::subcategoryForLegacy($text))) {
                    continue;
                }

                DB::table(self::LOG)->insertOrIgnoreUsing(
                    ['kind', 'row_id', 'subcategory_id'],
                    $pending()->selectRaw("'reclaim', id, ?", [$sub->id])
                );
                $pending()->update(['subcategory_id' => $sub->id]);
            }

            foreach (['category' => 'categories', 'subcategory' => 'subcategories'] as $kind => $table) {
                foreach (DB::table($table)->whereNotIn('id', $before[$kind] ?: [0])->pluck('id') as $id) {
                    DB::table(self::LOG)->insertOrIgnore(['kind' => $kind, 'row_id' => $id]);
                }
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::LOG)) {
            return;
        }

        DB::transaction(function () {
            DB::table('reclaims')
                ->join(self::LOG . ' as b', fn ($j) => $j->on('b.row_id', '=', 'reclaims.id')->where('b.kind', 'reclaim'))
                ->whereColumn('reclaims.subcategory_id', 'b.subcategory_id')
                ->update(['reclaims.subcategory_id' => null]);

            $created = fn (string $kind) => DB::table(self::LOG)->where('kind', $kind)->select('row_id');

            DB::table('subcategories')->whereIn('id', $created('subcategory'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('reclaims')->whereColumn('reclaims.subcategory_id', 'subcategories.id'))->delete();
            DB::table('categories')->whereIn('id', $created('category'))
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('subcategories')->whereColumn('subcategories.category_id', 'categories.id'))->delete();
        });

        Schema::dropIfExists(self::LOG);
    }
};
