<?php

use App\Models\{Company, Note, Production, Service};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

// Migration 2026_12_10_100000: a auditoria do despacho "em qualquer situação" gravou note_id = production_id.
// Corrige só o que tem Production com Nota; Production apagada fica como está (no QA do ES ela derrubava o UPDATE).

it('aponta a auditoria para a Nota da Production e ignora a Production que não existe mais', function () {
    $note    = Note::create(['note' => '500000' . random_int(1000, 9999), 'type_note' => 1, 'dt_status' => now(), 'nstats' => 'NEW']);
    $service = Service::firstOrCreate(['folder' => 'levantamento'], ['uuid' => (string) Str::uuid(), 'service' => 'Levantamento']);
    $company = Company::firstOrCreate(['name' => 'Empresa de teste'], ['email' => 'empresa@example.test']);
    $prod    = Production::create(['note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'status' => 2, 'completed' => false]);
    $orphan  = $prod->id + 1000;

    // Linhas como o bug gravou: note_id = id da Production (FK desligada para reproduzir o dado legado).
    Schema::disableForeignKeyConstraints();
    $wrong = DB::table('notetimelines')->insertGetId(['note_id' => $prod->id, 'production_id' => $prod->id, 'category' => 'bulk_any_status_dispatch', 'info' => 'x', 'status' => 2]);
    $gone  = DB::table('notetimelines')->insertGetId(['note_id' => $orphan, 'production_id' => $orphan, 'category' => 'bulk_any_status_dispatch', 'info' => 'x', 'status' => 2]);
    $other = DB::table('notetimelines')->insertGetId(['note_id' => $prod->id, 'production_id' => $prod->id, 'category' => 'outra', 'info' => 'x', 'status' => 2]);
    Schema::enableForeignKeyConstraints();

    $migration = require database_path('migrations/2026_12_10_100000_fix_note_id_of_bulk_any_status_dispatch_timelines.php');
    $migration->up();
    $migration->up(); // idempotente

    expect(DB::table('notetimelines')->where('id', $wrong)->value('note_id'))->toBe($note->id)
        ->and(DB::table('notetimelines')->where('id', $gone)->value('note_id'))->toBe($orphan)
        ->and(DB::table('notetimelines')->where('id', $other)->value('note_id'))->toBe($prod->id);
});
