<?php

use App\Enum\InternalReturnStatus;
use App\Models\{Company, External, HiringWaiting, Note, Production, Reclaim, Service, User, Viability};
use App\Services\ExternalOrgan\ExternalOrganInternalReturnOrigin;
use App\Services\Hiring\HiringInternalReturn;
use App\Services\InternalReturn\Contracts\InternalReturns;
use App\Services\InternalReturn\Data\RequestData;
use App\Services\Viability\InternalReturn\{EngineeringInternalReturnOrigin, ViabilityInternalReturn};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Notification};

uses(RefreshDatabase::class);

// Origens migradas na Fase 3 (docs/ri/PLANO_RI.md §8): cada uma reage no próprio domínio pelo seu InternalReturnOrigin.

beforeEach(function () {
    Notification::fake();
    $this->company   = Company::create(['name' => 'Compel', 'email' => 'compel@example.com']);
    $this->service   = Service::create(['service' => 'Desenho', 'folder' => 'desenho']);
    $this->requester = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->designer  = User::factory()->create(['contract' => false, 'admin' => false, 'superadm' => false, 'company_id' => $this->company->id]);
    $this->note      = Note::create(['note' => '4000000301', 'dt_status' => '2026-12-01 08:00:00']);

    $p = Production::create(['note_id' => $this->note->id, 'service_id' => $this->service->uuid, 'company_id' => $this->company->id, 'user_id' => $this->designer->id, 'completed' => true, 'confirmed' => true, 'completed_at' => now()->subDay(), 'status' => 5]);
    Production::whereKey($p->id)->update(['updated_at' => now()->subDay()]);

    $this->deliver = function (int $reclaimId) {
        app(InternalReturns::class)->deliverForProduction((int) Reclaim::find($reclaimId)->production_id, $this->designer);
    };
});

it('Órgão externo: o RI fica ligado ao protocolo e, validado, conclui o retorno do protocolo', function () {
    $external = External::create(['note_id' => $this->note->id, 'user_id' => $this->requester->id, 'entidade' => 'Prefeitura', 'status' => 1, 'completed' => false]);

    $ref = app(InternalReturns::class)->request(new RequestData($this->note->id, ExternalOrganInternalReturnOrigin::KEY, $this->requester->id, $this->service->uuid, 'Ajustar o traçado', originSubject: $external));
    ExternalOrganInternalReturnOrigin::link($external, $ref);

    expect(Reclaim::find($ref->id)->origin_type)->toBe($external->getMorphClass())
        ->and(DB::table('external_reclaim')->where('reclaim_id', $ref->id)->value('completed'))->toBe(0);

    ($this->deliver)($ref->id);
    app(InternalReturns::class)->validate($ref, $this->requester);

    expect(DB::table('external_reclaim')->where('reclaim_id', $ref->id)->value('completed'))->toBe(1);
});

it('Engenharia: o RI liga as viabilidades ("Em resolução RI" quando já despachado) e, entregue, marca "Concluído RI"', function () {
    $viability = Viability::create(['note_id' => $this->note->id, 'company_id' => $this->company->id, 'user_id' => $this->requester->id, 'status' => 6]);

    $ref = ViabilityInternalReturn::forViability($viability, $this->service->uuid, 'Rever a viabilidade', EngineeringInternalReturnOrigin::KEY, $this->requester);

    expect($viability->fresh()->status)->toBe(ViabilityInternalReturn::STATUS_RI_IN_PROGRESS)
        ->and(DB::table('reclaim_viability')->where('reclaim_id', $ref->id)->value('viability_id'))->toBe($viability->id);

    ($this->deliver)($ref->id);

    expect($viability->fresh()->status)->toBe(ViabilityInternalReturn::STATUS_RI_ANSWERED);
});

it('Contratação: a espera pede o RI, devolver abre novo ciclo, aceitar valida e remover cancela', function () {
    $waiting = HiringWaiting::create(['note_id' => $this->note->id, 'category' => 'PROJETO', 'user_id' => $this->requester->id]);
    $ref     = HiringInternalReturn::request($waiting, $this->service->uuid, 'Refazer o projeto', 'PROJETO', $this->requester);

    expect($waiting->fresh()->reclaim_id)->toBe($ref->id)
        ->and(HiringInternalReturn::ref($waiting->fresh())?->id)->toBe($ref->id);

    ($this->deliver)($ref->id);
    app(InternalReturns::class)->returnForFix($ref, $this->requester, 'Ainda falta a planta.');
    expect(Reclaim::find($ref->id)->cycle)->toBe(2);

    ($this->deliver)($ref->id);
    HiringInternalReturn::accept($waiting->fresh(), $this->requester);
    expect(Reclaim::find($ref->id)->status)->toBe(InternalReturnStatus::CLOSED)
        ->and(Reclaim::find($ref->id)->validation_due_at)->toBeNull(); // Contratação sem prazo (decisão 10)

    $other = HiringWaiting::create(['note_id' => $this->note->id, 'category' => 'PROJETO', 'user_id' => $this->requester->id]);
    $ref2  = HiringInternalReturn::request($other, $this->service->uuid, 'Outro', 'PROJETO', $this->requester);
    HiringInternalReturn::dismiss($other->fresh(), $this->requester);
    expect(Reclaim::find($ref2->id)->status)->toBe(InternalReturnStatus::CANCELLED)
        ->and(HiringWaiting::find($other->id))->toBeNull(); // cancelado pela origem: a espera sai
});
