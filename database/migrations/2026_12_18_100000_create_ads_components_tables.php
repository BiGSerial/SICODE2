<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Componentes da ADS do informe final (docs/ads/COMPONENTES_ADS.md): a aba "ADS" da planilha da parceira e a do fiscal viram
 * linhas (operação × material) para a Medição comparar. Catálogo de operações e materiais (os códigos se repetem em toda ADS),
 * leituras versionadas por informe e origem (nada é apagado), itens, decisões "vale a mesma" do fiscal e comparações conferidas.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('ads_operations')) {
            Schema::create('ads_operations', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20)->unique();
                $table->string('description')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ads_materials')) {
            Schema::create('ads_materials', function (Blueprint $table) {
                $table->id();
                $table->string('code', 30)->unique();
                $table->string('description')->nullable();
                $table->string('unit', 20)->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ads_extractions')) {
            Schema::create('ads_extractions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_report_id')->constrained('work_reports');
                $table->foreignId('note_id')->constrained('notes');
                $table->foreignId('file_id')->nullable()->constrained('files')->nullOnDelete();
                $table->string('source', 10); // partner | fiscal
                // De onde veio a leitura: auto (envio da parceira), delivery (entrega do fiscal) ou manual (processada na Medição).
                $table->string('channel', 10)->default('manual');
                $table->unsignedInteger('version');
                $table->boolean('is_current')->default(true);
                $table->char('sha256', 64);
                $table->json('orders')->nullable();
                $table->unsignedInteger('items_count')->default(0);
                $table->decimal('total_material', 14, 2)->default(0);
                // Só na leitura do fiscal: a versão da parceira contra a qual ela vale (entregue ou "vale a mesma").
                $table->foreignId('against_partner_extraction_id')->nullable()->constrained('ads_extractions')->nullOnDelete();
                $table->foreignUuid('processed_by')->nullable()->constrained('users');
                $table->timestamp('superseded_at')->nullable();
                $table->foreignId('superseded_by')->nullable()->constrained('ads_extractions')->nullOnDelete();
                $table->timestamps();

                $table->unique(['work_report_id', 'source', 'version']);
                $table->index(['work_report_id', 'source', 'is_current']);
                $table->index(['work_report_id', 'sha256']);
            });
        }

        if (!Schema::hasTable('ads_items')) {
            Schema::create('ads_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('ads_extraction_id')->constrained('ads_extractions')->cascadeOnDelete();
                $table->foreignId('ads_operation_id')->constrained('ads_operations');
                $table->foreignId('ads_material_id')->constrained('ads_materials');
                $table->string('order_number', 20)->nullable();
                $table->unsignedInteger('row_number');
                $table->decimal('planned', 14, 3)->default(0);
                $table->decimal('applied', 14, 3)->default(0);
                $table->decimal('added', 14, 3)->default(0);
                $table->decimal('removed', 14, 3)->default(0);
                $table->decimal('total_material', 14, 2)->default(0);
                // Custo base do processo: total ÷ (planejado + adicionado − removido); nulo quando o divisor é 0.
                $table->decimal('unit_cost', 16, 6)->nullable();

                $table->index(['ads_extraction_id', 'order_number', 'ads_operation_id', 'ads_material_id'], 'ads_items_key_idx');
            });
        }

        if (!Schema::hasTable('ads_fiscal_keeps')) {
            Schema::create('ads_fiscal_keeps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('fiscal_extraction_id')->constrained('ads_extractions');
                $table->foreignId('partner_extraction_id')->constrained('ads_extractions');
                $table->text('reason');
                $table->foreignUuid('user_id')->constrained('users');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('ads_comparisons')) {
            Schema::create('ads_comparisons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('work_report_id')->constrained('work_reports');
                $table->foreignId('partner_extraction_id')->constrained('ads_extractions');
                $table->foreignId('fiscal_extraction_id')->constrained('ads_extractions');
                $table->string('decision', 12); // checked | correction
                $table->decimal('partner_total', 14, 2)->default(0);
                $table->decimal('fiscal_total', 14, 2)->default(0);
                $table->unsignedInteger('divergent_items')->default(0);
                $table->foreignId('production_id')->nullable()->constrained('productions')->nullOnDelete();
                $table->unsignedBigInteger('internal_return_id')->nullable()->index();
                // Pedido de correção: fechado quando o fiscal entrega ADS nova ou marca "Vale a mesma".
                $table->timestamp('resolved_at')->nullable();
                $table->text('note')->nullable();
                $table->foreignUuid('user_id')->constrained('users');
                $table->timestamps();

                $table->index(['work_report_id', 'partner_extraction_id', 'fiscal_extraction_id'], 'ads_comparisons_pair_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('ads_comparisons');
        Schema::dropIfExists('ads_fiscal_keeps');
        Schema::dropIfExists('ads_items');
        Schema::dropIfExists('ads_extractions');
        Schema::dropIfExists('ads_materials');
        Schema::dropIfExists('ads_operations');
    }
};
