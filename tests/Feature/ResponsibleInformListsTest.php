<?php

use App\Enum\AdsRequestStatus;
use App\Http\Livewire\Engineers\{PartialHist, Workedlist as EngineerWorkedlist};
use App\Http\Livewire\Responsible\{AdsRequests, Workedlist as ResponsibleWorkedlist};
use App\Jobs\Ads\ExportResponsibleAdsRequestsJob;
use App\Jobs\Engineers\{ExportPartialHistoryJob, WorkedListExportJob};
use App\Models\{AdsRequest, Company, Note, Order, Partial, User, WorkReport};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;

uses(RefreshDatabase::class);

/*
 * Telas de informes do Responsável no padrão de listas operacionais (docs/PADRAO_LISTAS_OPERACIONAIS.md):
 * Lista de informes (unificada com a da Engenharia), Histórico de parciais (compartilhado) e Solicitações de ADS.
 * O Responsável não pode ter nada exclusivo da Engenharia.
 */

function rilCompany(string $name = null): Company
{
    return Company::query()->create(['name' => $name ?? 'Empreiteira ' . fake()->unique()->word(), 'email' => fake()->unique()->safeEmail()]);
}

function rilUser(Company $company, array $attributes = []): User
{
    return User::factory()->create(array_merge([
        'company_id' => $company->id, 'superadm' => false, 'admin' => false, 'management' => false, 'operator' => false, 'user' => false,
        'contract'   => false, 'first_pass' => false, 'bypassprod' => false, 'engineer' => false, 'onlyparner' => false, 'responsible' => false,
        'btzero'     => false, 'can_dispatch' => false, 'analyst' => false,
    ], $attributes));
}

function rilNote(string $note, string $order, array $attributes = []): Note
{
    $model = Note::query()->create(array_merge(['note' => $note, 'lexp' => 'Campinas', 'nexp' => 'Campinas', 'rubrica' => 'RUB-A'], $attributes));
    Order::query()->create(['note_id' => $model->id, 'ordem' => $order, 'statusSist' => 'LIB']);

    return $model;
}

function rilReport(Company $company, User $user, Note $note, array $attributes = []): WorkReport
{
    return WorkReport::query()->create(array_merge([
        'note_id'     => $note->id, 'company_id' => $company->id, 'user_id' => $user->id, 'date' => '2026-08-01',
        'informed_at' => '2026-08-01 08:00:00', 'responsible' => 'Fulano', 'team' => 'Equipe 1',
    ], $attributes));
}

function rilPartial(Company $company, Note $note, array $attributes = []): Partial
{
    return Partial::forceCreate(array_merge(['note_id' => $note->id, 'company_id' => $company->id, 'scope' => 'network', 'value' => 10, 'allow' => true], $attributes));
}

beforeEach(function () {
    $this->company     = rilCompany('Empreiteira Alfa');
    $this->other       = rilCompany('Empreiteira Beta');
    $this->responsible = rilUser($this->company, ['responsible' => true]);
    $this->engineer    = rilUser($this->company, ['engineer' => true]);
    $this->partner     = rilUser($this->company, ['onlyparner' => true]);
});

// ---------------------------------------------------------------- Lista de informes

it('a lista de informes renderiza para o Responsável e para a Engenharia, no padrão de controle', function () {
    Livewire::actingAs($this->responsible)->test(ResponsibleWorkedlist::class)
        ->assertOk()->assertSee('Lista de informes')->assertSee('Controle · Responsável');

    Livewire::actingAs($this->engineer)->test(EngineerWorkedlist::class)
        ->assertOk()->assertSee('Controle · Engenharia');
});

it('o Responsável não abre a lista da Engenharia (e vice-versa)', function () {
    Livewire::actingAs($this->responsible)->test(EngineerWorkedlist::class)->assertForbidden();
    Livewire::actingAs($this->engineer)->test(ResponsibleWorkedlist::class)->assertForbidden();
});

