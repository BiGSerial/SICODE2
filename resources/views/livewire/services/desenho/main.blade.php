@php
    use App\Custom\Notestatus;
    use App\Support\Ops\Tone;

    $statusCodes = $service->Status->count()
        ? $service->Status->where('exclusion', false)->unique('value')->pluck('value')->implode(' · ')
        : null;
    $hasCriteria = $this->hasListFilters() || filled($search) || filled($note_type) || $statusFilter !== '';
@endphp

{{-- Serviços → Desenho: a pilha de quem está logado. Padrão em docs/PADRAO_LISTAS_OPERACIONAIS.md. Hero → situação → ferramentas → painel com a tabela. --}}
<div class="closure-dash my-panel ops-list">

    <x-ops.hero
        :eyebrow="'Serviços · ' . $service->service"
        :title="$onlyRi ? 'Meus RIs de ' . mb_strtolower($service->service) : 'Minhas atividades de ' . mb_strtolower($service->service)"
        :subtitle="$onlyRi ? 'Retornos internos com você nesta atividade: têm prioridade e prazo curto (veja quanto tempo cada um está parado). Inicie, entregue pelo formulário da atividade e acompanhe o retorno.' : 'Acompanhamento de produção. Ordenação: prioridade, D5, tipo, prazo real e identificação.'"
        :updated-at="null">
    </x-ops.hero>

    {{-- Situação da pilha: os cartões de status são filtros. --}}
    @if (count($statusFilterOptions))
        <section class="ops-stats" aria-label="Status da produção">
            @foreach ($statusFilterOptions as $statusOption)
                <x-ops.stat :tone="$statusOption['tone']" :label="$statusOption['label']" :value="number_format($statusOption['count'], 0, ',', '.')"
                    :active="(string) $statusFilter === (string) $statusOption['value']" wire:click.prevent="setStatusFilter('{{ $statusOption['value'] }}')"
                    wire:key="desenho-status-{{ $statusOption['value'] === '' ? 'todos' : $statusOption['value'] }}"
                    :title="'Filtrar por ' . $statusOption['label']" />
            @endforeach
        </section>
    @endif

    <section class="ops-toolbar" aria-label="Filtros da lista">
        <div class="ops-toolbar-row">
            <x-ops.search wire:model.live.debounce.500ms="search" placeholder="Buscar nota, pedido ou rubrica" label="Buscar nota, pedido ou rubrica" />

            <x-ops.segmented name="servicoDesenhoNoteType" label="Tipo de nota" wire:model.live="note_type" :options="['1' => 'Nota', '2' => 'OV', '' => 'Ambos']" />

            <x-ops.sap-wait-toggle :hidden="$hideSapWaiting" :counts="$sapWaiting" />
            <x-ops.toggle :label="$showProjectReviewInProgress ? 'Ocultar em análise' : 'Mostrar em análise'" :icon="$showProjectReviewInProgress ? 'ri-eye-off-line' : 'ri-eye-line'"
                :on="$showProjectReviewInProgress" :count="$this->projectReviewInProgressCount" wire:click.prevent="toggleProjectReviewInProgress"
                title="Mostra ou oculta as atividades que estão em análise de projeto" />

            <span class="ops-toolbar-spacer"></span>

            @if ($hasCriteria)
                <button type="button" class="ops-chips-clear" wire:click="clearAllCriteria"><i class="ri-filter-off-line" aria-hidden="true"></i> Limpar tudo</button>
            @endif
        </div>

        <div class="ops-toolbar-row">
            <span class="ops-toolbar-label">Filtros da nota</span>
            <x-ops.filters :payload="$this->listFilterPayload()" />
        </div>

        @if ($this->hasListFilters())
            <div class="ops-toolbar-row">
                <x-ops.chips :chips="$this->listFilterChips()" />
            </div>
        @endif
    </section>

    <div class="mp-presets mb-3" role="tablist" aria-label="Acompanhamento">
        <button type="button" role="tab" class="mp-preset {{ $tab === 'producao' ? 'is-active' : '' }}" wire:click="setTab('producao')" aria-selected="{{ $tab === 'producao' ? 'true' : 'false' }}">Produção</button>
        <button type="button" role="tab" class="mp-preset {{ $tab === 'transferencias' ? 'is-active' : '' }}" wire:click="setTab('transferencias')" aria-selected="{{ $tab === 'transferencias' ? 'true' : 'false' }}">
            Transferências @livewire('components.transprod.count', ['service_id' => $service->uuid], key('transfer_count'))
        </button>
    </div>

    @if ($tab === 'transferencias')
        @livewire('components.transprod.translist', ['service' => $service->id], key('acc-translist-' . $service->id))
    @else
            <section class="mp-panel" aria-label="Acompanhamento de {{ $service->service }}">
                <div class="mp-panel-head">
                    <div>
                        <h2 class="mp-panel-title">Acompanhamento</h2>
                        <div class="mp-panel-sub">
                            {{ number_format($lists->total(), 0, ',', '.') }} {{ $lists->total() === 1 ? 'registro' : 'registros' }}@if ($statusCodes) · status {{ $statusCodes }}@endif
                        </div>
                    </div>
                    <span class="mp-pill" wire:loading.delay>Atualizando…</span>
                </div>

                <x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none" :rows="min(10, max(4, $rows->count()))" :cols="8" />

                @if ($rows->isEmpty())
                    <div class="mp-panel-body">
                        <x-closure.empty-state
                            :title="$hasCriteria ? 'Nenhuma atividade para os filtros escolhidos' : 'Nenhuma atividade atribuída'"
                            :text="$hasCriteria ? 'Ajuste ou limpe os filtros para ver mais atividades.' : 'Quando houver tarefas de ' . mb_strtolower($service->service) . ' para você, elas aparecem aqui.'"
                            icon="ri-inbox-line" />
                        @if ($hasCriteria)
                            <div class="text-center mt-2"><button type="button" class="btn btn-outline-primary btn-sm btn-dash" wire:click="clearAllCriteria">Limpar filtros</button></div>
                        @endif
                    </div>
                @else
                    <div class="ops-table-wrap" wire:loading.delay.class="d-none">
                        <table class="table ops-table">
                            <colgroup>
                                @foreach ([154, 70, 52, 130, 150, 70, 96, 96, 144, 120, 150, 220] as $w)
                                    <col style="width: {{ $w }}px">
                                @endforeach
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="is-left">Nota · rubrica</th>
                                    <th>Arquivos</th>
                                    <th>DOE</th>
                                    <th class="is-left">Localização</th>
                                    <th class="is-left">Descrição</th>
                                    <th>Postes L</th>
                                    <th>Status da nota</th>
                                    <th>DStatus</th>
                                    <th>Tempos</th>
                                    <th>Prazo real</th>
                                    <th>Status</th>
                                    <th><span class="visually-hidden">Ações</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($rows as $row)
                                    <tr wire:key="mine-{{ $row['id'] }}" @class(['ops-row-late' => $row['qualityReturn'] ?? null, 'ops-row-priority' => $row['priority'] && !($row['qualityReturn'] ?? null), 'ops-row-' . ($row['sap']['state'] ?? '') => $row['sap']])>
                                        <td>
                                            @if ($row['reviewTracked'] && in_array($row['status'], [30, 31, 32], true))
                                                <div class="ops-cell-stack ops-note-cell">
                                                    <span class="ops-note-line">
                                                        <x-ops.copy :value="$row['note']" label="Nota/OV" />
                                                        <x-ops.badge class="ops-note-badge ops-clickable" :tone="$row['reviewBadge']['tone']" :hint="$row['reviewBadge']['hint']"
                                                            wire:click="openProjectReviewReadonly({{ $row['id'] }}, {{ $row['noteId'] }})">{{ $row['note'] }}</x-ops.badge>
                                                    </span>
                                                    @include('livewire.services.desenho.partials.note-extras', ['row' => $row])
                                                </div>
                                            @elseif (isset($riViews[$row['id']]))
                                                <x-ops.ri-note :ri="$riViews[$row['id']]" :note="$row['note']" :sub="$row['rubrica'] ?: null">
                                                    @include('livewire.services.desenho.partials.note-extras', ['row' => $row])
                                                </x-ops.ri-note>
                                            @elseif ($row['ri'])
                                                <x-ops.note :note="$row['note']" :sub="$row['rubrica'] ?: null" kind="ri" tone="blue" hint="Retorno interno – clique para ver"
                                                    wire:click="$dispatchTo('services.desenho.actions.responserinfo', 'getInfoResponse', [{{ $row['id'] }}])">
                                                    @include('livewire.services.desenho.partials.note-extras', ['row' => $row])
                                                </x-ops.note>
                                            @elseif ($row['ri'])
                                                <x-ops.note :note="$row['note']" :sub="$row['rubrica'] ?: null" kind="ri" tone="blue" hint="Retorno interno – clique para ver o pedido, a conversa e o histórico"
                                                    wire:click="{{ isset($riViews[$row['id']]) ? '$dispatchTo(\'internal-returns.show\', \'openRi\', [' . $riViews[$row['id']]->ref->id . '])' : '$dispatchTo(\'services.desenho.actions.responserinfo\', \'getInfoResponse\', [' . $row['id'] . '])' }}">
                                                    @include('livewire.services.desenho.partials.note-extras', ['row' => $row])
                                                </x-ops.note>
                                            @else
                                                <x-ops.note :note="$row['note']" :sub="$row['rubrica'] ?: null">
                                                    @include('livewire.services.desenho.partials.note-extras', ['row' => $row])
                                                </x-ops.note>
                                            @endif
                                        </td>

                                        <td><x-files.select-download-list :files="$row['files']" /></td>

                                        <td>
                                            @if ($row['doe'])
                                                <x-ops.badge sm tone="green" icon="ri-checkbox-circle-line" label="DOE" hint="Nota com DOE" />
                                            @else
                                                <span class="ops-empty">—</span>
                                            @endif
                                        </td>


                                        <td class="is-left">
                                            <span class="fw-semibold d-block text-truncate" title="{{ $row['city'] }}">{{ $row['city'] ?: '—' }}</span>
                                            <span class="ops-sub text-truncate">{{ $row['zone'] ?: 'Sem zona' }}</span>
                                        </td>

                                        <td class="is-left"><span class="d-block text-truncate" title="{{ $row['material'] }}">{{ $row['material'] ?: '—' }}</span></td>

                                        <td>{{ $row['postes'] ?? '—' }}</td>

                                        <td>
                                            <div class="ops-cell-stack is-center" title="Status atual da nota e o status recebido no despacho">
                                                <span class="fw-semibold">{{ $row['noteStatus'] ?: '—' }}</span>
                                                <span class="ops-sub">{{ $row['receivedStatus'] ?: '—' }}</span>
                                            </div>
                                        </td>

                                        <td><x-ops.date :tone="$row['daysTone']" :date="$row['statusAt']" :since="$row['days']" :hint="$row['daysHint']" /></td>

                                        <td>
                                            <x-ops.times :items="[
                                                ['label' => 'Despachado', 'days' => $row['dispatchDays'], 'date' => $row['dispatchAt'], 'rule' => 'dispatch'],
                                                ['label' => 'Atribuído', 'days' => $row['attDays'], 'date' => $row['attAt'], 'rule' => 'assigned'],
                                            ]" />
                                        </td>

                                        <td>
                                            <x-ops.date flip :tone="$row['deadline']['tone']" :date="$row['deadline']['due']" :sub="$row['deadline']['label']" :hint="$row['deadline']['hint']" />
                                        </td>

                                        <td>
                                            <div class="ops-cell-stack is-center">
                                                <x-ops.badge class="ops-clickable" :tone="Tone::forProductionStatus($row['status'])" :label="Notestatus::status($row['status'])->status" hint="Clique para ver o histórico de status"
                                                    wire:click="$dispatchTo('components.status.show-status', 'showStatus', [{{ $row['id'] }}, {{ $row['status'] }}])" />
                                                <x-ops.sap-wait :sap="$row['sap']" />
                                                @if ($row['quality'])
                                                    <x-ops.badge sm tone="teal" icon="ri-shield-check-line" :label="'Qualidade · ' . $row['quality']['phase']"
                                                        hint="Atividade originada pela Qualidade: use o formulário da Qualidade para enviar ao N1." />
                                                @endif
                                                @if ($row['qualityReturn'] ?? null)
                                                    @php $qr = $row['qualityReturn']; @endphp
                                                    <x-ops.badge sm tone="red" icon="ri-arrow-go-back-line" :label="'Devolvido pelo ' . $qr['level'] . ' · rodada ' . $qr['round']"
                                                        :hint="'Devolvido' . ($qr['author'] ? ' por ' . $qr['author'] : '') . ($qr['at'] ? ' em ' . $qr['at']->format('d/m/Y H:i') : '') . ($qr['reasons'] ? '. Motivos: ' . $qr['reasons'] : '') . '. Corrija e reenvie ao N1.'" />
                                                @endif
                                            </div>
                                        </td>

                                        <td>
                                            @if (!$row['block'] && (!$row['completed'] || $row['reviewTracked']) && !($row['reviewTracked'] && $row['status'] === 30))
                                                <div class="ops-actions" role="group" aria-label="Ações da atividade" data-tour="{{ $onlyRi ? 'ri.acoes' : 'linha.acoes' }}">
                                                    <x-ri.row-actions :service="$service" :id="$row['id']" :ids="$rows->pluck('id')" :is-ri="$onlyRi" :can="!$row['completed'] && !$row['reviewTracked'] && !$row['quality']">
                                                    @php $qi = $row['qualityIssues'] ?? null; @endphp
                                                    <x-ops.act primary class="btn-primary" icon="ri-play-circle-line" label="Iniciar" wire:click.prevent="getAnalise({{ $row['id'] }}, {{ $row['noteId'] }})" />
                                                    {{-- Apontamentos do checklist do N1: só com item a responder ou resposta aguardando o N1 --}}
                                                    @if ($qi && ($qi['open'] > 0 || $qi['awaiting'] > 0))
                                                        <x-ops.act :class="$qi['open'] > 0 ? 'btn-danger' : 'btn-success'" icon="ri-list-check-2"
                                                            :label="$qi['open'] > 0 ? ($qi['open'] === 1 ? 'Ver 1 apontamento' : 'Ver ' . $qi['open'] . ' apontamentos') : 'Apontamentos · aguardando o N1'"
                                                            :badge="$qi['open'] > 0 ? $qi['open'] : null"
                                                            data-bs-toggle="modal" data-bs-target="#quality_issues_modal" wire:click="openQualityIssues({{ $row['id'] }})" />
                                                    @endif
                                                    @if (!$row['reviewTracked'] && !$row['quality'])
                                                        <x-ops.act class="btn-outline-secondary" icon="ri-exchange-fill" label="Transferir" wire:click.prevent="goTransferProd({{ $row['id'] }})" />
                                                    @endif
                                                    </x-ri.row-actions>
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                <x-ops.pager :paginator="$lists" :per-page="$perPage" />
            </section>
    @endif

    {{-- MODAIS --}}
    <div wire:ignore.self class="modal fade ops-modal" id="quality_closing_form" data-bs-backdrop="static" data-bs-keyboard="false" tabindex="-1" aria-labelledby="qualityClosingLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            <div class="modal-content h-100">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Qualidade</span>
                        <h5 class="modal-title" id="qualityClosingLabel">Atividade de qualidade</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    @livewire('services.desenho.forms.quality-closing', key('quality-closing-form'))
                </div>
            </div>
        </div>
    </div>

    {{-- Apontamentos do checklist do N1: o usuário lê e dá baixa item a item antes de reenviar --}}
    <div wire:ignore.self class="modal fade ops-modal" id="quality_issues_modal" tabindex="-1" aria-labelledby="qualityIssuesLabel" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Qualidade</span>
                        <h5 class="modal-title" id="qualityIssuesLabel">Apontamentos do checklist</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    @livewire('quality.designer-issues', key('quality-designer-issues'))
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade ops-modal" id="analise_form" data-bs-backdrop="static" data-bs-keyboard="false"
        tabindex="-1" aria-labelledby="analiseFormLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            <div class="modal-content h-100">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Encerramento</span>
                        <h5 class="modal-title" id="analiseFormLabel">{{ mb_strtoupper($service->service) }}</h5>
                    </div>
                </div>
                <div class="modal-body">
                    @livewire('services.desenho.forms.analise', ['modalContext' => 'finish'], key('desenho-form-finish'))
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade ops-modal" id="analise_review_form" data-bs-backdrop="static" data-bs-keyboard="false"
        tabindex="-1" aria-labelledby="reviewStaticBackdropLabel" aria-hidden="true">
        <div class="modal-dialog modal-fullscreen modal-dialog-scrollable">
            <div class="modal-content h-100">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Análise de projeto</span>
                        <h5 class="modal-title" id="reviewStaticBackdropLabel">{{ mb_strtoupper($service->service) }}</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    @livewire('services.desenho.forms.analise', ['modalContext' => 'review'], key('desenho-form-review'))
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-dash" data-bs-dismiss="modal">Fechar</button>
                    @if ($reviewCanFinish)
                        <button type="button" class="btn btn-primary btn-dash" id="go-finish-from-review-btn">
                            <i class="ri-arrow-right-line" aria-hidden="true"></i> Ir para encerramento
                        </button>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div wire:ignore.self class="modal fade ops-modal" id="pause_note" data-bs-backdrop="static" data-bs-keyboard="false"
        tabindex="-1" aria-labelledby="pauseNoteLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content h-100">
                <div class="modal-header">
                    <div>
                        <span class="modal-eyebrow">Pausar atividade</span>
                        <h5 class="modal-title" id="pauseNoteLabel">Parar {{ mb_strtoupper($service->service) }}</h5>
                    </div>
                    <button type="button" class="btn-close btn-close-white ms-auto" data-bs-dismiss="modal" aria-label="Fechar"></button>
                </div>
                <div class="modal-body">
                    @livewire('components.pausenote.pausenote')
                </div>
            </div>
        </div>
    </div>

    {{-- LIVEWIRE COMPONENTS --}}
    @livewire('components.transprod.transprod', key('Transfer_production'))
    @livewire('services.desenho.actions.responserinfo', key('responser_info_return'))
    @livewire('components.status.show-status', key('show_status_note'))

    <div wire:init="checkOpen"></div>

