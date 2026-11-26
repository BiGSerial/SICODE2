@extends('layouts.padrao')
@section('breadcrumb')<ol class="breadcrumb"><li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li><li class="breadcrumb-item">Qualidade</li><li class="breadcrumb-item"><a href="{{ route('quality.process',$process) }}">Nota {{ $process->Note?->note }}</a></li><li class="breadcrumb-item active">Checklist</li></ol>@endsection
@section('menu') @include('quality._menu') @endsection
@section('content')
@include('quality._styles')
@php
    $labels = [
        'PENDING'   => ['A conferir', 'secondary'],
        'OK'        => ['Conforme', 'success'],
        'NA'        => ['Não se aplica', 'dark'],
        'ISSUE'     => ['Apontamento', 'danger'],
        'RESOLVED'  => ['Respondido', 'warning'],
        'VALIDATED' => ['Validado', 'success'],
    ];
    $onlyIssues = $returnOnly || $canResolve;
    $entries    = ($onlyIssues ? $run->Entries->whereIn('status', ['ISSUE', 'RESOLVED', 'VALIDATED']) : $run->Entries)->sortBy('sort_order');
    $counts     = $entries->countBy('status');
    $n1Mode     = $canEdit && !$returnOnly;
    $checked    = $entries->count() - ($counts['PENDING'] ?? 0);
    $percent    = $entries->count() ? round($checked / $entries->count() * 100) : 0;
    $openCount  = ($counts['ISSUE'] ?? 0) + ($counts['RESOLVED'] ?? 0);
    $mode       = $n1Mode ? 'Conferência do N1' : ($canResolve ? 'Apontamentos para você responder' : 'Consulta');