it('o Responsável vê só informes não rejeitados das suas empresas, sem o seletor de situação nem o dossiê da Engenharia', function () {
    rilReport($this->company, $this->partner, rilNote('710001', 'ORD-1'));
    rilReport($this->company, $this->partner, rilNote('710002', 'ORD-2'), ['rejected' => true]);
    rilReport($this->other, $this->partner, rilNote('710003', 'ORD-3'));

    Livewire::actingAs($this->responsible)->test(ResponsibleWorkedlist::class)
        ->assertSee('710001')->assertDontSee('710002')->assertDontSee('710003')
        ->assertDontSee('engineers.inform-detail')->assertSee('partner.show.show-work-form')
        ->assertDontSee('informListSituation')
        // Mesmo forçando pelo navegador, a situação não sai de "informados".
        ->set('situacao', 'rejeitados')->assertSet('situacao', 'informados')
        ->assertSee('710001')->assertDontSee('710002');
});

it('a Engenharia vê rejeitados pelo seletor de situação e abre o dossiê', function () {
    rilReport($this->company, $this->partner, rilNote('720001', 'ORD-1'));
    rilReport($this->company, $this->partner, rilNote('720002', 'ORD-2'), ['rejected' => true]);

    Livewire::actingAs($this->engineer)->test(EngineerWorkedlist::class)
        ->assertSee('720001')->assertDontSee('720002')->assertSee('engineers.inform-detail')->assertSee('informListSituation')
        ->set('situacao', 'rejeitados')->assertSee('720002')->assertDontSee('720001');
});

it('os filtros vêm da URL e filtram; a busca filtra; limpar volta tudo', function () {
    rilReport($this->company, $this->partner, rilNote('730001', 'ORD-A', ['rubrica' => 'RUB-A']));
    rilReport($this->company, $this->partner, rilNote('730002', 'ORD-B', ['rubrica' => 'RUB-B']));

    Livewire::withQueryParams(['f' => ['rubrica' => ['RUB-B']]])->actingAs($this->responsible)->test(ResponsibleWorkedlist::class)
        ->assertSet('filters', ['rubrica' => ['RUB-B']])
        ->assertSee('730002')->assertDontSee('730001')
        ->call('clearAllCriteria')->assertSee('730001')->assertSee('730002')
        ->set('search', '30001')->assertSee('730001')->assertDontSee('730002')
        ->set('search', '')
        ->set('advanceSearch', "730002\n999999")->call('applyMultiSearch')->assertSee('730002')->assertDontSee('730001');
});

it('o filtro de empresa só reduz o escopo: empresa fora do alcance é descartada', function () {
    rilReport($this->company, $this->partner, rilNote('740001', 'ORD-1'));
    rilReport($this->other, $this->partner, rilNote('740002', 'ORD-2'));

    Livewire::withQueryParams(['f' => ['company' => [$this->other->id]]])->actingAs($this->responsible)->test(ResponsibleWorkedlist::class)
        ->assertSet('filters', [])
        ->assertSee('740001')->assertDontSee('740002');
});

it('o cartão da ADS filtra e o Excel do Responsável sai com o perfil dele e os filtros da tela', function () {
    Bus::fake();
    rilReport($this->company, $this->partner, rilNote('750001', 'ORD-1'));

    Livewire::actingAs($this->responsible)->test(ResponsibleWorkedlist::class)
        ->call('quickAds', 'com')->assertSet('ads', 'com')->assertDontSee('750001')
        ->call('quickAds', 'com')->assertSet('ads', '')->assertSee('750001')
        ->call('applyListFilters', ['rubrica' => ['RUB-A']])
        ->call('exportToExcel');

    Bus::assertDispatched(WorkedListExportJob::class, fn ($job) => $job->profile === 'responsible'
        && $job->params['rubrica'] === ['RUB-A'] && $job->params['situacao'] === 'informados');
});

