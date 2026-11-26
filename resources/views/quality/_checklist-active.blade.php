{{--
    Apontamentos ativos do checklist (aba Checklist da Nota), no mesmo formato que o usuário vê na janela "Ver apontamentos":
    o que o N1 pediu, o retorno do usuário e a situação. Só os ativos (a responder ou aguardando validação).
    Espera $process, $activeEntries e $canValidate (N1 analisando: aceita ou devolve cada retorno).
--}}
<div class="qc qc-issues">
    <div class="qc-issues-head">
        <div>
            <div class="qc-issues-note">{{ $process->phase->label() }} · rodada {{ $process->round_number }}</div>
            <div class="qc-issues-title">
                @if ($activeEntries->isEmpty())
                    <i class="ri-checkbox-circle-fill text-success"></i> Nenhum apontamento ativo
                @else
                    {{ $activeEntries->count() }} {{ $activeEntries->count() === 1 ? 'apontamento ativo' : 'apontamentos ativos' }}
                    · <span class="text-danger">{{ $activeEntries->where('status', 'ISSUE')->count() }} a responder</span>
                    · <span class="text-warning-emphasis">{{ $activeEntries->where('status', 'RESOLVED')->count() }} respondidos</span>
                @endif
            </div>
        </div>
        <a href="{{ route('quality.process.checklist', $process) }}" class="btn btn-outline-primary btn-sm"><i class="ri-list-check-2"></i> Abrir checklist completo</a>
    </div>

    @if ($activeEntries->isEmpty())
        <x-closure.empty-state icon="ri-checkbox-circle-line" title="Nada pendente no checklist" text="Não há apontamento a responder nem retorno aguardando validação nesta rodada." />
    @else
        <div class="qc-issues-list">
            @foreach ($activeEntries as $entry)
                <div class="qc-item is-compact {{ $canValidate && $entry->status === 'RESOLVED' ? 'is-awaiting' : '' }}" data-status="{{ $entry->status }}">
                    <div class="qc-code">{{ $entry->code }}</div>
                    <div class="qc-main">
                        <div class="qc-q">{{ $entry->question }}</div>
                        <div class="qc-meta">
                            <span class="badge text-bg-{{ $entry->severity === 'Grave' ? 'danger' : 'warning' }}">{{ $entry->severity }}</span>
                            <span class="badge text-bg-{{ $entry->status === 'ISSUE' ? 'danger' : 'warning' }}">{{ $entry->status === 'ISSUE' ? 'A responder pelo usuário' : 'Respondido · aguardando validação' }}</span>
                        </div>
                        {{-- Sempre o par: o apontamento do N1 e a resposta do usuário (ou que ela ainda falta) --}}
                        <div class="qc-msgs qc-pair">
                            <div class="qc-msg n1"><i class="ri-error-warning-line"></i><div><span class="who">Apontamento do N1</span>{{ $entry->observation ?: '—' }}</div></div>
                            @if ($entry->resolution && $entry->status === 'RESOLVED')
                                <div class="qc-msg user"><i class="ri-reply-line"></i><div><span class="who">Resposta do usuário{{ $entry->ResolvedBy ? ' · ' . $entry->ResolvedBy->name : '' }}{{ $entry->resolved_at ? ' · ' . $entry->resolved_at->format('d/m/Y H:i') : '' }}</span>{{ $entry->resolution }}</div></div>
                            @else
                                <div class="qc-msg is-waiting"><i class="ri-time-line"></i><div><span class="who">Resposta do usuário</span>Aguardando a resposta do usuário.</div></div>
                            @endif
                        </div>
                        @if ($canValidate && $entry->status === 'RESOLVED')
                            <div class="d-flex flex-wrap gap-2 mt-2">
                                <form method="post" action="{{ route('quality.process.checklist.validate', [$process, $entry]) }}">@csrf<input type="hidden" name="accepted" value="1"><input type="hidden" name="back_to" value="q-checklist">
                                    <button class="btn btn-success btn-sm"><i class="ri-check-line"></i> Aceitar retorno</button></form>
                                <form method="post" action="{{ route('quality.process.checklist.validate', [$process, $entry]) }}">@csrf<input type="hidden" name="accepted" value="0"><input type="hidden" name="back_to" value="q-checklist">
                                    <button class="btn btn-outline-danger btn-sm" data-confirm="O item volta a ficar aberto para o usuário responder de novo." data-confirm-title="Rejeitar o retorno?" data-confirm-ok="Rejeitar"><i class="ri-close-line"></i> Rejeitar retorno</button></form>
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
