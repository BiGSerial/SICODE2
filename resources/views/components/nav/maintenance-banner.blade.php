{{-- Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md): aviso com contagem regressiva no topo de toda tela (fecha até faltarem
     30 min, depois fica fixo) e a cobertura de quando o sistema cai com a tela aberta. Comportamento em resources/js/ops/maintenance-banner.js;
     o estado inicial vem daqui (sem requisição) e a tela consulta de novo de tempos em tempos. --}}
@auth
    @php $maintenance = app(\App\Services\Maintenance\MaintenanceService::class)->banner(); @endphp
    {{-- Página servida com o sistema em manutenção = quem entrou pelo link de entrada (superadm): faixa, sem cobrir a tela. --}}
    <div class="maint-banner" role="alert" aria-live="polite" data-maintenance-banner data-url="{{ route('maintenance_banner') }}" data-bypass="{{ app()->isDownForMaintenance() ? '1' : '0' }}" data-state="{{ json_encode($maintenance, JSON_UNESCAPED_UNICODE) }}" hidden>
        <i class="ri-tools-line maint-banner-icon" aria-hidden="true"></i>
        <div class="maint-banner-text">
            <strong data-maint-title>Manutenção programada</strong>
            <span data-maint-message></span>
            <small data-maint-end></small>
        </div>
        <div class="maint-banner-count" data-maint-count aria-label="Tempo até a manutenção">--:--</div>
        <button type="button" class="btn-close btn-close-white maint-banner-close" data-maint-close aria-label="Fechar o aviso" title="Fechar (o aviso volta ao abrir outra tela e fica fixo nos últimos 30 minutos)"></button>
    </div>

    <div class="maint-overlay" data-maintenance-overlay hidden>
        <div class="maint-card">
            <i class="ri-tools-line" aria-hidden="true"></i>
            <h1>O sistema está em manutenção</h1>
            <p data-maint-overlay-message></p>
            <p data-maint-overlay-end></p>
            <p><strong>Esta página volta sozinha quando o sistema for liberado.</strong></p>
        </div>
    </div>

    {{-- Janela de aviso da manutenção agendada: uma vez de manhã e uma à tarde, desde o agendamento até o início; fechada, não volta no
         período (MaintenanceService::noticeFor). Só HTML: o maintenance-banner.js abre e registra o fechamento. --}}
    @if ($notice = app(\App\Services\Maintenance\MaintenanceService::class)->noticeFor(auth()->user()))
        @php $day = $notice->starts_at->isToday() ? 'Hoje' : ($notice->starts_at->isTomorrow() ? 'Amanhã, ' . $notice->starts_at->format('d/m') : $notice->starts_at->format('d/m/Y')); @endphp
        <div class="modal ops-modal sys-notice" tabindex="-1" aria-labelledby="maintNoticeTitle" aria-hidden="true"
            data-system-notice data-kind="maintenance" data-id="{{ $notice->id }}" data-url="{{ route('maintenance_banner.seen') }}" data-token="{{ csrf_token() }}">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content closure-dash ops-list">
                    <div class="modal-header">
                        <div>
                            <span class="modal-eyebrow">Aviso do sistema</span>
                            <h5 class="modal-title" id="maintNoticeTitle">Manutenção programada</h5>
                        </div>
                        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="sys-notice-lead">
                            <span class="sys-notice-icon is-warn"><i class="ri-tools-line" aria-hidden="true"></i></span>
                            <div class="sys-notice-text">
                                <p class="sys-notice-when">{{ $day }} às {{ $notice->starts_at->format('H:i') }}</p>
                                <p class="ops-sub">O sistema fica fora do ar. Previsão de volta: {{ $notice->expectedEnd()->format('d/m/Y H:i') }}.</p>
                                <p>{{ \App\Support\Notices\NoticeVars::fill($notice->message) }}</p>
                                <p class="ops-sub">Nas 2 horas antes, uma faixa no topo mostra a contagem regressiva; nos últimos 30 minutos ela fica fixa.</p>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <span class="ops-sub sys-notice-foot-note">Aparece uma vez de manhã e uma à tarde até a manutenção.</span>
                        <div class="sys-notice-actions">
                            <button type="button" class="btn btn-primary" data-bs-dismiss="modal"><i class="ri-check-line" aria-hidden="true"></i> Entendi</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Avisos do sistema (ex.: novo endereço): mesma janela, uma vez de manhã e uma à tarde enquanto o aviso estiver no ar
         (SystemNoticeService::pendingFor). Mais de um: abrem um depois do outro. --}}
    @foreach (app(\App\Services\Maintenance\SystemNoticeService::class)->pendingFor(auth()->user()) as $sys)
        @php $link = $sys->shown('link_url'); @endphp
        <div class="modal ops-modal sys-notice" tabindex="-1" aria-labelledby="sysNoticeTitle{{ $sys->id }}" aria-hidden="true"
            data-system-notice data-kind="notice" data-id="{{ $sys->id }}" data-url="{{ route('maintenance_banner.seen') }}" data-token="{{ csrf_token() }}">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content closure-dash ops-list">
                    <div class="modal-header">
                        <div>
                            <span class="modal-eyebrow">Aviso do sistema</span>
                            <h5 class="modal-title" id="sysNoticeTitle{{ $sys->id }}">{{ $sys->shown('title') }}</h5>
                        </div>
                        <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="sys-notice-lead">
                            <span class="sys-notice-icon"><i class="ri-information-line" aria-hidden="true"></i></span>
                            <div class="sys-notice-text">
                                <p>{!! nl2br(e($sys->shown('message'))) !!}</p>
                            </div>
                        </div>
                        @if ($link)
                            <div class="sys-notice-link">
                                <div class="sys-notice-link-text">
                                    <small>Endereço</small>
                                    <a href="{{ $link }}" target="_blank" rel="noopener noreferrer" title="{{ $link }}">{{ $link }}</a>
                                </div>
                                <a class="btn btn-primary" href="{{ $link }}" target="_blank" rel="noopener noreferrer">
                                    {{ $sys->shown('link_label') }} <i class="ri-arrow-right-up-line" aria-hidden="true"></i>
                                </a>
                            </div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <span class="ops-sub sys-notice-foot-note">Aparece uma vez de manhã e uma à tarde até {{ $sys->ends_at->format('d/m/Y') }}.</span>
                        <div class="sys-notice-actions">
                            <button type="button" class="btn {{ $link ? 'btn-outline-secondary' : 'btn-primary' }}" data-bs-dismiss="modal"><i class="ri-check-line" aria-hidden="true"></i> Entendi</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach
@endauth
