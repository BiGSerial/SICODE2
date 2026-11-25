<?php

use App\Models\{Company, Holiday, Note, Production, Service, SystemSetting, User};
use App\Services\Home\MyPanel\MyPanelAnalytics;
use App\Services\Process\ProcessClock;
use App\Services\Reports\TeamPanel\TeamPanelAnalytics;
use App\Support\SicodeRules;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache, DB};

// Meu painel e Painel da equipe com as regras parametrizadas do processo pós-obra (ProcessClock, as mesmas do relatório Pós Obra):
// Fiscalização do despacho (ou do início parametrizado, se despachada antes), Medição do próprio despacho, informe da própria atividade,
// unidade dias úteis/corridos e o prazo da etapa como referência; tempo médio contado igual.

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-11-24 12:00:00');   // terça
    Cache::flush();
});

afterEach(fn () => Carbon::setTestNow());

function clockRule(string $key, string $value): void
{
    SystemSetting::setValue(SicodeRules::databaseRuleKey("post_work_process.{$key}"), $value);
}

function clockFixture(): array
{
    $company = Company::query()->create(['name' => 'Empresa Relógio', 'email' => uniqid('r') . '@example.com']);
    $me      = User::factory()->create(['company_id' => $company->id, 'name' => 'Fiscal Teste', 'superadm' => false, 'management' => false]);
    $fiscal  = Service::query()->create(['service' => 'Fiscalização', 'folder' => 'fiscalizacao', 'construction' => true]);
    $payment = Service::query()->create(['service' => 'Medição', 'folder' => 'pagamento', 'post_construction' => true]);

    return compact('company', 'me', 'fiscal', 'payment');
}

/** Informe (com ADS opcional) de uma Nota; devolve o id do informe. */
function clockInforme(array $f, Note $note, string $informedAt, ?string $adsAt = null): int
{
    $id = DB::table('work_reports')->insertGetId([
        'note_id'    => $note->id, 'company_id' => $f['company']->id, 'informed_at' => $informedAt, 'canceled' => false, 'rejected' => false,
        'created_at' => $informedAt, 'updated_at' => $informedAt,
    ]);

    if ($adsAt) {
        DB::table('adsforms')->insert(['work_report_id' => $id, 'note_id' => $note->id, 'user_id' => $f['me']->id, 'amount' => 10, 'partial' => false, 'created_at' => $adsAt, 'updated_at' => $adsAt]);
    }

    return $id;
}

function clockProduction(array $f, Note $note, Service $service, array $attrs): Production
{
    return Production::query()->create($attrs + [
        'note_id' => $note->id, 'service_id' => $service->uuid, 'company_id' => $f['company']->id, 'user_id' => $f['me']->id,
        'status'  => 2, 'completed' => false, 'rejected' => false, 'd5' => false,
    ]);
}

function clockOpen(array $f, int $productionId): array
{
    return collect(app(MyPanelAnalytics::class)->snapshot($f['me']->id, [])['open'])->firstWhere('production_id', $productionId);
}

it('conta a fiscalização da ADS quando o despacho veio antes dela (contagem pela ADS, dias corridos)', function () {
    clockRule('start_basis', SicodeRules::POST_WORK_PROCESS_START_ADS);
    clockRule('business_days', '0');
    clockRule('limits.fiscalization', '6');
    $f    = clockFixture();
    $note = Note::query()->create(['note' => 'CK-1', 'type_note' => 1]);
    clockInforme($f, $note, '2026-11-10 09:00:00', '2026-11-13 15:00:00');

    // Despachada no dia seguinte ao informe, antes da ADS.
    $p   = clockProduction($f, $note, $f['fiscal'], ['dispatch_at' => '2026-11-11 08:00:00', 'att_at' => '2026-11-11 09:00:00']);
    $row = clockOpen($f, $p->id);

    expect($row['basis'])->toBe('ADS')
        ->and($row['since']->format('Y-m-d H:i'))->toBe('2026-11-13 15:00')
        ->and($row['age_days'])->toBe(11)            // 13/11 → 24/11, corridos
        ->and($row['limit'])->toBe(6)
        ->and($row['late'])->toBeTrue()
        ->and($row['unit'])->toBe('dias corridos');
});

it('conta a medição do próprio despacho, não do informe da Nota', function () {
    clockRule('business_days', '0');
    clockRule('limits.measurement', '7');
    $f    = clockFixture();
    $note = Note::query()->create(['note' => 'CK-2', 'type_note' => 1]);
    clockInforme($f, $note, '2026-09-01 09:00:00');

    $p   = clockProduction($f, $note, $f['payment'], ['dispatch_at' => '2026-11-20 08:00:00', 'att_at' => '2026-11-21 08:00:00']);
    $row = clockOpen($f, $p->id);

    expect($row['basis'])->toBe('despacho')
        ->and($row['age_days'])->toBe(4)              // 20/11 → 24/11 (antes eram 84 dias desde o informe)
        ->and($row['limit'])->toBe(7)
        ->and($row['late'])->toBeFalse();
});