</div>


@push('script')
    <script>
        window.__skipAnaliseClean = false;

        window.addEventListener("hideModal2", function(e) {
            const myModal = new bootstrap.Modal(document.getElementById(e.detail.id))
            myModal.hide();
        })

        function bindAnaliseModalClean(modalId) {
            const modalEl = document.getElementById(modalId);
            if (!modalEl) return;
            modalEl.addEventListener('hidden.bs.modal', function() {
                if (window.__skipAnaliseClean) {
                    window.__skipAnaliseClean = false;
                    return;
                }

                Livewire.emitTo('services.desenho.forms.analise', 'analise_clean');
                cleanupModalArtifacts();
                clearProjectReviewQueryParams();
            });
        }

        function cleanupModalArtifacts() {
            const hasVisibleModal = !!document.querySelector('.modal.show');
            if (hasVisibleModal) return;

            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');
            document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
        }

        function clearProjectReviewQueryParams() {
            const params = new URLSearchParams(window.location.search);
            let changed = false;

            ['open_project_review', 'production', 'note', 'focus'].forEach(function(key) {
                if (params.has(key)) {
                    params.delete(key);
                    changed = true;
                }
            });

            if (!changed) return;

            const nextQuery = params.toString();
            const nextUrl = `${window.location.pathname}${nextQuery ? '?' + nextQuery : ''}${window.location.hash || ''}`;
            window.history.replaceState({}, document.title, nextUrl);
        }

        bindAnaliseModalClean('analise_form');
        bindAnaliseModalClean('analise_review_form');

        document.addEventListener('livewire:initialized', function() {
            // Reforço de retomada após refresh completo da página.
            setTimeout(function() {
                Livewire.emitTo('services.desenho.main', 'force_check_open');
            }, 350);

            const params = new URLSearchParams(window.location.search);
            const shouldOpenReview = params.get('open_project_review');
            const productionId = parseInt(params.get('production') || '', 10);
            const noteId = parseInt(params.get('note') || '', 10);

            if (shouldOpenReview && Number.isInteger(productionId) && productionId > 0) {
                const safeNoteId = Number.isInteger(noteId) && noteId > 0 ? noteId : 0;
                const openFromNotification = function() {
                    Livewire.emitTo('services.desenho.main', 'openProjectReviewFromNotification', productionId, safeNoteId);
                };

                openFromNotification();
                setTimeout(openFromNotification, 350);
            }

            clearProjectReviewQueryParams();
        });

        window.addEventListener('openProjectReviewModalFromServer', function(e) {
            const payload = e.detail?.payload;
            if (!payload || !payload.productionId) return;

            const openReviewModal = function() {
                Livewire.emitTo('services.desenho.forms.analise', 'open_analise_draw', payload);
                const modalEl = document.getElementById('analise_review_form');
                if (!modalEl) return;
                const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
                modal.show();
            };

            openReviewModal();
            setTimeout(openReviewModal, 250);
            setTimeout(openReviewModal, 700);
        });

        document.addEventListener('click', function(e) {
            const trigger = e.target.closest('#go-finish-from-review-btn');
            if (!trigger) return;

            const reviewModalEl = document.getElementById('analise_review_form');
            const finishModalEl = document.getElementById('analise_form');
            if (!reviewModalEl || !finishModalEl) return;

            // Fecha o modal atual e reabre no modo de encerramento.
            window.__skipAnaliseClean = true;

            const onHidden = function() {
                reviewModalEl.removeEventListener('hidden.bs.modal', onHidden);

                Livewire.emitTo('services.desenho.forms.analise', 'goToFinishFlow');

                setTimeout(function() {
                    const reopen = bootstrap.Modal.getOrCreateInstance(finishModalEl);
                    reopen.show();
                }, 180);
            };

            reviewModalEl.addEventListener('hidden.bs.modal', onHidden);
            const modal = bootstrap.Modal.getOrCreateInstance(reviewModalEl);
            modal.hide();
        });

        window.addEventListener('hideModal', function() {
            cleanupModalArtifacts();
            clearProjectReviewQueryParams();
        });
    </script>
@endpush
