<?php

namespace App\Http\Controllers;

use App\Models\Note;
use App\Services\WorkSchedules\WorkScheduleRoles;
use Illuminate\Contracts\View\View;
use Illuminate\Http\{RedirectResponse, Request};

/** Páginas da Programação de obras (docs/programacao/README.md). Permissões nas rotas; as telas são componentes Livewire. */
class WorkScheduleController extends Controller
{
    /** Porta de entrada do módulo: por enquanto, a caixa "Sem programação". */
    public function index(): RedirectResponse
    {
        return redirect()->route('work_schedule.pending');
    }

    public function pending(): View
    {
        return view('work_schedules.pending');
    }

    public function members(): View
    {
        return view('work_schedules.members');
    }

    /** Tela da obra: só para quem enxerga a regional dela. */
    public function work(Request $request, Note $note, WorkScheduleRoles $roles): View
    {
        abort_unless($roles->canSee($request->user(), $note), 403);

        return view('work_schedules.work', ['note' => $note]);
    }

    /** Portal da parceira: as obras que o programador enviou à empresa dela (rota `partner.*`, permissão `work_schedule.list`). */
    public function partner(Request $request, WorkScheduleRoles $roles): View
    {
        abort_unless($roles->canPartnerView($request->user()), 403);

        return view('work_schedules.partner');
    }

    /** Portal da parceira: a grade de programações de uma obra enviada à empresa dela; ali ela propõe datas e informa a execução. */
    public function partnerWork(Request $request, Note $note, WorkScheduleRoles $roles): View
    {
        abort_unless($roles->canPartnerSeeWork($request->user(), $note), 403);

        return view('work_schedules.partner_work', ['note' => $note]);
    }

    /** "Enviadas à parceira": aguardando a parceira, propostas para aprovar e programadas, nas regionais de quem olha. */
    public function sent(): View
    {
        return view('work_schedules.sent');
    }

    /** Abre a obra pelo número da Nota/OV (com ou sem os zeros à esquerda). */
    public function find(Request $request, WorkScheduleRoles $roles): RedirectResponse
    {
        $number = preg_replace('/\D+/', '', (string) $request->query('nota'));
        $note   = $number === '' ? null : Note::query()
            ->whereIn('note', array_unique([$number, ltrim($number, '0')]))
            ->orderBy('id')->first();

        if (!$note || !$roles->canSee($request->user(), $note)) {
            return back()->with('error', 'Obra ' . ($number ?: 'informada') . ' não encontrada nas suas regionais.');
        }

        return redirect()->route('work_schedule.work', $note);
    }
}
