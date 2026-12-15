<?php

use App\Http\Livewire\Engineers\{JustifyViab as EngineerJustifyViab, ReturnInternList as EngineerReturnInternList};
use App\Http\Livewire\Responsible\{JustifyViab as ResponsibleJustifyViab, ReturnInternList as ResponsibleReturnInternList};
use App\Jobs\Viability\ExportViabilityReviewListJob;
use App\Models\{City, Company, Note, Order, Reclaim, TacitComment, User, Viability};
use App\Notifications\SystemNotification;
use App\Services\Files\ExportStorage;
use App\Services\Viability\ViabilityReviewProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Notification, Queue};
use Livewire\Livewire;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

// Avaliação de justificativas e Retorno interno da viabilidade (Responsável × Engenharia), padrão de listas operacionais.

function rjUser(array $flags = []): User
{
    $user = User::factory()->create(array_merge([
        'superadm'   => false, 'admin' => false, 'management' => false, 'operator' => false, 'user' => false, 'contract' => false,
        'first_pass' => false, 'bypassprod' => false, 'engineer' => false, 'onlyparner' => false, 'responsible' => false,
        'btzero'     => false, 'can_dispatch' => false, 'analyst' => false, 'legal_controller' => false, 'legal_field' => false, 'legal_manager' => false,
    ], $flags));

    // Escopo de visibilidade (visibleUserIdsForWork): cada usuário enxerga a si mesmo pela hierarquia.
    DB::table('user_closure')->insertOrIgnore(['ancestor_id' => $user->id, 'descendant_id' => $user->id, 'depth' => 0]);

    return $user;
}

function rjCompany(): Company
{
    return Company::query()->create(['name' => 'Empreiteira ' . fake()->unique()->word(), 'email' => fake()->unique()->safeEmail()]);
}

function rvViability(User $engineer, Company $company, string $number, array $note = [], array $attributes = []): Viability
{
    $note  = Note::query()->create(array_merge(['note' => $number, 'lexp' => 'Campinas', 'nexp' => 'Campinas', 'rubrica' => 'EXP'], $note));
    $order = Order::query()->create(['note_id' => $note->id, 'ordem' => 'OV' . $number]);

    return Viability::query()->create(array_merge([
        'order_id' => $order->id, 'company_id' => $company->id, 'user_id' => $engineer->id, 'engineer_id' => $engineer->id,
        'note_id'  => $note->id, 'sended_at' => now()->subDays(30), 'status' => 1,
    ], $attributes));
}

function rvJustified(User $engineer, Company $company, string $number, array $note = [], array $comment = []): Viability
{
    $viability = rvViability($engineer, $company, $number, $note, ['tacit' => true, 'tacit_at' => now()->subDays(5), 'approved' => true, 'completed' => true]);

    TacitComment::query()->create(array_merge([
        'viability_id' => $viability->id, 'user_id' => $engineer->id, 'justification' => 'Atraso por chuva ' . $number,
        'justified_at' => now()->subDay(), 'granted' => false, 'dismissed' => false,
    ], $comment));

    return $viability;
}

function rvInternReturn(User $engineer, Company $company, string $number, array $note = [], array $attributes = [], bool $reclaimDone = true): Viability
{
    $viability = rvViability($engineer, $company, $number, $note, array_merge(['rejected' => true, 'completed' => false, 'status' => 13, 'returned_at' => now()->subDays(3)], $attributes));
    $reclaim   = Reclaim::query()->create(['note_id' => $viability->note_id, 'completed' => $reclaimDone, 'completed_at' => $reclaimDone ? now() : null]);
    $viability->Reclaims()->attach($reclaim->id);

    return $viability;
}

beforeEach(function () {
    $this->company     = rjCompany();
    $this->other       = rjCompany();
    $this->responsible = rjUser(['responsible' => true]);
    $this->engineer    = rjUser(['engineer' => true]);
    $this->stranger    = rjUser(['responsible' => true]);
});

// ---------------------------------------------------------------- Avaliação de justificativas

