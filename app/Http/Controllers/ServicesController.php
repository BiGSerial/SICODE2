<?php

namespace App\Http\Controllers;

use App\Models\{Production, Service};
use App\Services\InternalReturn\Support\InternalReturnSettings;
use App\Services\SelfAssign\SelfAssignPolicy;
use Illuminate\Http\Request;

class ServicesController extends Controller
{
    public function main(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        // Auto-atribuição bloqueada para o usuário: a lista da atividade não aparece, a Nota/OV chega pelo despacho.
        if (app(SelfAssignPolicy::class)->hidesList($request->user(), $service) && view()->exists('services.' . $service->folder . '.accompany')) {
            return redirect()->route('services.accompany', ['service' => $service->uuid]);
        }

        return view('services.' . $service->folder . '.main', [
            'service' => $service,
        ]);
    }

    /**
     * Lista de atividade de quem recebe RI: a mesma tela, recortada só para RI (mesmas ações). Atividade sem lista própria
     * recortável cai na lista do módulo, filtrada pelo destino.
     */
    // Lista de RI de cada atividade: config/internal_returns.php → activity_lists (InternalReturnSettings::activityList).

    public function internalReturns(Request $request)
    {
        $service  = Service::where('uuid', $request->route('service'))->firstOrFail();
        $settings = app(InternalReturnSettings::class);
        $list     = $settings->activityList($service->folder);
        abort_unless($list && $settings->receives($service->uuid), 404);

        return view('services.internal_returns', [
            'service'   => $service,
            'crumb'     => 'Meus RIs',
            'component' => $list,
            'params'    => ['service' => $service->uuid, 'onlyRi' => true],
        ]);
    }

    public function internalReturnsRequested(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->firstOrFail();
        abort_unless(app(InternalReturnSettings::class)->originsControlledBy($service->folder, \App\Services\InternalReturn\Models\OriginSetting::CONTROL_REQUESTER) !== [], 404);

        return view('services.internal_returns', [
            'service'   => $service,
            'crumb'     => 'RIs solicitados',
            'component' => 'internal-returns.mine',
            'params'    => ['service' => $service->uuid, 'scope' => 'solicitados'],
        ]);
    }

    /** Painel do RI aberto de dentro da atividade: mantém o menu dela e volta para a lista de onde saiu. */
    public function internalReturnsPanel(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->firstOrFail();
        abort_unless(app(InternalReturnSettings::class)->originsControlledBy($service->folder, \App\Services\InternalReturn\Models\OriginSetting::CONTROL_REQUESTER) !== [], 404);

        return view('services.internal_returns', [
            'service'   => $service,
            'crumb'     => 'Painel do RI',
            'parent'    => ['label' => 'RIs solicitados', 'url' => route('services.internal_returns.requested', ['service' => $service->uuid])],
            'component' => 'internal-returns.panel',
            'params'    => ['service' => $service->uuid],
        ]);
    }

    public function accompany(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();
        $view    = 'services.' . $service->folder . '.accompany';

        // Atividade sem tela de acompanhamento própria (a fila dela é a lista da atividade): vai para a lista, não para uma rota morta.
        if (!view()->exists($view)) {
            return redirect()->route('services.main', ['service' => $service->uuid]);
        }

        return view($view, [
            'service' => $service,
        ]);
    }

    /** Transferências entre usuários do Encerramento (recebidas, enviadas, histórico). */
    public function closureTransfers(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->firstOrFail();

        abort_unless($service->folder === \App\Services\Closure\ClosureServiceLocator::FOLDER, 404);
        abort_unless(auth()->user()?->can('closure.work'), 403);

        return view('closure.transfers', ['service' => $service]);
    }

    public function production(Request $request)
    {
        $service    = Service::where('uuid', $request->route('service'))->firstOrFail();
        $production = Production::query()
            ->where('id', $request->route('prod'))
            ->where('service_id', $service->uuid)
            ->firstOrFail();

        // Rota dedicada para abrir uma produção específica a partir de notificações.
        // Para Desenho, redireciona para a fila principal com abertura direta do chat/view.
        if ($service->folder === 'desenho') {
            return redirect()->route('services.main', [
                'service'             => $service->uuid,
                'open_project_review' => 1,
                'production'          => $production->id,
                'note'                => $production->note_id,
            ]);
        }

        return redirect()->route('services.main', ['service' => $service->uuid]);
    }

    public function historic(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.historic', [
            'service' => $service,
        ]);
    }

    public function waiting_d5_create(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.pagamento.pending-d5-create', [
            'service' => $service,
        ]);
    }

    public function waiting_list(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.waitinglist', [
            'service' => $service,
        ]);
    }

    public function hiringsurvey(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.levantamento.historicviab', [
            'service' => $service,
        ]);
    }

    public function waiting_return(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.waiting-return', [
            'service' => $service,
        ]);
    }

    public function protocolNote(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.noteprotocol', [
            'service' => $service,
            'note'    => $request->route('note'),
        ]);
    }

    public function adsRequests(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.ads_requests', [
            'service' => $service,
        ]);
    }

    public function cancellation_exec_queue(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.cancellation-exec-queue', [
            'service' => $service,
        ]);
    }

    public function cancellation_exec_ongoing(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.cancellation-exec-ongoing', [
            'service' => $service,
        ]);
    }

    public function cancellation_exec_history(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.cancellation-exec-history', [
            'service' => $service,
        ]);
    }

    public function cancellation_exec_show(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.cancellation-exec-show', [
            'service' => $service,
            'request' => $request->route('request'),
        ]);
    }

    public function cancellation_exec_bulk(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.cancellation-exec-bulk', [
            'service' => $service,
        ]);
    }

    public function uncancellation_create(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.uncancellation-create', [
            'service' => $service,
        ]);
    }

    public function uncancellation_exec_queue(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.uncancellation-exec-queue', [
            'service' => $service,
        ]);
    }

    public function uncancellation_exec_ongoing(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.uncancellation-exec-ongoing', [
            'service' => $service,
        ]);
    }

    public function uncancellation_exec_show(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.uncancellation-exec-show', [
            'service' => $service,
            'request' => $request->route('request'),
        ]);
    }

    public function uncancellation_exec_history(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        if (!$service || $service->folder !== 'pagamento') {
            abort(403, 'Recurso não implementado.');
        }

        return view('services.pagamento.uncancellation-exec-history', [
            'service' => $service,
        ]);
    }

    // Reclamações
    public function protests_list(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.protests.list', [
            'service' => $service,
        ]);
    }

    public function protests_closed(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.protests.closed', [
            'service' => $service,
        ]);
    }

    public function protests_view(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.' . $service->folder . '.protests.view', [
            'service' => $service,
        ]);
    }

    // Orgao Externo
    public function oexterno_released_works(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.releasedWorks', [
            'service' => $service,
        ]);
    }

    public function oexterno_undefined(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.undefined', [
            'service' => $service,
        ]);
    }

    public function oexterno_waiting_payment(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.waitingPayment', [
            'service' => $service,
        ]);
    }

    public function oexterno_waiting_orgao(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.waitingOE', [
            'service' => $service,
        ]);
    }

    public function oexterno_waiting_taxa(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.waitingTax', [
            'service' => $service,
        ]);
    }

    public function oexterno_dashboard(Request $request)
    {
        $service = Service::where('uuid', $request->route('service'))->first();

        return view('services.oexterno.dashboard', [
            'service' => $service,
        ]);
    }
}
