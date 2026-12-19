<?php

namespace App\Http\Controllers\Config;

use App\Http\Controllers\Controller;

class ConfigController extends Controller
{
    public function systemStatus()
    {
        return view('config.system_status');
    }

    public function systemHistory()
    {
        return view('config.system_history');
    }

    /** Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md). */
    public function systemMaintenance()
    {
        return view('config.system_maintenance');
    }

    public function systemSchedule()
    {
        return view('config.system_schedule');
    }

    public function sqlsrvHealth()
    {
        return view('config.sqlsrv_health');
    }

    /** Tecnologias e versões do servidor (só superadm; substitui o rodapé e o antigo /info com phpinfo()). */
    public function technologies(\Illuminate\Http\Request $request)
    {
        return view('config.system_technologies', [
            'report' => \App\Support\System\TechStack::report($request->server('SERVER_SOFTWARE') ?: null),
        ]);
    }

    public function applicationApiTokens()
    {
        return view('config.application_api_tokens');
    }

    public function main()
    {
        return redirect()->route('config.system.status');
    }

    public function services()
    {
        return view('config.services.main');
    }

    public function jobs_view()
    {
        return view('config.jobs');
    }

    public function adsRequestRecipients()
    {
        return view('config.ads_request_recipients');
    }

    public function acceptanceTerms()
    {
        return view('config.acceptance_terms');
    }

    public function holidayCalendar()
    {
        return view('config.holiday_calendar');
    }

    public function postWorkProcessRules()
    {
        return view('config.post_work_process_rules');
    }

    public function selfAssignRules()
    {
        return view('config.self_assign_rules');
    }

    public function internalReturnRules()
    {
        return view('config.internal_return_rules');
    }

    public function analysisClosureRules()
    {
        return view('config.analysis_closure_rules');
    }

    public function partnerDashboardLegalNotes()
    {
        return view('config.partner_dashboard_legal_notes');
    }
}
