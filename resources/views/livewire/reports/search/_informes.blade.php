        @php
            $workForms = $lists->WorkFormsAny ?? collect();

            // Só apresentação: a classe bootstrap vinda do model/resolver vira o tom do selo (mesmo sentido).
            $infTone = static function (?string $class): string {
                $class = (string) $class;

                return match (true) {
                    str_contains($class, 'danger')                               => 'red',
                    str_contains($class, 'warning')                              => 'amber',
                    str_contains($class, 'success')                              => 'green',
                    str_contains($class, 'info'), str_contains($class, 'primary') => 'blue',
                    str_contains($class, 'dark')                                 => 'teal',
                    default                                                      => 'muted',
                };
            };
        @endphp

        {{-- INFORMES DE OBRA (Parciais, Ramal, Work) --}}
        @if ($workForms->isNotEmpty() || $lists->RamalForm || $lists->Partials->isNotEmpty())
            <div class="rs-stack mt-3">
                {{-- Parciais --}}
                @if ($lists->Partials->count())
                    <section class="mp-panel">
                        <div class="mp-panel-head">
                            <div>
                                <h3 class="mp-panel-title">Informes parciais</h3>
                                <div class="mp-panel-sub">Entregas parciais da obra. Use o botão da linha (ou duplo clique) para abrir o informe.</div>
                            </div>
                            <span class="mp-pill">{{ $lists->Partials->count() }}</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table rs-inf-table">
                                <colgroup>
                                    <col class="col-pct-8">
                                    <col class="col-pct-10">
                                    <col class="col-pct-14">
                                    <col class="col-pct-14">
                                    <col class="col-pct-9">
                                    <col class="col-pct-9">
                                    <col class="col-pct-9">
                                    <col class="col-pct-9">
                                    <col class="col-pct-12">
                                    <col class="col-pct-6">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>Informe</th>
                                        <th>Ordens</th>
                                        <th>Empresa</th>
                                        <th>Responsável</th>
                                        <th>Entregue em</th>
                                        <th>Aprovação</th>
                                        <th>Fiscalização</th>
                                        <th>Pagamento</th>
                                        <th>Status atual</th>
                                        <th class="text-end">Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($lists->Partials as $partial)
                                        <tr wire:key="partial-{{ $partial->id }}"
                                            wire:dblclick="$emitTo('partner.show.show-partial-info','show_form',{{ $partial->id }})">
                                            <td>
                                                <div class="rs-inf-kind">
                                                    <x-ops.badge tone="amber" label="PARCIAL" sm />
                                                    <span class="rs-inf-id">#{{ $partial->id }}</span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="rs-inf-orders">
                                                    @foreach ($partial->Orders as $o)
                                                        <span>{{ $o->ordem }}</span>
                                                    @endforeach
                                                </div>
                                            </td>
                                            <td>{{ $partial->Company->name }}</td>
                                            <td>{{ $partial->responsible ?? 'Desconhecido' }}</td>
                                            {{-- Linha do tempo do informe: cada data só aparece se a etapa aconteceu (aprovado, fiscalizado, pago). --}}
                                            <td><x-ops.date :date="$partial->created_at" :time="true" hint="Entrega do informe pelo parceiro" /></td>
                                            <td><x-ops.date :date="$partial->allow ? $partial->decision_at : null" :time="true" hint="Aprovação pelo engenheiro" /></td>
                                            <td><x-ops.date :date="$partial->supervision ? $partial->supervision_at : null" :time="true" hint="Fiscalização" /></td>
                                            <td><x-ops.date :date="$partial->payment ? $partial->payment_at : null" :time="true" hint="Pagamento" /></td>
                                            <td>
                                                @if ($partial->deny)
                                                    <x-ops.badge tone="red" label="REJEITADO" icon="ri-close-circle-line" sm />
                                                @elseif($partial->allow && !$partial->supervision)
                                                    <x-ops.badge tone="amber" label="EM FISCALIZAÇÃO" icon="ri-search-eye-line" sm />
                                                @elseif($partial->allow && $partial->supervision && !$partial->payment)
                                                    <x-ops.badge tone="amber" label="EM MEDIÇÃO" icon="ri-ruler-line" sm />
                                                @elseif($partial->allow && $partial->complete)
                                                    <x-ops.badge tone="green" label="PAGO" icon="ri-checkbox-circle-line" sm />
                                                @else
                                                    <x-ops.badge tone="muted" label="DESCONHECIDO" sm />
                                                @endif
                                            </td>
                                            <td class="text-end">
                                                <button type="button" class="btn btn-outline-secondary btn-sm" title="Abrir informe parcial"
                                                    wire:click.prevent="$emitTo('partner.show.show-partial-info','show_form',{{ $partial->id }})">
                                                    <i class="ri-eye-line" aria-hidden="true"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif

                {{-- RAMAL --}}
                @if ($lists->RamalForm)
                    @php
                        $ramalReturns   = $lists->RamalForm?->ReturnRamal;
                        $ramalEquipment = $lists->RamalForm?->BtzeroEquipment?->count();
                    @endphp
                    <section class="mp-panel">
                        <div class="mp-panel-head">
                            <div>
                                <h3 class="mp-panel-title">Informe de ramal (SMC)</h3>
                                <div class="mp-panel-sub">Informe do ramal enviado pela empresa. Use o botão da linha (ou duplo clique) para comparar.</div>
                            </div>
                            <x-ops.badge tone="green" label="SMC" sm />
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table rs-inf-table">
                                <colgroup>
                                    <col class="col-pct-10">
                                    <col class="col-pct-15">
                                    <col class="col-pct-8">
                                    <col class="col-pct-15">
                                    <col class="col-pct-12">
                                    <col class="col-pct-8">
                                    <col class="col-pct-12">
                                    <col class="col-pct-12">
                                    <col class="col-pct-8">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>Ordens</th>
                                        <th>Empresa</th>
                                        <th>Equipamentos</th>
                                        <th>Responsável</th>
                                        <th>Enviado em</th>
                                        <th>Rejeições</th>
                                        <th>Última devolução</th>
                                        <th>Status atual</th>
                                        <th class="text-end">Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr wire:key="ramal-{{ $lists->RamalForm?->id }}"
                                        wire:dblclick="$emitTo('btzero.view.compare-form','showCompareForm',{{ $lists->id }})">
                                        <td>
                                            <div class="rs-inf-orders">
                                                @foreach ($lists->RamalForm?->Orders as $o)
                                                    <span>{{ $o->ordem }}</span>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td>{{ $lists->RamalForm?->Company->name }}</td>
                                        <td>
                                            @if ($ramalEquipment)
                                                <x-ops.badge tone="teal" :label="$ramalEquipment" icon="ri-tools-line" sm />
                                            @else
                                                <span class="ops-empty">—</span>
                                            @endif
                                        </td>
                                        <td>{{ $lists->RamalForm?->User->name ?? 'Desconhecido' }}</td>
                                        <td><x-ops.date :date="$lists->RamalForm?->created_at" /></td>
                                        <td>
                                            @if ($ramalReturns?->count())
                                                <button type="button" class="btn btn-link p-0 border-0 rs-click" title="Ver motivos das rejeições"
                                                    wire:click.prevent="$emitTo('components.workform.view-reason-return', 'workReturnViews', {{ $lists->id }})">
                                                    <x-ops.badge tone="amber" :label="$ramalReturns->count()" icon="ri-arrow-go-back-line" sm />
                                                </button>
                                            @else
                                                <span class="ops-empty">—</span>
                                            @endif
                                        </td>
                                        <td><x-ops.date :date="$ramalReturns?->last()?->created_at" /></td>
                                        <td>
                                            @if ($lists->RamalForm?->rejected)
                                                <x-ops.badge tone="amber" label="Informe em Revisão" icon="ri-edit-line" sm />
                                            @else
                                                <x-ops.badge tone="blue" label="Normal" sm />
                                            @endif
                                        </td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-outline-secondary btn-sm" title="Comparar informe de ramal"
                                                wire:click.prevent="$emitTo('btzero.view.compare-form','showCompareForm',{{ $lists->id }})">
                                                <i class="ri-eye-line" aria-hidden="true"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif

                {{-- WORK FORMS --}}
                @if ($workForms->isNotEmpty())
                    <section class="mp-panel">
                        <div class="mp-panel-head">
                            <div>
                                <h3 class="mp-panel-title">Informes finais de obra</h3>
                                <div class="mp-panel-sub">Informe final, ADS e aceite do usuário. Use o botão da linha (ou duplo clique) para abrir o informe.</div>
                            </div>
                            <span class="mp-pill">{{ $workForms->count() }}</span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0 mp-table rs-inf-table rs-inf-table--wide">
                                <colgroup>
                                    <col class="col-pct-7">
                                    <col class="col-pct-6">
                                    <col class="col-pct-8">
                                    <col class="col-pct-5">
                                    <col class="col-pct-5">
                                    <col class="col-pct-7">
                                    <col class="col-pct-8">
                                    <col class="col-pct-6">
                                    <col class="col-pct-6">
                                    <col class="col-pct-5">
                                    <col class="col-pct-6">
                                    <col class="col-pct-10">
                                    <col class="col-pct-7">
                                    <col class="col-pct-7">
                                    <col class="col-pct-6">
                                    <col class="col-pct-5">
                                </colgroup>
                                <thead>
                                    <tr>
                                        <th>Informe</th>
                                        <th>Ordens</th>
                                        <th>Empresa</th>
                                        <th>Equip.</th>
                                        <th>Alteração</th>
                                        <th>Equipe WPA</th>
                                        <th>Responsável</th>
                                        <th>Conclusão informada</th>
                                        <th>Primeira entrega</th>
                                        <th>Rejeições</th>
                                        <th>Última devolução</th>
                                        <th>Status atual</th>
                                        <th>ADS</th>
                                        <th>Aceite do usuário</th>
                                        <th>Entregue em</th>
                                        <th class="text-end">Ações</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($workForms as $workForm)
                                        @php
                                            $workFormCanceled = (bool) $workForm->canceled;
                                            $workStatus       = app(\App\Services\WorkReports\WorkReportStatusResolver::class)->resolve($workForm);
                                            $workAds          = $workForm->Adsform;
                                            $workEquipment    = $workForm->Equipment->count();
                                            $workReturns      = $workForm->Returnwork;
                                        @endphp
                                        <tr wire:key="work-{{ $workForm->id }}"
                                            @unless($workFormCanceled)
                                                wire:dblclick="$emitTo('partner.show.show-work-form','show_form',{{ $workForm->id }})"
                                            @endunless
                                            class="{{ $workFormCanceled ? 'rs-workform-canceled-row' : '' }}">
                                            <td>
                                                <div class="rs-inf-kind">
                                                    <x-ops.badge :tone="$workFormCanceled ? 'red' : 'blue'" label="FINAL" sm />
                                                    @foreach ($workForm->finalScopeBadges() as $scopeBadge)
                                                        <x-ops.badge :tone="$infTone($scopeBadge['class'])" :label="$scopeBadge['label']" sm />
                                                    @endforeach
                                                    <span class="rs-inf-id">#{{ $workForm->id }}</span>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="rs-inf-orders">
                                                    @foreach ($workForm->Orders as $o)
                                                        <span>{{ $o->ordem }}</span>
                                                    @endforeach
                                                </div>
                                            </td>
                                            <td>{{ $workForm->Company->name ?? '—' }}</td>
                                            <td>
                                                @if ($workEquipment)
                                                    <x-ops.badge tone="teal" :label="$workEquipment" icon="ri-tools-line" sm />
                                                @else
                                                    <span class="ops-empty">—</span>
                                                @endif
                                            </td>
                                            <td>
                                                <x-ops.badge :tone="$workForm->changes ? 'amber' : 'muted'" :label="$workForm->changes ? 'SIM' : 'NÃO'" sm />
                                            </td>
                                            <td>{{ $workForm->team ?? 'Desconhecido' }}</td>
                                            <td>{{ $workForm->responsible ?? 'Desconhecido' }}</td>
                                            <td><x-ops.date :date="$workForm->date" /></td>
                                            <td><x-ops.date :date="$workForm->created_at" /></td>
                                            <td>
                                                @if ($workReturns->count())
                                                    <button type="button" class="btn btn-link p-0 border-0 rs-click" title="Ver motivos das rejeições"
                                                        wire:click.prevent="$emitTo('components.workform.view-reason-return', 'workReturnViews', {{ $workForm->id }})">
                                                        <x-ops.badge tone="amber" :label="$workReturns->count()" icon="ri-arrow-go-back-line" sm />
                                                    </button>
                                                @else
                                                    <span class="ops-empty">—</span>
                                                @endif
                                            </td>
                                            <td><x-ops.date :date="$workReturns?->last()?->created_at" /></td>
                                            <td>
                                                <div class="rs-inf-stack">
                                                    @if ($workFormCanceled)
                                                        <x-ops.badge tone="red" label="Cancelado Sistemicamente" icon="ri-forbid-line" sm />
                                                        @if ($workForm->canceled_at)
                                                            <span class="rs-inf-note">em <x-ops.date :date="$workForm->canceled_at" :time="true" /></span>
                                                        @endif
                                                    @else
                                                        @if ($workForm->rejected)
                                                            <x-ops.badge tone="amber" label="Informe em Revisão" icon="ri-edit-line" sm />
                                                        @endif
                                                        <x-ops.badge :tone="$infTone($workStatus['class'] ?? '')" :label="$workStatus['label']" sm />
                                                    @endif
                                                </div>
                                            </td>
                                            <td>
                                                @if ($workAds)
                                                    @if ($workAds->tacit)
                                                        <div class="rs-inf-stack">
                                                            <x-ops.badge tone="teal" label="ADS TÁCITA" sm />
                                                            <x-ops.badge :tone="$workAds->tacit_delivered_at ? 'green' : 'red'" :label="$workAds->tacit_delivered_at ? 'ENTREGUE' : 'NÃO ENTREGUE'" sm />
                                                        </div>
                                                    @else
                                                        <x-ops.badge tone="green" label="ADS NORMAL" sm />
                                                    @endif
                                                @else
                                                    <x-ops.badge tone="muted" label="SEM ADS" sm />
                                                @endif
                                            </td>
                                            <td>
                                                @if ($workForm->acceptance_accepted)
                                                    <div class="rs-inf-stack">
                                                        <x-ops.badge tone="green" label="ACEITO" icon="ri-check-line" sm />
                                                        <button type="button" class="btn btn-outline-secondary btn-sm" title="Ver aceite"
                                                            wire:click.prevent="$emitTo('components.workform.acceptance-info', 'openAcceptanceInfo', {{ $workForm->id }})">
                                                            <i class="ri-file-search-line" aria-hidden="true"></i> Ver aceite
                                                        </button>
                                                    </div>
                                                @elseif($workForm->acceptance_name || $workForm->acceptance_at || $workForm->acceptance_meta)
                                                    <div class="rs-inf-stack">
                                                        <x-ops.badge tone="amber" label="PENDENTE" icon="ri-time-line" sm />
                                                        <button type="button" class="btn btn-outline-secondary btn-sm" title="Ver aceite"
                                                            wire:click.prevent="$emitTo('components.workform.acceptance-info', 'openAcceptanceInfo', {{ $workForm->id }})">
                                                            <i class="ri-file-search-line" aria-hidden="true"></i> Ver aceite
                                                        </button>
                                                    </div>
                                                @else
                                                    <x-ops.badge tone="muted" label="SEM ACEITE" sm />
                                                @endif
                                            </td>
                                            <td><x-ops.date :date="$workForm->informed_at" /></td>
                                            <td class="text-end">
                                                @unless ($workFormCanceled)
                                                    <button type="button" class="btn btn-outline-secondary btn-sm" title="Abrir informe final"
                                                        wire:click.prevent="$emitTo('partner.show.show-work-form','show_form',{{ $workForm->id }})">
                                                        <i class="ri-eye-line" aria-hidden="true"></i>
                                                    </button>
                                                @endunless
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </section>
                @endif
            </div>
        @else
            <section class="mp-panel mt-3">
                <x-closure.empty-state icon="ri-file-list-3-line" title="Sem informe de obra" text="Esta nota ainda não tem informes parciais, de ramal ou finais." />
            </section>
        @endif
