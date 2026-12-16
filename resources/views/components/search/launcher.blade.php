{{-- Busca de telas (docs/BUSCA_DE_TELAS.md): a lupa do topo e a janela do Ctrl+K. Os resultados vêm de screens.index quando a janela abre. --}}
@auth
    @php
        $route   = (string) request()->route()?->getName();
        $service = request()->route('service');
        $service = $service instanceof \App\Models\Service ? $service->uuid : $service;
    @endphp
    <li class="nav-item">
        <button type="button" class="screen-search-open" data-screen-search-open data-tour="busca.abrir" data-url="{{ route('screens.index') }}" data-token="{{ csrf_token() }}"
            data-route="{{ $route }}" data-service="{{ is_string($service) ? $service : '' }}" data-role="{{ match (true) { str_starts_with($route, 'dispatch.') => 'dispatch', str_starts_with($route, 'services.'), str_starts_with($route, 'construction.') => 'service', default => '' } }}"
            title="Buscar telas (Ctrl+K)" aria-label="Buscar telas" aria-keyshortcuts="Control+K"><i class="ri-search-line" aria-hidden="true"></i><kbd>Ctrl K</kbd></button>

        <dialog class="screen-search ops-modal" data-screen-search aria-label="Buscar telas">
            <div class="modal-content screen-search-box">
                <div class="modal-header screen-search-head">
                    <div class="screen-search-title">
                        <h5 class="modal-title"><span class="modal-eyebrow">Ir para</span> Busca de telas</h5>
                        <button type="button" class="btn-close btn-close-white" data-screen-search-close aria-label="Fechar"></button>
                    </div>
                    <div class="screen-search-field">
                        <i class="ri-search-line" aria-hidden="true"></i>
                        <input type="text" class="screen-search-input" data-screen-search-input role="combobox" aria-expanded="true" aria-autocomplete="list" aria-controls="screen-search-list"
                            aria-label="O que você procura?" placeholder="O que você procura? Ex.: lista de ADS, transferir obra" autocomplete="off" spellcheck="false" maxlength="120">
                    </div>
                </div>
                <div class="screen-search-list" id="screen-search-list" data-screen-search-list role="listbox" aria-label="Resultados"></div>
                <p class="screen-search-status" data-screen-search-status role="status"></p>
                <div class="modal-footer screen-search-foot"><span><kbd>↑</kbd> <kbd>↓</kbd> escolher</span><span><kbd>Enter</kbd> abrir</span><span><kbd>Esc</kbd> fechar</span></div>
            </div>
        </dialog>
    </li>
@endauth
