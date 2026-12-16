<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;

class ConstructionController extends Controller
{
    public function main(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.main', [
            'service' => $service,
        ]);
    }

    public function accompany(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.accompany', [
            'service' => $service,
        ]);
    }

    /** A antiga tela "Retorno de viabilidade" (sem entrada no menu) saiu: o endereço leva a "Aguardando retorno interno". */
    public function returned(Request $request)
    {
        return redirect()->route('construction.waiting', ['service' => $request->route('service')]);
    }

    public function historic(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.historic', [
            'service' => $service,
        ]);
    }

    public function waiting(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.waitinglist', [
            'service' => $service,
        ]);
    }

    public function lookatnotes(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.lookatnotes', [
            'service' => $service,
        ]);
    }

    // REDIRECIONADOR RESPONSER CONSTRUÇÃO
    public function responser_main()
    {
        return view('construction.responser.main');
    }

}
