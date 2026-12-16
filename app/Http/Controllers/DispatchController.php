<?php

namespace App\Http\Controllers;

use App\Models\Service;
use Illuminate\Http\Request;

class DispatchController extends Controller
{
    public function survey_main(Request $request)
    {
        if (Auth()->user()?->usesContractDispatch()) {
            return redirect()->route('dispatch.partner', ['service' => $request->route('service')]);
        }
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.main')) {

            if (Auth()->User()->usesContractDispatch()) {
                return view('dispatchs.' . $service->folder . '.main', [
                    'service' => $service,
                ]);
            } else {
                return view('dispatchs.' . $service->folder . '.main', [
                    'service' => $service,
                ]);
            }
        } else {

            if (Auth()->User()->usesContractDispatch()) {
                return view('dispatchs.default.main', [
                    'service' => $service,
                ]);
            } else {
                return view('dispatchs.default.main', [
                    'service' => $service,
                ]);
            }
        }
    }

    public function partner(Request $request)
    {
        abort_unless(Auth()->user()?->usesContractDispatch(), 403);
        $service = Service::where('uuid', $request->route('service'))->firstOrFail();
        $view    = 'dispatchs.' . $service->folder . '.partner_main';

        return view(view()->exists($view) ? $view : 'dispatchs.default.partner_main', [
            'service' => $service,
        ]);
    }

    public function partner_stack(Request $request)
    {
        abort_unless(Auth()->user()?->usesContractDispatch(), 403);
        $service = Service::where('uuid', $request->route('service'))->firstOrFail();

        if (!$service->partner_own_stack) {
            return redirect()->route('dispatch.partner', ['service' => $service->uuid]);
        }

        $view = 'dispatchs.' . $service->folder . '.partner_stack';

        return view(view()->exists($view) ? $view : 'dispatchs.default.partner_stack', [
            'service' => $service,
        ]);
    }

    public function survey_stack(Request $request)
    {
        if (Auth()->user()?->usesContractDispatch()) {
            return redirect()->route('dispatch.partner.stack', ['service' => $request->route('service')]);
        }
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.stack')) {
            return view('dispatchs.' . $service->folder . '.stack', [
                'service' => $service,
            ]);
        } else {
            // Se a view 'dispatchs.survey.stack' não existir, use uma view alternativa
            return view('dispatchs.default.stack', [
                'service' => $service,
            ]);
        }
    }

    public function survey_stack2(Request $request)
    {
        if (Auth()->user()?->usesContractDispatch()) {
            return redirect()->route('dispatch.partner.stack', ['service' => $request->route('service')]);
        }
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.stack2')) {
            return view('dispatchs.' . $service->folder . '.stack2', [
                'service' => $service,
            ]);
        } else {
            // Se a view 'dispatchs.survey.stack' não existir, use uma view alternativa
            return view('dispatchs.default.stack', [
                'service' => $service,
            ]);
        }
    }

    public function survey_transfer(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.transprod')) {
            return view('dispatchs.' . $service->folder . '.transprod', [
                'service' => $service,
            ]);
        } else {
            // Se a view 'dispatchs.survey.stack' não existir, use uma view alternativa
            return view('dispatchs.default.stack', [
                'service' => $service,
            ]);
        }
    }

    public function returnD5(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('dispatchs.returned', [
            'service' => $service,
        ]);
    }

    /** Controle dos RIs que a atividade pediu (Encerramento, Medição…): com quem estão e há quanto tempo. */
    public function returnD5Asked(Request $request)
    {
        return view('dispatchs.returned', [
            'service' => Service::where('uuid', $request->route('service'))->firstOrFail(),
            'asked'   => true,
        ]);
    }

    public function survey_map(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('dispatchs.levantamento.map_info', [
            'service' => $service,
        ]);
    }

    /** Encerramento, Em acompanhamento, dentro do despacho (Medição = pagamento, Fiscalização = fiscalizacao). */
    public function closureInbox(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->firstOrFail();
        $area    = \App\Services\Closure\ClosureArea::forFolder((string) $service->folder);

        abort_if($area === null, 404);
        abort_unless(auth()->user()?->can('closure.inbox.' . strtolower($area)), 403);

        return view('closure.inbox', ['service' => $service, 'area' => $area, 'menu' => 'dispatchs.' . $service->folder . '.menu']);
    }

    public function dashboard(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.dashboard')) {

            return view('dispatchs.' . $service->folder . '.dashboard', [
                'service' => $service,
            ]);
        } else {
            abort(403, 'Recurso não implementado.');
        }

    }

    public function depositCalendar(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.deposits')) {
            return view('dispatchs.' . $service->folder . '.deposits', [
                'service' => $service,
            ]);
        }

        abort(403, 'Recurso não implementado.');
    }

    public function historic(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('dispatchs.historic', [
            'service' => $service,
        ]);
    }

    public function waitingFiveNote(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.waitingFiveNote')) {

            return view('dispatchs.' . $service->folder . '.waitingFiveNote', [
                'service' => $service,
            ]);
        } else {
            abort(403, 'Recurso não implementado.');
        }

    }

    public function adsRequests(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('dispatchs.ads_requests', [
            'service' => $service,
        ]);
    }

    public function cancellationQueue(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.cancellation-queue')) {
            return view('dispatchs.' . $service->folder . '.cancellation-queue', [
                'service' => $service,
            ]);
        }

        abort(403, 'Recurso não implementado.');
    }

    public function cancellationShow(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.cancellation-show')) {
            return view('dispatchs.' . $service->folder . '.cancellation-show', [
                'service' => $service,
                'request' => $request->route('request'),
            ]);
        }

        abort(403, 'Recurso não implementado.');
    }

    public function cancellationHistory(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.cancellation-history')) {
            return view('dispatchs.' . $service->folder . '.cancellation-history', [
                'service' => $service,
            ]);
        }

        abort(403, 'Recurso não implementado.');
    }

    public function cancellationCategories(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (view()->exists('dispatchs.' . $service->folder . '.cancellation-categories')) {
            return view('dispatchs.' . $service->folder . '.cancellation-categories', [
                'service' => $service,
            ]);
        }

        abort(403, 'Recurso não implementado.');
    }
}
