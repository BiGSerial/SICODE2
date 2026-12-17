<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class EngineerController extends Controller
{
    public function main()
    {
        return view('engineers.main');
    }

    public function viab_list()
    {
        return view('engineers.viablist');
    }

    public function viability_waiting()
    {
        return view('engineers.viability_waiting');
    }

    public function viab_reject()
    {
        return view('engineers.rejectedViabList');
    }

    public function justified_viab()
    {
        return view('engineers.justifyViab');
    }

    public function viab_hist()
    {
        return view('engineers.viahist');
    }

    public function inform_obra()
    {
        return view('engineers.workinform');
    }

    public function inform_list()
    {
        return view('engineers.workinformList');
    }

    public function intern_return()
    {
        return view('engineers.returnInternList');
    }

    public function viability_reports()
    {
        return view('engineers.viabilityreports');
    }

    public function waiting_parc()
    {
        return view('engineers.parcial_inform_waiting');
    }

    public function pep_alerts()
    {
        return view('engineers.pep_alerts');
    }

    /** Cartas de pagamento das parceiras (docs/pagamento/CARTA_DE_PAGAMENTO.md). */
    public function paymentLetters()
    {
        return view('engineers.payment-letters');
    }

    /** Carta assinada aberta no navegador (miniatura e "Abrir" da tela de cartas). Antes do aceite da parceira: 403. */
    public function paymentLetterPreview(\App\Models\Payment\PaymentLetter $letter, \App\Services\Payment\Letters\PaymentLetterService $letters)
    {
        try {
            return $letters->previewForEngineer($letter, auth()->user());
        } catch (\App\Services\Payment\Letters\PaymentLetterException $e) {
            abort(403, $e->userMessage());
        }
    }

    public function hist_parc()
    {
        return view('engineers.parcial_hist');
    }

    // Analises
    public function analises_dashboard()
    {
        return view('engineers.analises.approval_dashboard');
    }

    public function analises_toAnalise()
    {
        return view('engineers.analises.approval_list');
    }

    public function analises_inAnalise()
    {
        return view('engineers.analises.approval_control');
    }

    public function analises_analised()
    {
        return view('engineers.analises.approval_history');
    }

    public function conclusion_dash()
    {
        return view('engineers.final_inform.dashboardFInform');
    }

    // D5 Aguardando Resolução
    public function waiting_dfive()
    {
        return view('engineers.waitingFiveNotes');
    }

    public function adsRequests()
    {
        return view('engineers.ads_requests');
    }

    public function adsSituation()
    {
        return view('engineers.ads_situation');
    }

    public function cancellationApprovals()
    {
        return view('engineers.cancellation_approvals');
    }

    public function cancellationApprovalShow(Request $request)
    {
        return view('engineers.cancellation_approval_show', [
            'request' => $request->route('request'),
        ]);
    }

    public function cancellationApprovalsHistory()
    {
        return view('engineers.cancellation_approvals_history');
    }

    public function cancellationRegional()
    {
        return view('engineers.cancellation_regional');
    }
}
