{{-- Avisos do sistema (docs/admin/MANUTENCAO_PROGRAMADA.md): janela para os perfis escolhidos, uma vez de manhã e uma à tarde no período. Só o superadm. --}}
<div class="closure-dash my-panel ops-list">
    <h2 class="mp-section-title mt-4">Avisos do sistema</h2>
    <div class="row g-3">
        <div class="col-lg-5">
            <section class="mp-panel h-100" data-tour="avisos.novo">
                <div class="mp-panel-head"><h2 class="mp-panel-title">Novo aviso</h2></div>
                <div class="mp-panel-body">
                    <div class="mb-3">
                        <label class="form-label" for="notice-title">Título <span class="close-required">*</span></label>
                        <input id="notice-title" type="text" maxlength="120" class="form-control" wire:model.defer="title" placeholder="Ex.: O SICODE mudou de endereço">
                    </div>
                    <div class="mb-3" data-tour="avisos.variaveis">
                        <label class="form-label" for="notice-message">Mensagem <span class="close-required">*</span></label>
                        <textarea id="notice-message" rows="4" maxlength="1000" class="form-control" wire:model.defer="message"
                            placeholder="Ex.: A partir de 05/01 o endereço atual será descontinuado. Acesse pelo novo endereço e atualize os seus favoritos."></textarea>
                        <x-ops.notice-vars where=", no título e no link" />
                    </div>
                    <div class="row g-2 mb-3" data-tour="avisos.link">
                        <div class="col-md-7">
                            <label class="form-label" for="notice-link">Link (opcional)</label>
                            <input id="notice-link" type="url" maxlength="500" class="form-control" wire:model.defer="linkUrl" placeholder="https://...">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="notice-link-label">Texto do botão</label>
                            <input id="notice-link-label" type="text" maxlength="60" class="form-control" wire:model.defer="linkLabel" placeholder="Acessar o novo endereço">
                        </div>
                    </div>
                    <div class="mb-3" data-tour="avisos.perfis">
                        <span class="form-label d-block">Quem vê</span>
                        <div class="row g-1">
                            @foreach ($options as $key => $label)
                                <div class="col-sm-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="notice-profile-{{ $key }}" value="{{ $key }}" wire:model="profiles">
                                        <label class="form-check-label" for="notice-profile-{{ $key }}">{{ $label }}</label>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <div class="form-text">Nenhum marcado = todos. Com vários, vê quem tiver qualquer um deles. Alcança <strong>{{ number_format($reach, 0, ',', '.') }}</strong> {{ $reach === 1 ? 'pessoa' : 'pessoas' }}.</div>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="notice-start">No ar de <span class="close-required">*</span></label>
                            <input id="notice-start" type="datetime-local" class="form-control" wire:model.defer="startsAt">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="notice-end">Até <span class="close-required">*</span></label>
                            <input id="notice-end" type="datetime-local" class="form-control" wire:model.defer="endsAt">
                        </div>
                        <div class="col-12 form-text m-0">Até {{ $maxDays }} dias. Cada pessoa vê uma vez de manhã e uma à tarde.</div>
                    </div>
                    <button type="button" class="btn btn-primary" wire:click="create" wire:loading.attr="disabled" wire:target="create"
                        data-confirm="O aviso abre para os perfis escolhidos no período marcado." data-confirm-title="Publicar aviso" data-confirm-ok="Publicar">
                        <i class="ri-notification-badge-line" aria-hidden="true"></i> Publicar aviso
                    </button>
                </div>
            </section>
        </div>

        <div class="col-lg-7">
            <section class="mp-panel h-100" data-tour="avisos.lista">
                <div class="mp-panel-head"><h2 class="mp-panel-title">Avisos</h2></div>
                <div class="ops-table-wrap">
                    <table class="table ops-table mp-table">
                        <colgroup>
                            <col>
                            <col style="width: 160px">
                            <col style="width: 150px">
                            <col style="width: 110px">
                        </colgroup>
                        <thead>
                            <tr>
                                <th class="is-left">Aviso</th>
                                <th class="is-left">Quem vê</th>
                                <th class="is-left">Período</th>
                                <th class="is-left">Situação</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($notices as $n)
                                @php [$label, $tone] = $n->situation(); @endphp
                                <tr wire:key="notice-{{ $n->id }}">
                                    <td class="is-left">
                                        <strong class="d-block text-truncate" title="{{ $n->title }}">{{ $n->title }}</strong>
                                        <span class="ops-sub d-block text-truncate" title="{{ $n->message }}">{{ $n->message }}</span>
                                        <span class="ops-sub">Por {{ $n->CreatedBy?->name ?? '—' }}@if ($n->canceled_at) · cancelado por {{ $n->CanceledBy?->name ?? '—' }} em {{ $n->canceled_at->format('d/m H:i') }}@endif</span>
                                    </td>
                                    <td class="is-left small">{{ $n->audienceLabel() }}</td>
                                    <td class="is-left small">{{ $n->starts_at->format('d/m/Y H:i') }}<br>até {{ $n->ends_at->format('d/m/Y H:i') }}</td>
                                    <td class="is-left">
                                        <x-ops.badge :tone="$tone" :label="$label" sm />
                                        @if ($n->isOpen())
                                            <button type="button" class="btn btn-link btn-sm text-danger p-0 d-block mt-1" wire:click="cancel({{ $n->id }})"
                                                data-confirm="O aviso deixa de aparecer para todos." data-confirm-title="Cancelar aviso" data-confirm-ok="Cancelar aviso" data-confirm-danger>Cancelar</button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-muted py-4">Nenhum aviso publicado.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>
    <x-ops.pager :paginator="$notices" />
</div>