it('o Excel do Responsável não traz rejeitados mesmo com a situação adulterada', function () {
    rilReport($this->company, $this->partner, rilNote('760001', 'ORD-1'));
    rilReport($this->company, $this->partner, rilNote('760002', 'ORD-2'), ['rejected' => true]);

    $query = app(\App\Services\Engineers\WorkedListQuery::class);
    $job   = new WorkedListExportJob(['situacao' => 'todos'], $this->responsible->id, 'responsible');

    // Mesma normalização que o job aplica antes de consultar.
    $params = $job->profile === 'responsible' ? array_merge($job->params, ['situacao' => 'informados']) : $job->params;
    $notes  = $query->withRelations($query->query($this->responsible, $query->normalize($params)))->get()->pluck('Note.note')->all();

    expect($notes)->toBe(['760001']);
});

it('baixar arquivo só vale para nota de informe visível na tela', function () {
    $mine    = rilNote('770001', 'ORD-1');
    $foreign = rilNote('770002', 'ORD-2');
    rilReport($this->company, $this->partner, $mine);
    rilReport($this->other, $this->partner, $foreign);
    $file = \App\Models\File::query()->forceCreate(['note_id' => $foreign->id, 'file_name' => 'x.pdf', 'path' => 'nao/existe.pdf']);

    Livewire::actingAs($this->responsible)->test(ResponsibleWorkedlist::class)
        ->call('downloadFile', $file->id)
        ->assertDispatchedBrowserEvent('swal');
});

// ---------------------------------------------------------------- Histórico de parciais

it('o histórico de parciais abre para o Responsável puro (antes o dossiê da Engenharia derrubava a tela com 403)', function () {
    rilPartial($this->company, rilNote('780001', 'ORD-1'));

    Livewire::actingAs($this->responsible)->test(PartialHist::class, ['profile' => 'responsible'])
        ->assertOk()->assertSee('780001')
        ->assertDontSee('Aguardando aprovação')->assertDontSee(route('engineers.info.parcial'))
        ->assertDontSee('engineers.inform-detail')->assertSee('partner.show.show-partial-info');
});

it('a Engenharia tem o atalho para a aprovação e o dossiê', function () {
    rilPartial($this->company, rilNote('781001', 'ORD-1'));

    Livewire::actingAs($this->engineer)->test(PartialHist::class)
        ->assertOk()->assertSee('781001')->assertSee('Aguardando aprovação')->assertSee('engineers.inform-detail');
});

it('o Responsável não vira Engenharia adulterando o perfil, nem abre o perfil da Engenharia', function () {
    Livewire::actingAs($this->responsible)->test(PartialHist::class)->assertForbidden();

    Livewire::actingAs($this->responsible)->test(PartialHist::class, ['profile' => 'responsible'])
        ->set('profile', 'engineer')->assertForbidden();

    // Nem a Engenharia troca o perfil pelo navegador: ele vem da rota.
    Livewire::actingAs($this->engineer)->test(PartialHist::class)
        ->set('profile', 'responsible')->assertForbidden();
});

it('o histórico de parciais filtra pela URL, pelo cartão de etapa e pela busca; o Excel leva os mesmos filtros', function () {
    Bus::fake();
    rilPartial($this->company, rilNote('790001', 'ORD-1'));
    rilPartial($this->company, rilNote('790002', 'ORD-2'), ['deny' => true, 'allow' => false]);

    Livewire::withQueryParams(['f' => ['status' => ['rejected']]])->actingAs($this->responsible)->test(PartialHist::class, ['profile' => 'responsible'])
        ->assertSee('790002')->assertDontSee('790001')
        ->call('quickStatus', 'rejected')->assertSet('filters', [])->assertSee('790001')
        ->set('search', 'ORD-1')->assertSee('790001')->assertDontSee('790002')
        ->call('exportToExcel');

    Bus::assertDispatched(ExportPartialHistoryJob::class, fn ($job) => $job->filters['search'] === 'ORD-1');
});

