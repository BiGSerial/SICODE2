{{-- Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md): agendar, cancelar e liberar; histórico. Só o superadm. --}}
<div class="closure-dash my-panel ops-list">
    <x-ops.hero eyebrow="Administração · Sistema" title="Avisos e manutenção"
        subtitle="Manutenção programada: avisa todos e põe o sistema em manutenção na hora marcada (a volta é manual, aqui). Avisos do sistema: recados para os perfis escolhidos." />

    <h2 class="mp-section-title mt-4">Manutenção programada</h2>

    <div class="row g-3">
        <div class="col-lg-5">
            <section class="mp-panel h-100" data-tour="manutencao.agendar">
                <div class="mp-panel-head"><h2 class="mp-panel-title">Agendar</h2></div>
                <div class="mp-panel-body">
                    @if ($current)
                        <p class="text-muted m-0">Já existe uma manutenção {{ $current->status === 'active' ? 'em andamento' : 'agendada' }}. Cancele ou libere antes de agendar outra.</p>
                    @else
                        <div class="mb-3">
                            <label class="form-label" for="maint-start">Início <span class="close-required">*</span></label>
                            <input id="maint-start" type="datetime-local" class="form-control" wire:model.defer="startsAt">
                            <div class="form-text">Pelo menos {{ $limits['lead'] }} minutos à frente. O aviso aparece 2 h antes (ou já, se faltar menos).</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="maint-duration">Duração prevista (minutos) <span class="close-required">*</span></label>
                            <input id="maint-duration" type="number" min="{{ $limits['min'] }}" max="{{ $limits['max'] }}" step="5" class="form-control" wire:model.defer="expectedMinutes">
                            <div class="form-text">Só informa a previsão de volta; quem libera é você.</div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="maint-message">Mensagem do aviso <span class="close-required">*</span></label>
                            <textarea id="maint-message" rows="4" maxlength="500" class="form-control" wire:model.defer="message"></textarea>
                            <x-ops.notice-vars where="" />
                        </div>
                        <button type="button" class="btn btn-primary" wire:click="schedule" wire:loading.attr="disabled" wire:target="schedule"
                            data-confirm="Todos os usuários desta região verão o aviso e o sistema sairá do ar na hora marcada." data-confirm-title="Agendar manutenção" data-confirm-ok="Agendar">
                            <i class="ri-calendar-check-line" aria-hidden="true"></i> Agendar manutenção
                        </button>
                    @endif
                </div>
            </section>
        </div>

        <div class="col-lg-7">
            <section class="mp-panel h-100" data-tour="manutencao.atual">
                <div class="mp-panel-head"><h2 class="mp-panel-title">Agora</h2></div>
                <div class="mp-panel-body">
                    @if (!$current)
                        <x-closure.empty-state icon="ri-checkbox-circle-line" title="Nenhuma manutenção agendada" text="O sistema segue no ar normalmente." />
                    @else
                        @php [$label, $tone] = \App\Models\ScheduledMaintenance::STATUSES[$current->status]; @endphp
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <x-ops.badge :tone="$tone" :label="$label" />
                            <span>Início em <strong>{{ $current->starts_at->format('d/m/Y H:i') }}</strong> · previsão de volta {{ $current->expectedEnd()->format('d/m/Y H:i') }}</span>
                        </div>
                        <p class="mb-2">{{ \App\Support\Notices\NoticeVars::fill($current->message) }}</p>
                        <p class="small text-muted mb-3">Agendada por {{ $current->CreatedBy?->name ?? '—' }} em {{ $current->created_at->format('d/m/Y H:i') }}.</p>

                        <div class="ops-modal-box mb-3" data-tour="manutencao.link">
                            <p class="m-0 mb-1"><strong>Link de entrada durante a manutenção</strong> (só para quem vai conferir o sistema antes de liberar):</p>
                            <code class="d-block text-break">{{ $bypass }}</code>
                            <p class="small text-muted m-0 mt-1">Abra este link depois que o sistema cair: ele libera o seu navegador e leva a esta tela para você liberar. Não compartilhe.</p>
                        </div>

                        @if ($current->status === 'scheduled')
                            <button type="button" class="btn btn-outline-danger" wire:click="cancel({{ $current->id }})"
                                data-confirm="O aviso some para todos e o sistema não sai do ar." data-confirm-title="Cancelar a manutenção" data-confirm-ok="Cancelar manutenção" data-confirm-danger>
                                <i class="ri-close-circle-line" aria-hidden="true"></i> Cancelar manutenção
                            </button>
                        @else
                            <button type="button" class="btn btn-success" wire:click="release({{ $current->id }})" data-tour="manutencao.liberar"
                                data-confirm="O sistema volta para todos os usuários desta região." data-confirm-title="Liberar o sistema" data-confirm-ok="Liberar">
                                <i class="ri-play-circle-line" aria-hidden="true"></i> Liberar o sistema
                            </button>
                        @endif
                    @endif
                </div>
            </section>
        </div>
    </div>

    <h2 class="mp-section-title mt-4">Histórico das manutenções</h2>
    <section class="mp-panel" data-tour="manutencao.historico">
        <div class="ops-table-wrap">
            <table class="table ops-table mp-table">
                <colgroup>
                    <col style="width: 150px">
                    <col style="width: 130px">
                    <col>
                    <col style="width: 200px">
                    <col style="width: 230px">
                </colgroup>
                <thead>
                    <tr>
                        <th class="is-left">Início</th>
                        <th class="is-left">Situação</th>
                        <th class="is-left">Mensagem</th>
                        <th class="is-left">Agendada por</th>
                        <th class="is-left">Encerramento</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($history as $m)
                        @php [$label, $tone] = \App\Models\ScheduledMaintenance::STATUSES[$m->status]; @endphp
                        <tr wire:key="maint-{{ $m->id }}">
                            <td class="is-left"><x-ops.date :date="$m->starts_at" time /></td>
                            <td class="is-left"><x-ops.badge :tone="$tone" :label="$label" sm /></td>
                            <td class="is-left text-truncate" title="{{ $m->message }}">{{ $m->message }}</td>
                            <td class="is-left">{{ $m->CreatedBy?->name ?? '—' }}</td>
                            <td class="is-left small">
                                @if ($m->status === 'released')
                                    Liberada {{ $m->released_at?->format('d/m/Y H:i') }} por {{ $m->ReleasedBy?->name ?? 'servidor (artisan up)' }}
                                @elseif ($m->status === 'canceled')
                                    Cancelada {{ $m->canceled_at?->format('d/m/Y H:i') }} por {{ $m->CanceledBy?->name ?? '—' }}
                                @elseif ($m->status === 'missed')
                                    O agendador não rodou na hora: o sistema não saiu do ar.
                                @elseif ($m->status === 'active')
                                    Em manutenção desde {{ $m->activated_at?->format('d/m/Y H:i') }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">Nenhuma manutenção registrada.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <x-ops.pager :paginator="$history" />
</div>
