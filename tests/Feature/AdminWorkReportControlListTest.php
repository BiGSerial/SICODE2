<?php

use App\Http\Livewire\Admin\Control\{WorkReportEdit, WorkReportList};
use App\Models\{Company, Note, Order, User, WorkReport};
use App\Services\WorkReports\WorkReportDataQuality;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

// Controle de dados → Informe de obra (docs/PADRAO_LISTAS_OPERACIONAIS.md §10 e WorkReportDataQuality).

function workReportControlFixture(): array
{
    $company = Company::create(['name' => 'Parceira Teste', 'email' => 'parceira@example.test']);
    $user    = User::factory()->create(['company_id' => $company->id]);
    $note    = Note::create(['note' => '7001000001', 'nstats' => 'NEW', 'type_note' => 1]);
    $order   = Order::create(['note_id' => $note->id, 'ordem' => '900000000001', 'statusSist' => 'LIB']);

    $make = fn (array $attrs = []) => WorkReport::create($attrs + [
        'note_id'     => $note->id,
        'company_id'  => $company->id,
        'user_id'     => $user->id,
        'date'        => '2026-11-01',
        'informed_at' => '2026-11-02 10:00:00',
        'canceled'    => false,
    ]);

    $ok = $make(['dd' => 'DD-OK']);
    $ok->Orders()->sync([$order->id]);

    $twin = $make(['dd' => 'DD-TWIN', 'approved' => true]);
    $twin->Orders()->sync([$order->id]);                                  // mesma ordem em dois informes ativos

    $bare     = $make(['dd' => 'DD-BARE', 'informed_at' => null]);          // sem ordens e sem data de informe
    $conflict = $make(['dd' => 'DD-CONFLICT', 'approved' => true, 'rejected' => true]);
    $canceled = $make(['dd' => 'DD-CANCELED', 'canceled' => true]);      // fora da conferência

    return compact('user', 'ok', 'twin', 'bare', 'conflict', 'canceled');
}

it('aponta as inconsistências de cada informe ativo com as regras da conferência', function () {
    $f      = workReportControlFixture();
    $issues = WorkReportDataQuality::issuesFor([$f['ok']->id, $f['twin']->id, $f['bare']->id, $f['conflict']->id, $f['canceled']->id]);

    expect($issues[$f['ok']->id])->toContain('shared_order')->not->toContain('no_orders')
        ->and($issues[$f['twin']->id])->toContain('shared_order')
        ->and($issues[$f['bare']->id])->toContain('no_orders', 'no_informed')
        ->and($issues[$f['conflict']->id])->toContain('conflict')
        ->and($issues[$f['canceled']->id])->toBe([]);
});

it('filtra pelos cartões de aprovação e de conferência, e os cartões contam no mesmo recorte', function () {
    $f = workReportControlFixture();

    Livewire::actingAs($f['user'])
        ->test(WorkReportList::class)
        ->assertSee('Informes de obra')
        ->assertViewHas('approvalCounts', fn ($c) => $c['total'] === 5 && $c['pending'] === 2 && $c['approved'] === 1 && $c['canceled'] === 1)
        ->assertViewHas('checkCounts', fn ($c) => $c['no_orders'] === 2 && $c['shared_order'] === 2 && $c['conflict'] === 1)
        ->call('toggleApproval', 'canceled')
        ->assertViewHas('lists', fn ($l) => $l->pluck('id')->all() === [$f['canceled']->id])
        ->call('toggleApproval', 'canceled')
        ->call('toggleCheck', 'no_orders')
        ->assertSet('check', 'no_orders')
        ->assertViewHas('lists', fn ($l) => $l->pluck('id')->sort()->values()->all() === collect([$f['bare']->id, $f['conflict']->id])->sort()->values()->all());
});

it('acha pela busca em massa e avisa o que não encontrou', function () {
    $f = workReportControlFixture();

    Livewire::actingAs($f['user'])
        ->test(WorkReportList::class)
        ->set('advancedSearch', "DD-BARE\n900000000001\nNAO-EXISTE")
        ->call('buscarMulti')
        ->assertViewHas('missing', ['NAO-EXISTE'])
        ->assertViewHas('lists', fn ($l) => $l->pluck('id')->contains($f['bare']->id) && $l->pluck('id')->contains($f['ok']->id));
});

