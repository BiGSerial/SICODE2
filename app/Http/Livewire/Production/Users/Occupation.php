<?php

namespace App\Http\Livewire\Production\Users;

use App\Models\{Activeuser, Company, Production, Service, User};
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class Occupation extends Component
{
    public $service;

    public $company_l;

    public $company_s;

    /** Só em Pagamento/Medição: valor das ADS em posse de cada pessoa (a medição pesa pelo valor, não pela quantidade). */
    public bool $showAds = false;

    public function mount($service_id)
    {
        $this->service = Service::where('uuid', $service_id)->first();
        $this->showAds = $this->service?->folder === 'pagamento';
    }

    /**
     * Valor da ADS de cada produção, a mesma origem da coluna "Valor ADS" (`PaymentAccompanyRowPresenter`): Parcial = valor da Parcial
     * (a ligada à produção; senão a última da nota); Final = ADS do informe ligado à medição, senão do informe ativo da nota, senão da nota.
     */
    private function adsAmountSql(): string
    {
        $partialMorph = addslashes((new \App\Models\Partial())->getMorphClass());
        $stage        = \App\Models\WorkReportFlowProduction::STAGE_PAYMENT;

        return "CASE WHEN productions.partial = 1 THEN COALESCE(
                (SELECT MAX(pt.value) FROM productionables pa JOIN partials pt ON pt.id = pa.productionable_id
                  WHERE pa.production_id = productions.id AND pa.productionable_type = '$partialMorph'),
                (SELECT pt.value FROM partials pt WHERE pt.note_id = productions.note_id ORDER BY pt.id DESC LIMIT 1)
            ) ELSE COALESCE(
                (SELECT a.amount FROM work_report_flow_productions f JOIN adsforms a ON a.work_report_id = f.work_report_id
                  WHERE f.production_id = productions.id AND f.stage = '$stage' AND f.is_current = 1 ORDER BY f.id DESC LIMIT 1),
                (SELECT a.amount FROM work_reports wr JOIN adsforms a ON a.work_report_id = wr.id
                  WHERE wr.note_id = productions.note_id AND wr.canceled = 0 ORDER BY wr.id LIMIT 1),
                (SELECT a.amount FROM adsforms a WHERE a.note_id = productions.note_id ORDER BY a.id LIMIT 1)
            ) END";
    }

    public function getListsProperty()
    {
        // return DB::table('users')
        //     ->join('productions', 'users.id', '=', 'productions.user_id')
        //     ->join('employees', 'users.id', '=', 'employees.user_id')
        //     ->join('notes', 'productions.note_id', '=', 'notes.id')
        //     ->where('productions.service_id', '=', $this->service->uuid)
        //     ->when(Auth()->User()->contract, function ($q) {
        //         return $q->where('productions.company_id', '=', Auth()->User()->Employee->Contract->company_id);
        //     })
        //     ->when($this->company_s, function ($q) {
        //         return $q->where('productions.company_id', $this->company_s);
        //     })
        //     ->where('productions.completed', '=', false)
        //     ->select('users.id', 'users.name', DB::raw('count(productions.id) as registros'), DB::raw('SUM(CASE WHEN notes.type_note = 2 THEN 1 ELSE 0 END) as ov'), DB::raw('SUM(CASE WHEN notes.type_note = 1 THEN 1 ELSE 0 END) as notes'))
        //     ->groupBy('users.id', 'users.name')
        //     ->get();

        $query = Production::query()
        ->join('users', 'users.id', '=', 'productions.user_id')
        ->join('notes', 'productions.note_id', '=', 'notes.id')
        ->where('productions.service_id', $this->service->uuid)
        ->when(Auth()->user()->contract, function ($q) {
            return $q->whereIn('productions.company_id', \App\Support\SicodeRules::visibleCompanyIdsFor(Auth()->user()));
        })
        ->when($this->company_s, function ($q) {
            return $q->where('productions.company_id', $this->company_s);
        })
        ->where('productions.completed', false)
        ->where(function ($q) {
            $q->where('productions.status', '!=', 29)
            ->orWhere('productions.confirmed', null);
        })
        ->select('users.id as user_id', 'users.name', 'users.deleted_at')
        ->selectRaw('count(productions.id) as registros')
        ->selectRaw('SUM(CASE WHEN notes.type_note = 2 THEN 1 ELSE 0 END) as ov')
        ->selectRaw('SUM(CASE WHEN notes.type_note = 1 THEN 1 ELSE 0 END) as notes')
        // Valor por produção numa derivada (subconsulta correlacionada não entra no SUM com GROUP BY no modo ONLY_FULL_GROUP_BY).
        ->when($this->showAds, fn ($q) => $q
            ->leftJoinSub(
                Production::query()
                    ->where('productions.service_id', $this->service->uuid)
                    ->where('productions.completed', false)
                    ->select('productions.id as ads_production_id')
                    ->selectRaw($this->adsAmountSql() . ' as ads_amount'),
                'occ_ads',
                'occ_ads.ads_production_id',
                '=',
                'productions.id'
            )
            ->selectRaw('COALESCE(SUM(occ_ads.ads_amount), 0) as ads_total'))
        ->groupBy('users.id', 'users.name', 'users.deleted_at')
        ->orderBy('registros', 'desc')
        ->orderBy('ov', 'desc')
        ->orderBy('notes', 'desc')
        ->orderBy('users.name', 'asc')
        ->orderBy('users.id', 'asc')
        ->get();

        // $query = Production::with(['User', 'Note'])
        //     ->join('users', 'productions.user_id', '=', 'users.id')
        //     ->join('notes', 'productions.note_id', '=', 'notes.id')
        //     ->leftJoin('ramal_reports', 'notes.id', '=', 'ramal_reports.note_id')
        //     ->leftJoin('work_reports', 'notes.id', '=', 'work_reports.note_id')
        //     ->where('productions.service_id', $this->service->uuid)
        //     ->where('productions.completed', false)
        //     ->when($this->company_s, function ($q) {
        //         return $q->where('productions.company_id', $this->company_s);
        //     })
        //     ->where(function ($subQuery) {
        //         $subQuery->where(function ($q1) {
        //             $q1->where('productions.status', '!=', 28)
        //             ->WhereNull('ramal_reports.id')
        //             ->WhereNotNull('work_reports.id');
        //         })->orWhere(function ($q2) {
        //             $q2->where('productions.status', '=', 28)
        //             ->WhereNotNull('ramal_reports.id')
        //             ->WhereNotNull('work_reports.id');
        //         });
        //     })
        //     ->select('users.id', 'users.name')
        //     ->selectRaw('count(*) as registros')
        //     ->selectRaw('SUM(CASE WHEN notes.type_note = 1 THEN 1 ELSE 0 END) as notes')
        //     ->selectRaw('SUM(CASE WHEN notes.type_note = 2 THEN 1 ELSE 0 END) as ov')
        //     ->groupBy('users.id', 'users.name')
        //     ->OrderBy('registros', 'desc')
        //     ->OrderBy('ov', 'desc')
        //     ->OrderBy('notes', 'desc')
        //     ->get();

        // dd($query);

        return $query;

    }

    public function render()
    {
        $this->company_l = Company::whereIn('id', Production::where('confirmed', false)->where('service_id', $this->service->uuid)->get()->pluck('company_id')->unique()->toArray())
            ->orderBy('name')
            ->get();

        $lists = $this->lists;
        // O model da consulta é Production (id inteiro): o id do usuário (uuid) vem no alias `user_id`.
        $ids = $lists->pluck('user_id');

        return view('livewire.production.users.occupation', [
            'lists' => $lists,
            // Quem está com o watchdog ativo (a relação não existe na linha da consulta, então o ponto ficava sempre vermelho).
            'online' => Activeuser::query()->where('watchdog', true)->whereIn('user_id', $ids)->pluck('user_id')->all(),
            // Mesma foto do topo do sistema (User::avatar_url); a linha da consulta só tem id e nome.
            'avatars' => User::withTrashed()->whereIn('id', $ids)->get(['id', 'avatar', 'email'])->mapWithKeys(fn (User $u) => [$u->id => $u->avatar_url])->all(),
            'showAds' => $this->showAds,
        ]);
    }
}
