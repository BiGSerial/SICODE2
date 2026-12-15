<?php

use App\Helpers\SelectOptions;
use App\Http\Livewire\Admin\Catalog\Manager;
use App\Models\{ActivityConclusion, ConclusionList, User};
use App\Services\Catalog\CatalogService;
use App\Support\Catalog\CatalogException;
use App\Support\Conclusions\{ConclusionDefaults, Conclusions};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Blade, DB};
use Livewire\Livewire;

// Conclusões das atividades pelo cadastro único (Categorias e motivos → Conclusões): docs/admin/CATALOGOS.md

uses(RefreshDatabase::class);

function conclusionList(string $slug): ConclusionList
{
    return ConclusionList::query()->where('slug', $slug)->firstOrFail();
}

function conclusion(string $slug, string $value): ActivityConclusion
{
    return ActivityConclusion::query()->where('conclusion_list_id', conclusionList($slug)->id)->where('value', $value)->firstOrFail();
}

it('nasce com as listas que estavam fixas no código, sem mudar valor, texto nem ordem', function () {
    foreach (ConclusionDefaults::all() as $slug => $list) {
        expect(Conclusions::options($slug))->toBe($list['options'], $slug);
    }

    expect(collect(SelectOptions::getSupervisionEnd())->pluck('value')->all())->toBe(['FISCALIZADO SEM PENDENCIAS', 'FISCALIZADO COM PENDENCIAS', 'OBRA NAO EXECUTADA'])
        ->and(SelectOptions::isValidReverseFluxConclusion('ESTUDO SIMPLES', 'LIGAGD'))->toBeTrue()
        ->and(SelectOptions::isValidReverseFluxConclusion('ESTUDO SIMPLES', 'PG'))->toBeFalse()
        ->and(SelectOptions::verifyNeedFilesReclaims('ANEXAR PDF'))->toBeTrue()
        ->and(SelectOptions::verifyNeedFilesReclaims('LIBERAR EO'))->toBeFalse();
});

it('admin adiciona, renomeia, desativa e reordena; o valor gravado não muda e o formulário acompanha', function () {
    $this->actingAs(User::factory()->create(['admin' => true, 'superadm' => false]));
    $list = conclusionList('desenho');

    $page = Livewire::test(Manager::class, ['only' => 'conclusoes'])
        ->call('select', 0, $list->id)
        ->assertSee('99 - ARQUIVADO')->assertSee('Regra do sistema')
        ->set('add.1', '15 - Aguardando cliente')->call('addItem', 1);

    $new = conclusion('desenho', 'AGUARDANDO CLIENTE');
    $page->call('edit', 1, $new->id)->set('form.name', '16 - Cliente avisado')->call('saveEdit')
        ->call('toggleActive', 1, conclusion('desenho', 'ORÇAMENTO PRÉVIO')->id)
        ->call('move', 1, $new->id, 'up');

    $options = Conclusions::options('desenho');
    expect($options['AGUARDANDO CLIENTE'])->toBe('16 - Cliente avisado')
        ->and($options)->not->toHaveKey('ORÇAMENTO PRÉVIO')
        ->and(array_slice(array_keys($options), -2))->toBe(['AGUARDANDO CLIENTE', 'ARQUIVADO']);

    // Desativada some da lista, mas continua visível na obra que já a tinha.
    $html = fn ($current) => Blade::render('<x-conclusion-options list="desenho" :current="$current" />', ['current' => $current]);
    expect($html(null))->not->toContain('ORÇAMENTO PRÉVIO')->and($html('ORÇAMENTO PRÉVIO'))->toContain('value="ORÇAMENTO PRÉVIO"');
});

it('protege o que o fluxo usa: listas do sistema, decisões de duas saídas, regras e conclusões já usadas', function () {
    $catalog = app(CatalogService::class);
    $denied  = fn (Closure $action, string $text) => expect($action)->toThrow(CatalogException::class, $text);

    $denied(fn () => $catalog->create('conclusoes', 0, null, ['name' => 'Outra atividade']), 'faz parte do sistema');
    $denied(fn () => $catalog->update('conclusoes', 0, conclusionList('desenho')->id, ['name' => 'x']), 'faz parte do sistema');
    $denied(fn () => $catalog->create('conclusoes', 1, conclusionList('fiscalizacao_d5')->id, ['name' => 'Talvez']), 'duas saídas');
    $denied(fn () => $catalog->createMany('conclusoes', 1, conclusionList('fiscalizacao_d5')->id, "A\nB"), 'duas saídas');
    $denied(fn () => $catalog->toggleActive('conclusoes', 1, conclusion('fiscalizacao', 'OBRA NAO EXECUTADA')->id), 'O fluxo depende');
    $denied(fn () => $catalog->update('conclusoes', 1, conclusion('fiscalizacao', 'OBRA NAO EXECUTADA')->id, ['active' => false]), 'O fluxo depende');
    $denied(fn () => $catalog->delete('conclusoes', 1, conclusion('desenho', 'ARQUIVADO')->id), 'regra ligada');
    $denied(fn () => $catalog->create('conclusoes', 1, conclusionList('desenho')->id, ['name' => '1 - Arquivado']), 'Já existe');

    // Texto muda mesmo no que é protegido.
    $catalog->update('conclusoes', 1, conclusion('fiscalizacao', 'OBRA NAO EXECUTADA')->id, ['name' => 'Obra não encontrada']);
    expect(Conclusions::options('fiscalizacao')['OBRA NAO EXECUTADA'])->toBe('Obra não encontrada');

    // Última ativa não desliga.
    $catalog->toggleActive('conclusoes', 1, conclusion('comissionamento', 'INSPECAO REJEITADA')->id);
    $denied(fn () => $catalog->toggleActive('conclusoes', 1, conclusion('comissionamento', 'INSPECAO APROVADA')->id), 'ao menos uma');

    // Usada não exclui; livre exclui.
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::table('analises')->insert(['production_id' => 1, 'conclusion' => 'PAGAMENTO PARCIAL']);
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    $denied(fn () => $catalog->delete('conclusoes', 1, conclusion('pagamento', 'PAGAMENTO PARCIAL')->id), 'já há obras');
    $catalog->delete('conclusoes', 1, conclusion('pagamento', 'LIBERACAO DE CARTA')->id);
    expect(Conclusions::options('pagamento'))->not->toHaveKey('LIBERACAO DE CARTA');
});

it('nenhuma view volta a listar conclusão à mão', function () {
    $values = collect(ConclusionDefaults::all())->flatMap(fn ($list) => array_keys($list['options']))->reject(fn ($v) => mb_strlen((string) $v) < 8)->unique();
    $found  = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views/livewire/services'), FilesystemIterator::SKIP_DOTS)) as $file) {
        $html = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents($file->getPathname()));

        foreach ($values as $value) {
            if (str_contains($html, '<option value="' . $value . '"')) {
                $found[] = $file->getFilename() . ': ' . $value;
            }
        }
    }

    expect($found)->toBe([]);
});