it('renders the justification list for each profile, only pending and in the user scope', function () {
    rvJustified($this->responsible, $this->company, '810001');
    rvJustified($this->responsible, $this->company, '810002', [], ['granted' => true]);
    rvJustified($this->stranger, $this->company, '810003');
    rvJustified($this->engineer, $this->company, '810004');

    Livewire::actingAs($this->responsible)->test(ResponsibleJustifyViab::class)
        ->assertOk()->assertSee('Avaliação de justificativas')->assertSee('Responsável · Viabilidade')
        ->assertSee('810001')->assertDontSee('810002')->assertDontSee('810003')->assertDontSee('810004')
        ->assertSee('Avaliar');

    Livewire::actingAs($this->engineer)->test(EngineerJustifyViab::class)
        ->assertOk()->assertSee('Engenharia · Viabilidade')
        ->assertSee('810004')->assertDontSee('810001');
});

it('refuses the screen to a user without the profile gate', function () {
    Livewire::actingAs($this->engineer)->test(ResponsibleJustifyViab::class)->assertForbidden();
    Livewire::actingAs($this->responsible)->test(EngineerReturnInternList::class)->assertForbidden();
});

it('searches and filters the justification list, with the filters in the URL', function () {
    rvJustified($this->responsible, $this->company, '820001', ['rubrica' => 'AAA']);
    rvJustified($this->responsible, $this->company, '820002', ['rubrica' => 'BBB']);
    rvJustified($this->responsible, $this->company, '820003', ['rubrica' => 'BBB']);

    Livewire::actingAs($this->responsible)->test(ResponsibleJustifyViab::class)
        ->set('search', '820001')->assertSee('820001')->assertDontSee('820002')
        ->set('search', 'OV820002')->assertSee('820002')->assertDontSee('820001')
        ->call('clearAllCriteria')->assertSee('820001')->assertSee('820002')
        ->set('multiSearch', "820001\n820003")->call('applyMultiSearch')
        ->assertSee('820001')->assertSee('820003')->assertDontSee('820002')
        ->call('clearAllCriteria')
        ->call('applyListFilters', ['rubrica' => ['AAA']])->assertSet('filters', ['rubrica' => ['AAA']])
        ->assertSee('820001')->assertDontSee('820002');

    Livewire::withQueryParams(['f' => ['rubrica' => ['BBB']]])->actingAs($this->responsible)->test(ResponsibleJustifyViab::class)
        ->assertSet('filters', ['rubrica' => ['BBB']])
        ->assertSee('820002')->assertDontSee('820001');
});

it('lets each profile grant or dismiss a pending justification, validating the text', function () {
    $viability = rvJustified($this->responsible, $this->company, '830001');

    Livewire::actingAs($this->responsible)->test(ResponsibleJustifyViab::class)
        ->call('openDecision', $viability->id)->assertSet('decisionId', $viability->id)
        ->assertSee('Justificativa da parceira')->assertSee('Atraso por chuva 830001')
        ->set('decisionText', 'curto')->call('grantJustification')->assertHasErrors(['decisionText' => 'min'])
        ->set('decisionText', 'Chuva comprovada pelos registros do período.')->call('grantJustification')
        ->assertHasNoErrors()->assertSet('decisionId', null)->assertDontSee('830001');

    $comment = TacitComment::query()->where('viability_id', $viability->id)->first();
    expect($comment->granted)->toBeTruthy()->and($comment->dismissed)->toBeFalsy()
        ->and($comment->responsible_id)->toBe($this->responsible->id)->and($comment->answered_at)->not->toBeNull();

    $other = rvJustified($this->engineer, $this->company, '830002');

    Livewire::actingAs($this->engineer)->test(EngineerJustifyViab::class)
        ->call('openDecision', $other->id)
        ->set('decisionText', 'Justificativa sem comprovação documental.')->call('dismissJustification');

    $comment = TacitComment::query()->where('viability_id', $other->id)->first();
    expect($comment->dismissed)->toBeTruthy()->and($comment->granted)->toBeFalsy()->and($comment->responsible_id)->toBe($this->engineer->id);
});

it('never decides a justification outside the user scope, even with a forged id', function () {
    $foreign = rvJustified($this->stranger, $this->company, '840001');

    Livewire::actingAs($this->responsible)->test(ResponsibleJustifyViab::class)
        ->call('openDecision', $foreign->id)->assertSet('decisionId', null)
        ->set('decisionId', $foreign->id)->set('decisionText', 'Tentativa de decidir fora do escopo.')->call('grantJustification');

    expect(TacitComment::query()->where('viability_id', $foreign->id)->first()->granted)->toBeFalsy();
});

