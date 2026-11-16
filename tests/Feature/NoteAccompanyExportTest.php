<?php

use App\Http\Livewire\Services\Analises\Accompany\Main as AnalisesAccompany;
use App\Jobs\Services\ExportNoteAccompanyListJob;
use App\Models\{Company, Note, Production, Service, User};
use App\Services\Accompany\{NoteAccompanyQuery, NoteAccompanyRowPresenter};
use App\Services\Files\ExportStorage;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Bus, Notification, Storage};
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

// Excel do Acompanhamento de Serviços "por nota" (Análises, Pré-análise, Cadastro, Incorporação, Reverso): mesma consulta da tela,
// cada dado na sua coluna (nada mesclado) e a aba Controle Exportacao.

uses(RefreshDatabase::class);

beforeEach(function () {
    Carbon::setTestNow('2026-11-16 10:00:00');
    Notification::fake();
    Storage::fake('local');
});

afterEach(fn () => Carbon::setTestNow());

function accompanyExportFixture(string $folder = 'analises'): array
{
    $service = Service::create(['service' => 'Análises', 'folder' => $folder]);
    $company = Company::create(['name' => 'Empresa Teste', 'email' => 'teste@example.com']);
    $worker  = User::factory()->create(['company_id' => $company->id, 'name' => 'Maria Analista', 'superadm' => false]);
    $other   = User::factory()->create(['company_id' => $company->id, 'name' => 'João Outro', 'superadm' => false]);

    $make = function (string $note, string $rubrica, User $user, bool $completed = false) use ($service, $company) {
        $n = Note::create(['note' => $note, 'numPedido' => '17' . substr($note, 2), 'material' => 'LN INSTALACAO', 'rubrica' => $rubrica,
            'lexp'                => 'VITORIA', 'group1' => 'ZN', 'group2' => 'G2', 'dt_created' => '2026-11-04', 'days_left' => 11, 'type_note' => 1]);

        return Production::create([
            'note_id' => $n->id, 'service_id' => $service->uuid, 'company_id' => $company->id, 'user_id' => $user->id,
            'status'  => 2, 'completed' => $completed, 'att_at' => '2026-11-13 09:30:00',
        ]);
    };

    $make('4000003001', 'Mercado', $worker);
    $make('4000003002', 'BT Zero', $worker);
    $make('4000003003', 'Mercado', $worker, true);   // concluída: fora da fila
    $make('4000003004', 'Mercado', $other);          // fila de outro usuário

    return [$service, $worker, $other];
}

function runAccompanyExport(array $params, User $user): ?\PhpOffice\PhpSpreadsheet\Spreadsheet
{
    (new ExportNoteAccompanyListJob($params, $user->id))->handle(app(NoteAccompanyQuery::class), app(NoteAccompanyRowPresenter::class), app(ExportStorage::class));

    $file = collect(Storage::disk('local')->files('exports'))->first();

    return $file ? IOFactory::load(Storage::disk('local')->path($file)) : null;
}

it('a tela manda para o Job a fila e os mesmos critérios da busca e dos filtros', function () {
    Bus::fake();
    [$service, $worker] = accompanyExportFixture();

    Livewire::actingAs($worker)->test(AnalisesAccompany::class, ['service' => $service->uuid])
        ->set('search', '4000003001')
        ->call('applyListFilters', ['rubrica' => ['Mercado']])
        ->call('exportExcel');

    Bus::assertDispatched(ExportNoteAccompanyListJob::class, fn ($job) => $job->params['service_uuid'] === $service->uuid
        && $job->params['target_user_id'] === (string) $worker->id
        && $job->params['search'] === '4000003001'
        && $job->params['rubrica'] === ['Mercado']
        && (string) $job->userId === (string) $worker->id);
});

it('exporta só a fila em aberto do usuário, com cada dado em sua coluna e a aba de controle', function () {
    [$service, $worker] = accompanyExportFixture();

    $book = runAccompanyExport(['service_uuid' => $service->uuid, 'target_user_id' => (string) $worker->id], $worker);
    // Linha 1 é o título do padrão de estilo; o cabeçalho vem na 2.
    $sheet = array_slice($book->getSheetByName('Acompanhamento')->toArray(), 1);
    $head  = $sheet[0];
    $col   = fn (string $name) => array_search($name, $head, true);

    expect($book->getSheetNames())->toBe(['Acompanhamento', 'Controle Exportacao'])
        ->and($book->getSheetByName('Acompanhamento')->getCell('A1')->getValue())->toBe('SICODE - ACOMPANHAMENTO')
        ->and(count($sheet))->toBe(3)   // cabeçalho + 2 notas em aberto
        ->and($head)->toContain('Nota/OV', 'Rubrica', 'Pedido', 'Material', 'Grupo 2', 'Data de vencimento (prazo real)', 'Dias para vencer', 'Status')
        ->and(collect($sheet)->slice(1)->pluck($col('Nota/OV'))->all())->toEqualCanonicalizing(['4000003001', '4000003002'])
        ->and($sheet[1][$col('Rubrica')])->not->toBeEmpty()
        ->and($sheet[1][$col('Pedido')])->toStartWith('17')
        ->and($sheet[1][$col('Material')])->toBe('LN INSTALACAO');

    $audit = collect(array_slice($book->getSheetByName('Controle Exportacao')->toArray(), 2))->mapWithKeys(fn ($r) => [$r[0] => $r[1]]);
    expect($audit['Usuário'])->toBe('Maria Analista')
        ->and($audit['Fila de'])->toBe('Maria Analista')
        ->and((int) $audit['Total de Notas/OVs'])->toBe(2);
});

it('respeita a busca e os filtros da tela', function () {
    [$service, $worker] = accompanyExportFixture();

    $sheet = array_slice(runAccompanyExport(['service_uuid' => $service->uuid, 'target_user_id' => (string) $worker->id, 'rubrica' => ['BT Zero']], $worker)
        ->getSheetByName('Acompanhamento')->toArray(), 1);

    expect(count($sheet))->toBe(2)->and($sheet[1][0])->toBe('4000003002');
});

it('Cadastro não tem a coluna Grupo 2 e mostra há quanto tempo está em pausa', function () {
    [$service, $worker] = accompanyExportFixture('cadastro');

    $head = runAccompanyExport(['service_uuid' => $service->uuid, 'target_user_id' => (string) $worker->id], $worker)
        ->getSheetByName('Acompanhamento')->toArray()[1];

    expect($head)->not->toContain('Grupo 2')->and($head)->toContain('Em pausa há');
});

it('a fila de outro usuário só sai para o superadm', function () {
    [$service, $worker, $other] = accompanyExportFixture();

    expect(runAccompanyExport(['service_uuid' => $service->uuid, 'target_user_id' => (string) $other->id], $worker))->toBeNull();
});