it('remove o informe só depois de confirmar no modal', function () {
    $f = workReportControlFixture();

    $component = Livewire::actingAs($f['user'])->test(WorkReportList::class)->call('askRemove', $f['bare']->id);

    expect(WorkReport::find($f['bare']->id))->not->toBeNull();

    $component->assertSet('removeId', $f['bare']->id)->call('confirmRemove')->assertSet('removeId', null);

    expect(WorkReport::find($f['bare']->id))->toBeNull();
});

it('trata a aprovação como escolha única e exige escolher quando o registro chegou em conflito', function () {
    $f = workReportControlFixture();

    $editor = Livewire::actingAs($f['user'])->test(WorkReportEdit::class)
        ->call('getInfoResponse', $f['conflict'], 'orders')
        ->assertSet('activeTab', 'orders')
        ->assertSet('approval', '')
        ->call('save')
        ->assertHasErrors(['approval' => 'required']);

    expect(collect($editor->get('diagnostics'))->pluck('key'))->toContain('conflict', 'no_orders');

    $editor->set('approval', 'rejected')->call('save')->assertHasNoErrors();

    $fresh = $f['conflict']->fresh();
    expect($fresh->rejected)->toBeTrue()->and($fresh->approved)->toBeFalse()
        ->and(collect($editor->get('diagnostics'))->pluck('key'))->not->toContain('conflict');
});

it('fecha o editor sem gravar', function () {
    $f = workReportControlFixture();

    Livewire::actingAs($f['user'])->test(WorkReportEdit::class)
        ->call('getInfoResponse', $f['ok'])
        ->set('workReport.dd', 'ALTERADO')
        ->call('closeEditor')
        ->assertSet('workReport', null);

    expect($f['ok']->fresh()->dd)->toBe('DD-OK');
});

it('recusa um ID de nota inexistente com mensagem, sem erro de banco', function () {
    $f = workReportControlFixture();

    Livewire::actingAs($f['user'])->test(WorkReportEdit::class)
        ->call('getInfoResponse', $f['ok'])
        ->set('workReport.note_id', 999999999)
        ->call('save')
        ->assertHasErrors(['workReport.note_id' => 'exists']);

    expect($f['ok']->fresh()->note_id)->toBe($f['ok']->note_id);
});

it('desassocia a produção do informe onde ela está ativa, mesmo com outro informe da nota aberto', function () {
    $f       = workReportControlFixture();
    $service = \App\Models\Service::create(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'service' => 'Medicao', 'folder' => 'medicao']);
    $prod    = \App\Models\Production::create(['note_id' => $f['ok']->note_id, 'company_id' => $f['ok']->company_id, 'service_id' => $service->uuid, 'completed' => false, 'confirmed' => false, 'status' => 2]);
    \App\Models\WorkReportFlowProduction::create([
        'work_report_id' => $f['twin']->id, 'production_id' => $prod->id, 'stage' => \App\Models\WorkReportFlowProduction::STAGE_PAYMENT,
        'final_scope'    => 'general', 'is_current' => true, 'source' => 'test',
    ]);
    \Illuminate\Support\Facades\Bus::fake([\App\Jobs\ResyncNoteInformFlowsJob::class]);

    Livewire::actingAs($f['user'])->test(WorkReportEdit::class)
        ->call('getInfoResponse', $f['ok'])
        ->call('setActiveTab', 'productions')
        ->assertSet("productionTargetWorkReportIds.{$prod->id}", $f['twin']->id)
        ->assertSeeHtml("requestDetachProduction({$prod->id})")
        ->assertDontSeeHtml("requestAssociateProduction({$prod->id})")
        ->set("productionTargetWorkReportIds.{$prod->id}", $f['ok']->id)
        ->assertSeeHtml("requestAssociateProduction({$prod->id})")
        ->assertDontSeeHtml("requestDetachProduction({$prod->id})")
        ->set("productionTargetWorkReportIds.{$prod->id}", $f['twin']->id)
        ->call('requestDetachProduction', $prod->id)
        ->call('detachProduction');

    expect(\App\Models\WorkReportFlowProduction::where('production_id', $prod->id)->where('is_current', true)->exists())->toBeFalse();
});