it('exports the justification list by job with the screen filters', function () {
    Queue::fake();
    rvJustified($this->responsible, $this->company, '850001');

    Livewire::actingAs($this->responsible)->test(ResponsibleJustifyViab::class)
        ->set('search', '850001')->call('applyListFilters', ['rubrica' => ['EXP']])->call('exportToExcel');

    Queue::assertPushed(ExportViabilityReviewListJob::class, fn ($job) => $job->list === ExportViabilityReviewListJob::JUSTIFICATIONS
        && $job->profile === ViabilityReviewProfile::RESPONSIBLE && $job->search === '850001' && $job->filters === ['rubrica' => ['EXP']]
        && (string) $job->userId === (string) $this->responsible->id);
});

it('builds the excel of both lists in the job, with the user scope and the control sheet', function () {
    Excel::fake();
    Notification::fake();

    rvJustified($this->responsible, $this->company, '860001');
    rvInternReturn($this->responsible, $this->company, '860002');

    foreach ([ExportViabilityReviewListJob::JUSTIFICATIONS, ExportViabilityReviewListJob::INTERN_RETURNS] as $list) {
        app()->call([new ExportViabilityReviewListJob($list, ViabilityReviewProfile::RESPONSIBLE, '', [], (string) $this->responsible->id), 'handle']);
    }

    Excel::matchByRegex();
    $disk = app(ExportStorage::class)->diskName();
    Excel::assertStored('/exports\/.*_justifications\.xlsx/', $disk, fn ($export) => count($export->sheets()) === 2);
    Excel::assertStored('/exports\/.*_intern_returns\.xlsx/', $disk);
    Notification::assertSentTo($this->responsible, SystemNotification::class);
});

// ---------------------------------------------------------------- Retorno interno

it('renders the intern return list with each profile recorte preserved', function () {
    rvInternReturn($this->responsible, $this->company, '870001');                                  // status 13, não concluída
    rvInternReturn($this->responsible, $this->company, '870002', [], ['status' => 12]);              // só Engenharia (não concluída)
    rvInternReturn($this->responsible, $this->company, '870003', [], [], false);                    // RI não concluído: ninguém
    rvInternReturn($this->stranger, $this->company, '870004');                                      // fora do escopo
    rvInternReturn($this->engineer, $this->company, '870005', [], ['status' => 12]);

    Livewire::actingAs($this->responsible)->test(ResponsibleReturnInternList::class)
        ->assertOk()->assertSee('Retorno interno')
        ->assertSee('870001')->assertDontSee('870002')->assertDontSee('870003')->assertDontSee('870004')
        ->assertSeeHtml("dispatchTo('responsible.actions.return-intern-response', 'getInfoResponse'");

    Livewire::actingAs($this->engineer)->test(EngineerReturnInternList::class)
        ->assertOk()->assertSee('870005')->assertDontSee('870001');
});

it('searches and filters the intern return list', function () {
    City::query()->create(['rdMunicipio' => 'VIX', 'cidade' => 'Vitória', 'regiao' => 'Norte']);
    City::query()->create(['rdMunicipio' => 'SER', 'cidade' => 'Serra', 'regiao' => 'Sul']);
    rvInternReturn($this->responsible, $this->company, '880001', ['lexp' => 'Vitória']);
    rvInternReturn($this->responsible, $this->company, '880002', ['lexp' => 'Serra']);

    Livewire::actingAs($this->responsible)->test(ResponsibleReturnInternList::class)
        ->set('search', 'OV880002')->assertSee('880002')->assertDontSee('880001')
        ->call('clearAllCriteria')
        ->call('applyListFilters', ['rubrica' => ['EXP'], 'city' => ['Vitória']])
        ->assertSet('filters', ['rubrica' => ['EXP'], 'city' => ['Vitória']])
        ->assertSee('880001')->assertDontSee('880002');
});