@endphp
<div class="closure-dash qc">
    <div class="qc-hero mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="kicker">Checklist de qualidade · rodada {{ $run->round_number }}</div>
                <h1>Nota {{ $process->Note?->note }}</h1>
                <span class="mode"><i class="ri-user-star-line"></i> {{ $mode }}</span>
            </div>
            <div class="qc-stat">
                @if ($onlyIssues)
                    <div><b>{{ $openCount }}</b><small>a responder</small></div>
                    <div><b>{{ $entries->count() }}</b><small>apontamentos</small></div>
                @else
                    <div><b><span id="qc-checked">{{ $checked }}</span>/{{ $entries->count() }}</b><small>conferidos</small></div>
                    <div><b>{{ $counts['ISSUE'] ?? 0 }}</b><small>apontados</small></div>
                @endif
            </div>
        </div>
        <div class="qc-progress"><span id="qc-progress" style="width:{{ $percent }}%"></span></div>
    </div>

    @include('quality._feedback')

    @if ($returnOnly)
        <div class="qc-note info mb-3 justify-content-between flex-wrap">
            <div class="d-flex gap-2"><i class="ri-information-line"></i><div><b>Retorno para reanálise.</b> Exibindo somente os apontamentos enviados ao usuário.</div></div>
            <a href="{{ route('quality.process.checklist', [$process, 'new' => 1]) }}" class="btn btn-outline-primary btn-sm"><i class="ri-add-line"></i> Adicionar novos apontamentos</a>
        </div>
    @elseif ($canResolve)
        <div class="qc-note info mb-3">
            <i class="ri-list-check-2"></i>
            <div><b>Estes são os apontamentos que competem a você.</b> Leia a observação, responda como foi tratado e marque como respondido. Você também pode fazer isso direto no formulário da atividade.</div>
        </div>
    @endif

    <div class="qc-toolbar mb-3">
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <input id="checklist-search" class="form-control form-control-sm flex-grow-1" style="min-width:220px" placeholder="Buscar por item, código ou assunto">
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="qc-pill checklist-filter active" data-filter="ALL">Todos <b>{{ $entries->count() }}</b></button>
                <button type="button" class="qc-pill checklist-filter" data-filter="ISSUE">{{ $canResolve ? 'A responder' : 'Apontados' }} <b>{{ $counts['ISSUE'] ?? 0 }}</b></button>
                @if (($counts['RESOLVED'] ?? 0) > 0 || $onlyIssues)
                    <button type="button" class="qc-pill checklist-filter" data-filter="RESOLVED" title="Itens em que o usuário já registrou o retorno">Respondidos <b>{{ $counts['RESOLVED'] ?? 0 }}</b></button>
                @endif
                @unless ($onlyIssues)
                    <button type="button" class="qc-pill checklist-filter" data-filter="PENDING">A conferir <b>{{ $counts['PENDING'] ?? 0 }}</b></button>
                @endunless
            </div>
            <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="Seções">
                <button type="button" class="btn btn-outline-secondary" data-qc-sections="open" title="Abrir todas as seções"><i class="ri-expand-up-down-line"></i> Expandir todos</button>
                <button type="button" class="btn btn-outline-secondary" data-qc-sections="close" title="Fechar todas as seções"><i class="ri-contract-up-down-line"></i> Recolher todos</button>
            </div>
            @if ($n1Mode)
                <button type="submit" form="checklist-form" class="btn btn-primary btn-sm"><i class="ri-save-line"></i> Salvar</button>
            @endif
        </div>
    </div>

    @if ($n1Mode)
        <form method="post" id="checklist-form" action="{{ route('quality.process.checklist.save', [$process, $run]) }}">@csrf @method('PUT')
    @endif

    <div class="d-flex flex-column gap-3">
    @forelse ($entries->groupBy('section_name') as $section => $sectionEntries)
        @php $sid = 'section-' . \Illuminate\Support\Str::slug($section); @endphp
        <details class="qc-section">
            <summary>
                <span class="d-flex align-items-center gap-2">
                    <i class="ri-arrow-right-s-line qc-chevron fs-5"></i>
                    <span class="title">{{ $section }}</span>
                    @php
                        $secTotal = $sectionEntries->count();
                        $secDone  = $sectionEntries->where('status', '!=', 'PENDING')->count();
                    @endphp
                    @unless ($onlyIssues)
                        <span class="qc-sec-progress" data-qc-sec-progress title="Itens conferidos nesta seção">
                            <span class="qc-sec-bar"><span data-qc-sec-bar style="--pct: {{ $secTotal ? round($secDone / $secTotal * 100) : 0 }}"></span></span>
                            <b data-qc-sec-done>{{ $secDone }}</b>/{{ $secTotal }}
                        </span>
                    @endunless
                    <span class="qc-count">{{ $sectionEntries->count() }} itens · <span class="text-danger">{{ $sectionEntries->where('status', 'ISSUE')->count() }} {{ $canResolve ? 'a responder' : 'apontados' }}</span>@if ($sectionEntries->where('status', 'RESOLVED')->count()) · <span class="text-warning-emphasis">{{ $sectionEntries->where('status', 'RESOLVED')->count() }} respondidos</span>@endif</span>
                </span>
                @if ($n1Mode)
                    <span class="qc-bulk-bar" onclick="event.preventDefault();event.stopPropagation();">
                        Aplicar a todos:
                        <button type="button" class="btn btn-outline-success btn-sm qc-bulk" data-section="{{ $sid }}" data-value="OK">Conforme</button>
                        <button type="button" class="btn btn-outline-dark btn-sm qc-bulk" data-section="{{ $sid }}" data-value="NA">Não se aplica</button>
                    </span>
                @endif
            </summary>
            <div id="{{ $sid }}">
                @foreach ($sectionEntries as $entry)
                    @php
                        [$label, $tone] = $labels[$entry->status] ?? $labels['PENDING'];
                        $severity = $showQaSeverity ? $entry->severity_qa : $entry->severity;
                    @endphp
                    <div class="qc-item checklist-entry {{ $canEdit && $entry->status === 'RESOLVED' ? 'is-awaiting' : '' }} {{ $n1Mode ? 'is-compact' : '' }}" data-status="{{ $entry->status }}" data-entry="{{ $entry->id }}" data-search="{{ mb_strtolower($entry->code . ' ' . $entry->question . ' ' . $section) }}">
                        <div class="qc-code">{{ $entry->code }}</div>
                        <div class="qc-main">
                            <div class="qc-q">{{ $entry->question }}</div>
                            <div class="qc-meta">
                                <span class="badge text-bg-{{ $severity === 'Grave' ? 'danger' : 'warning' }}">{{ $severity }}</span>
                                <span class="badge text-bg-{{ $tone }} status-label">{{ $label }}</span>
                            </div>

                            @if (($entry->observation && !$n1Mode) || $entry->resolution)
                                <div class="qc-msgs">
                                    @if ($entry->observation && !$n1Mode)
                                        <div class="qc-msg n1"><i class="ri-error-warning-line"></i><div><span class="who">Apontamento do N1</span>{{ $entry->observation }}</div></div>
                                    @endif
                                    @if ($entry->resolution)
                                        <div class="qc-msg user">
                                            <i class="ri-reply-line"></i>
                                            <div>
                                                <span class="who">Retorno do usuário{{ $entry->ResolvedBy ? ' · ' . $entry->ResolvedBy->name : '' }}{{ $entry->resolved_at ? ' · ' . $entry->resolved_at->format('d/m/Y H:i') : '' }}</span>
                                                {{ $entry->resolution }}
                                                <div class="qc-msg-state">
                                                    @if ($entry->status === 'VALIDATED')
                                                        <span class="badge text-bg-success"><i class="ri-check-double-line"></i> Aceito pelo N1</span>
                                                    @elseif ($entry->status === 'RESOLVED')
                                                        <span class="badge text-bg-warning"><i class="ri-time-line"></i> Aguardando validação do N1</span>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            @endif

                            @if ($n1Mode)
                                <div id="obs-{{ $entry->id }}" class="qc-obs {{ in_array($entry->status, ['ISSUE', 'RESOLVED']) ? '' : 'd-none' }}">
                                    <label class="qc-reply-label" for="obs-input-{{ $entry->id }}"><i class="ri-error-warning-line"></i> O que precisa ser corrigido</label>
                                    <textarea id="obs-input-{{ $entry->id }}" class="form-control" rows="2" name="entries[{{ $entry->id }}][observation]" maxlength="3000" placeholder="Descreva objetivamente o problema e onde ele está (folha, trecho, poste).">{{ $entry->observation }}</textarea>
                                </div>
                            @elseif ($canResolve && $entry->status === 'ISSUE')
                                <form class="qc-reply" method="post" action="{{ route('quality.process.checklist.resolve', [$process, $entry]) }}">@csrf
                                    <label class="qc-reply-label" for="reply-{{ $entry->id }}"><i class="ri-edit-2-line"></i> Seu retorno sobre este apontamento</label>
                                    <textarea id="reply-{{ $entry->id }}" required name="resolution" maxlength="3000" rows="2" class="form-control" placeholder="Descreva o que foi corrigido (ex.: medidas do vão A-B ajustadas no croqui, folha 2)."></textarea>
                                    <div class="qc-reply-foot">
                                        <span class="small text-muted">O N1 lê este retorno e aceita ou devolve o item.</span>
                                        <button class="btn btn-success btn-sm"><i class="ri-checkbox-circle-line"></i> Marcar como respondido</button>
                                    </div>
                                </form>
                            @endif
                        </div>

                        <div class="qc-side">
                            @if ($canEdit && $entry->status === 'RESOLVED')
                                <span class="qc-side-note"><i class="ri-reply-line"></i> Retorno recebido: valide</span>
                                <button type="submit" form="validate-{{ $entry->id }}-1" class="btn btn-success qc-decide"><i class="ri-check-line"></i> Aceitar</button>
                                <button type="submit" form="validate-{{ $entry->id }}-0" class="btn btn-outline-danger qc-decide" title="Devolve o item ao usuário como apontamento aberto"><i class="ri-close-line"></i> Rejeitar</button>
                            @elseif ($n1Mode)
                                <div class="qc-seg" role="group" aria-label="Resultado do item {{ $entry->code }}">
                                    @foreach (['OK' => ['Conforme', 'ri-checkbox-circle-line'], 'ISSUE' => ['Apontar', 'ri-error-warning-line'], 'NA' => ['Não se aplica', 'ri-subtract-line']] as $value => [$choice, $icon])
                                        <button type="button" class="qc-choice {{ ($entry->status === $value) ? 'active' : '' }}" data-value="{{ $value }}" data-entry="{{ $entry->id }}" aria-pressed="{{ $entry->status === $value ? 'true' : 'false' }}"><i class="{{ $icon }}"></i> {{ $choice }}</button>
                                    @endforeach
                                </div>
                                <select class="d-none checklist-status" name="entries[{{ $entry->id }}][status]" id="status-{{ $entry->id }}">
                                    <option value="PENDING" @selected($entry->status === 'PENDING')>Pendente</option>
                                    <option value="OK" @selected($entry->status === 'OK')>Conforme</option>
                                    <option value="NA" @selected($entry->status === 'NA')>Não se aplica</option>
                                    <option value="ISSUE" @selected($entry->status === 'ISSUE')>Apontamento</option>
                                </select>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </details>
    @empty
        <div class="qc-section"><div class="qc-empty"><i class="ri-checkbox-circle-line fs-2 d-block"></i>Nenhum apontamento para exibir.</div></div>
    @endforelse
    </div>


    @if ($canEdit)
        {{-- Devolver ao usuário sem sair do checklist: salva o que foi marcado e registra a rejeição (motivos obrigatórios) --}}
        <section class="qc-return mt-3" id="qc-return">
            <div class="qc-return-head">
                <div>
                    <h2 class="qc-return-title"><i class="ri-arrow-go-back-line"></i> Devolver ao usuário</h2>
                    <div class="qc-return-sub">Salva o checklist e devolve a obra ao usuário com os apontamentos marcados. Informe ao menos um motivo (categoria e, quando houver, subcategoria).</div>
                </div>
                <span class="badge text-bg-danger" title="Itens apontados neste checklist">{{ $counts['ISSUE'] ?? 0 }} apontado(s)</span>
            </div>
            @unless ($n1Mode)
                <form method="post" id="qc-return-form" action="{{ route('quality.process.checklist.return', [$process, $run]) }}">@csrf
            @endunless
            <div id="qc-reasons" data-quality-reasons @if ($n1Mode) data-optional="1" @endif data-categories='@json($reasonOptions)'></div>
            <button type="button" class="btn btn-outline-secondary btn-sm mb-2" data-quality-add-reason="qc-reasons"><i class="ri-add-line"></i> Adicionar outro motivo</button>
            <label class="form-label small fw-bold mb-1" for="qc-return-obs">Observação geral ao usuário (opcional)</label>
            <textarea id="qc-return-obs" name="observation" rows="2" maxlength="5000" class="form-control form-control-sm mb-2" placeholder="Orientação geral para a próxima rodada."></textarea>
            <div class="d-flex justify-content-end">
                <button class="btn btn-danger btn-dash" {!! $n1Mode ? 'formaction="' . route('quality.process.checklist.return', [$process, $run]) . '"' : '' !!}
                    data-confirm="Salvar o checklist e devolver a obra ao usuário?"><i class="ri-arrow-go-back-line"></i> Salvar e devolver ao usuário</button>
            </div>
            @unless ($n1Mode)
                </form>
            @endunless
        </section>
    @endif
    @if ($n1Mode)
        <div class="qc-footer">
            <a href="{{ route('quality.process', $process) }}" class="btn btn-outline-secondary">Voltar</a>
            <button class="btn btn-primary btn-dash"><i class="ri-save-line"></i> Salvar checklist</button>
        </div>
        </form>
    @else
        <div class="qc-footer"><a href="{{ route('quality.process', $process) }}" class="btn btn-outline-secondary">Voltar à Nota</a></div>
    @endif
</div>
@if ($canEdit)
    @foreach ($entries->where('status', 'RESOLVED') as $resolved)
        @foreach ([1, 0] as $accepted)
            <form id="validate-{{ $resolved->id }}-{{ $accepted }}" method="post" action="{{ route('quality.process.checklist.validate', [$process, $resolved]) }}" class="d-none">@csrf<input type="hidden" name="accepted" value="{{ $accepted }}"></form>
        @endforeach
    @endforeach
@endif
@endsection
