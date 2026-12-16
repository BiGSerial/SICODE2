<?php

namespace App\Http\Controllers;

use App\Services\InternalReturn\Contracts\InternalReturnQuery;
use App\Services\InternalReturn\Data\InternalReturnRef;

/** Telas do módulo de Retorno Interno (docs/ri/PLANO_RI.md §3.9). A lógica fica nos componentes e no módulo. */
class InternalReturnsController extends Controller
{
    public function mine()
    {
        return view('internal_returns.page', ['component' => 'internal-returns.mine', 'params' => [], 'crumb' => 'Meus RIs']);
    }

    public function show(int $reclaim)
    {
        abort_unless(app(InternalReturnQuery::class)->canView(InternalReturnRef::of($reclaim), (string) auth()->id()), 403);

        // O Detalhe do RI é um modal global: o link (avisos, e-mail) abre Meus RIs com o modal aberto.
        return redirect()->route('internal_returns.mine', ['ri' => $reclaim]);
    }

    public function pool()
    {
        return view('internal_returns.page', ['component' => 'internal-returns.pool', 'params' => ['mode' => 'meus'], 'crumb' => 'Meu pool']);
    }

    public function poolDispatch()
    {
        abort_unless(\App\Http\Livewire\InternalReturns\Pool::canSeeAll(), 403);

        return view('internal_returns.page', ['component' => 'internal-returns.pool', 'params' => ['mode' => 'despacho'], 'crumb' => 'Pool do despacho']);
    }

    public function panel()
    {
        abort_unless(auth()->user()->can('management') || auth()->user()->can('admin'), 403);

        return view('internal_returns.page', ['component' => 'internal-returns.panel', 'params' => [], 'crumb' => 'Painel do RI']);
    }
}