it('usa o informe da própria atividade (Rede × Ligação), não o mais recente da Nota', function () {
    clockRule('start_basis', SicodeRules::POST_WORK_PROCESS_START_ADS);
    clockRule('business_days', '0');
    $f    = clockFixture();
    $note = Note::query()->create(['note' => 'CK-3', 'type_note' => 1]);
    $rede = clockInforme($f, $note, '2026-11-02 09:00:00', '2026-11-05 10:00:00');
    clockInforme($f, $note, '2026-11-18 09:00:00', '2026-11-21 10:00:00');   // Ligação, mais recente

    // A fiscalização é da Rede: despachada antes da ADS da Rede → conta da ADS da Rede (não da Ligação).
    $p = clockProduction($f, $note, $f['fiscal'], ['dispatch_at' => '2026-11-03 08:00:00', 'att_at' => '2026-11-03 09:00:00']);
    DB::table('work_report_flow_productions')->insert([
        'work_report_id' => $rede, 'production_id' => $p->id, 'stage' => 'fiscalization', 'is_current' => 1,
        'linked_at'      => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $row = clockOpen($f, $p->id);

    expect($row['informed_at']->toDateString())->toBe('2026-11-02')
        ->and($row['since']->format('Y-m-d H:i'))->toBe('2026-11-05 10:00')
        ->and($row['age_days'])->toBe(19);
});

it('calcula o tempo médio das concluídas na unidade parametrizada (dias úteis sem fim de semana e feriado)', function () {
    $f    = clockFixture();
    $note = Note::query()->create(['note' => 'CK-4', 'type_note' => 1]);
    clockInforme($f, $note, '2026-11-05 09:00:00');

    // Medição despachada sexta 10:00 e concluída segunda 10:00: 3 dias corridos, 1 dia útil (14 h de sexta + 10 h de segunda).
    clockProduction($f, $note, $f['payment'], [
        'dispatch_at' => '2026-11-06 10:00:00', 'att_at' => '2026-11-06 10:00:00', 'completed' => true, 'completed_at' => '2026-11-09 10:00:00', 'status' => 5,
    ]);

    $panel = app(MyPanelAnalytics::class)->snapshot($f['me']->id, ['from' => '2026-11-01', 'to' => '2026-11-24']);
    $row   = collect($panel['activities'])->firstWhere('service', 'Medição');

    expect($row['avg_total'])->toEqual(86400.0)
        ->and($row['unit'])->toBe('dias úteis')
        ->and($row['limit'])->toBe(3)
        ->and(collect($panel['stages'])->firstWhere('key', 'total')['seconds'])->toEqual(86400.0);

    clockRule('business_days', '0');
    Cache::flush();
    $calendar = collect(app(MyPanelAnalytics::class)->snapshot($f['me']->id, ['from' => '2026-11-01', 'to' => '2026-11-24'])['activities'])->firstWhere('service', 'Medição');
    expect($calendar['avg_total'])->toEqual(3 * 86400.0);
});

it('não conta feriado do estado como dia útil', function () {
    Holiday::query()->create(['state' => strtoupper((string) config('sicode.ruleset', 'es')), 'year' => 2026, 'date' => '2026-11-20', 'name' => 'Feriado teste']);
    $clock = app(ProcessClock::class);

    // Quinta 19/11 → terça 24/11: sexta é feriado, sábado e domingo não contam → segunda e terça.
    expect($clock->daysBetween(Carbon::parse('2026-11-19 10:00'), Carbon::parse('2026-11-24 10:00')))->toBe(2)
        ->and($clock->elapsedSeconds('fiscalizacao', Carbon::parse('2026-11-19 12:00'), Carbon::parse('2026-11-23 12:00')))->toEqual(24 * 3600.0)
        ->and($clock->elapsedSeconds('analises', Carbon::parse('2026-11-19 12:00'), Carbon::parse('2026-11-23 12:00')))->toEqual(4 * 86400.0);
});

it('o Painel da equipe usa as mesmas regras', function () {
    clockRule('business_days', '0');
    $f    = clockFixture();
    $note = Note::query()->create(['note' => 'CK-6', 'type_note' => 1]);
    clockInforme($f, $note, '2026-09-01 09:00:00');
    $p = clockProduction($f, $note, $f['payment'], ['dispatch_at' => '2026-11-20 08:00:00', 'att_at' => '2026-11-21 08:00:00']);

    $row = collect(app(TeamPanelAnalytics::class)->snapshot([])['open'])->firstWhere('production_id', $p->id);

    expect($row['basis'])->toBe('despacho')
        ->and($row['age_days'])->toBe(4)
        ->and($row['limit'])->toBe(3);
});
