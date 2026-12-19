<?php

namespace App\Http\Controllers;

use App\Services\Maintenance\{MaintenanceService, SystemNoticeService};
use Illuminate\Http\{JsonResponse, Request, Response};

/**
 * Aviso de manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md), consultado pelo resources/js/ops/maintenance-banner.js.
 * Durante a manutenção esta rota responde 503 (como todo o sistema): é assim que a tela aberta sabe que caiu.
 */
class MaintenanceBannerController extends Controller
{
    public function show(MaintenanceService $maintenance): JsonResponse
    {
        return response()->json(['maintenance' => $maintenance->banner()])->header('Cache-Control', 'no-store');
    }

    /** Fechou a janela de aviso (da manutenção agendada ou de um aviso do sistema): não volta neste período (manhã ou tarde). */
    public function seen(Request $request, MaintenanceService $maintenance): Response
    {
        if ($request->input('kind') === 'notice') {
            app(SystemNoticeService::class)->markSeen($request->user(), (int) $request->input('id'));
        } else {
            $maintenance->markNoticeSeen($request->user(), (int) $request->input('id'));
        }

        return response()->noContent();
    }
}