it('keeps Empreiteira and Responsável filters exclusive to Engineering', function () {
    rvInternReturn($this->engineer, $this->company, '890001');
    rvInternReturn($this->engineer, $this->other, '890002');
    rvInternReturn($this->responsible, $this->other, '890003');

    $responsible = Livewire::actingAs($this->responsible)->test(ResponsibleReturnInternList::class);
    $keys        = collect($responsible->instance()->listFilterPayload()['defs'])->pluck('key')->all();

    expect($keys)->not->toContain('company')->not->toContain('responsible');

    $responsible->call('applyListFilters', ['company' => [(string) $this->company->id], 'responsible' => [(string) $this->engineer->id]])
        ->assertSet('filters', [])->assertSee('890003');

    $engineer = Livewire::actingAs($this->engineer)->test(EngineerReturnInternList::class);
    $keys     = collect($engineer->instance()->listFilterPayload()['defs'])->pluck('key')->all();

    expect($keys)->toContain('company')->toContain('responsible');

    $engineer->assertSee('890001')->assertSee('890002')
        ->call('applyListFilters', ['company' => [(string) $this->company->id]])
        ->assertSet('filters', ['company' => [(string) $this->company->id]])
        ->assertSee('890001')->assertDontSee('890002');

    // Filtro forjado na URL também é descartado para o Responsável.
    Livewire::withQueryParams(['f' => ['company' => [(string) $this->company->id]]])->actingAs($this->responsible)
        ->test(ResponsibleReturnInternList::class)->assertSet('filters', [])->assertSee('890003');
});

it('ignores Engineering-only filters in the Responsible export even if forged', function () {
    Excel::fake();
    Notification::fake();

    rvInternReturn($this->responsible, $this->company, '895001');

    $job = new ExportViabilityReviewListJob(ExportViabilityReviewListJob::INTERN_RETURNS, ViabilityReviewProfile::RESPONSIBLE, '', ['company' => [(string) $this->other->id]], (string) $this->responsible->id);
    app()->call([$job, 'handle']);

    Excel::matchByRegex();
    Excel::assertStored('/exports\/.*_intern_returns\.xlsx/', app(ExportStorage::class)->diskName(), function ($export) {
        $rows = (new ReflectionProperty($export, 'rows'))->getValue($export);

        return count($rows) === 1 && $rows[0][0] === '895001';
    });
});

it('does not query per row in either list', function () {
    $count = function (string $component) {
        $test = Livewire::actingAs($this->responsible)->test($component);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $test->call('$refresh');
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    foreach (range(1, 2) as $i) {
        rvJustified($this->responsible, $this->company, '79000' . $i);
        rvInternReturn($this->responsible, $this->company, '79100' . $i);
    }

    $fewJustify = $count(ResponsibleJustifyViab::class);
    $fewReturn  = $count(ResponsibleReturnInternList::class);

    foreach (range(3, 9) as $i) {
        rvJustified($this->responsible, $this->company, '79000' . $i);
        rvInternReturn($this->responsible, $this->company, '79100' . $i);
    }

    expect($count(ResponsibleJustifyViab::class))->toBe($fewJustify)
        ->and($count(ResponsibleReturnInternList::class))->toBe($fewReturn);
});

// ---------------------------------------------------------------- Padrão de lista

it('keeps the views in the operational list pattern', function () {
    foreach (['responsible/justify-viab', 'responsible/return-intern-list', 'responsible/partials/viability-review-toolbar'] as $view) {
        $source = preg_replace('/\{\{--.*?--\}\}/s', '', file_get_contents(resource_path('views/livewire/' . $view . '.blade.php')));

        expect($source)->not->toContain('<style')->not->toContain('<script')->not->toContain('text-bg-')->not->toContain('confirm(')
            ->not->toContain('components.filter.filter')->not->toContain('$_SESSION')->not->toContain('Storage::')
            ->and(preg_match('/#[0-9a-fA-F]{3,6}\b|rgb\(|table-(striped|success|danger|warning|hover)|style="[^"]*(color|background|cursor)/', $source))->toBe(0);
    }

    expect(file_exists(resource_path('views/livewire/engineers/justify-viab.blade.php')))->toBeFalse()
        ->and(file_exists(resource_path('views/livewire/engineers/return-intern-list.blade.php')))->toBeFalse();
});