// ---------------------------------------------------------------- Solicitações de ADS

it('as solicitações de ADS renderizam para Responsável e Engenharia e barram quem não tem nenhum dos dois', function () {
    Livewire::actingAs($this->responsible)->test(AdsRequests::class)->assertOk()->assertSee('Solicitações de ADS');
    Livewire::actingAs($this->engineer)->test(AdsRequests::class)->assertOk();
    Livewire::actingAs(rilUser($this->company, ['user' => true]))->test(AdsRequests::class)->assertForbidden();
});

it('a empresa do pedido precisa ser uma das do usuário (valor adulterado é descartado)', function () {
    $note = rilNote('800001', 'ORD-1');

    Livewire::actingAs($this->responsible)->test(AdsRequests::class)
        ->set('companyId', $this->other->id)->assertSet('companyId', null)
        ->set('companyId', $this->company->id)->assertSet('companyId', $this->company->id)
        ->set('notesInput', '800001')->call('analyzeNotes')
        ->assertSet('previewItems.800001.status_tone', 'green');
});

it('o histórico de ADS filtra por empresa (URL) e busca, e o Excel lê os mesmos filtros', function () {
    Bus::fake();
    $a = rilNote('810001', 'ORD-1');
    $b = rilNote('810002', 'ORD-2');

    foreach ([[$a, $this->company], [$b, $this->other]] as [$note, $company]) {
        AdsRequest::query()->create([
            'requested_by' => $this->responsible->id, 'company_id' => $company->id, 'note_id' => $note->id, 'batch_id' => (string) \Illuminate\Support\Str::uuid(),
            'partner'      => false, 'completed' => true, 'status' => AdsRequestStatus::DONE, 'version' => 1,
        ]);
    }

    Livewire::withQueryParams(['aba' => 'history', 'f' => ['company' => [$this->company->id]]])->actingAs($this->responsible)->test(AdsRequests::class)
        ->assertSee('810001')->assertDontSee('810002')
        ->call('clearHistoryFilters')->assertSee('810002')
        ->set('historySearch', '810002')->assertSee('810002')->assertDontSee('810001')
        ->call('exportHistory');

    Bus::assertDispatched(ExportResponsibleAdsRequestsJob::class, fn ($job) => $job->filters['search'] === '810002');

    $rows = app(\App\Services\Ads\ResponsibleAdsRequestsQuery::class)->history(['search' => '810002'])->get();
    expect($rows->pluck('note.note')->all())->toBe(['810002']);
});

// ---------------------------------------------------------------- Padrão visual

it('as views das telas de informes seguem o padrão (sem CSS/JS inline, cor literal, filtro legado nem classes Bootstrap de cor)', function () {
    foreach (['engineers/workedlist', 'engineers/partial-hist', 'responsible/ads-requests'] as $view) {
        $source = file_get_contents(resource_path("views/livewire/{$view}.blade.php"));

        expect($source)
            ->toContain('closure-dash my-panel ops-list ops-control')
            ->not->toContain('<style')->not->toContain('<script')
            ->not->toContain("components.filter.filter")
            ->not->toContain('text-bg-')->not->toContain('table-danger')->not->toContain('table-striped')
            ->not->toMatch('/#[0-9a-fA-F]{3,6}\b/')->not->toMatch('/rgba?\(/')
            ->not->toMatch('/style="[^"]*(color|background|cursor)/')
            ->not->toContain('confirm(');

        if (str_contains($source, 'wire:model') && str_contains($source, 'x-ops.search')) {
            expect($source)->toMatch('/x-ops\.search wire:model\.live\.debounce\.500ms/');
        }
    }

    expect(file_exists(resource_path('views/livewire/responsible/workedlist.blade.php')))->toBeFalse();
});
