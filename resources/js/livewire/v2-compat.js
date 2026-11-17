// Compatibilidade da API JS do Livewire 2 no Livewire 3 (upgrade: docs/upgrade/LARAVEL13_LIVEWIRE4.md, Fase 1).
//
// O SICODE tem ~255 Livewire.emit/emitTo, 36 Livewire.hook com nomes do v2 e 3 window.livewire espalhados por
// resources/js e pelas views. Este módulo é importado PRIMEIRO no app.js: os módulos do Vite rodam antes do
// DOMContentLoaded, que é quando o v3 dá Livewire.start(); então tudo aqui já vale para a primeira renderização.
// Código novo usa a API do v3 direto (Livewire.dispatch, hooks 'commit'/'morph.*'). Sai na Fase 4.

const Livewire = window.Livewire;

if (Livewire && !Livewire.__sicodeV2Compat) {
    Livewire.__sicodeV2Compat = true;

    // v2: window.livewire (minúsculo).
    window.livewire = Livewire;

    // v2: Livewire.emit('evento', a, b) chegava no listener PHP como metodo(a, b). No v3 o listener faz
    // metodo(...$params) com o detail do evento; mandar os parâmetros como LISTA mantém a ordem posicional.
    Livewire.emit = (name, ...params) => Livewire.dispatch(name, params);
    Livewire.emitTo = (component, name, ...params) => Livewire.dispatchTo(component, name, params);
    Livewire.emitSelf = Livewire.emit;
    Livewire.emitUp = Livewire.emit;

    // v2: Livewire.on('evento', (a, b) => ...) recebia os parâmetros espalhados. No v3 o callback recebe o detail.
    // Lista vira argumentos posicionais (como no v2); objeto (evento já no formato do v3) passa inteiro.
    const on = Livewire.on.bind(Livewire);
    Livewire.on = (name, callback) => on(name, (detail) => (Array.isArray(detail) ? callback(...detail) : callback(detail)));

    // Componente no formato que o código do v2 lê (component.id, component.name, component.el, component.fingerprint).
    const v2Component = (component) => component && Object.assign(Object.create(component), {
        id: component.id,
        name: component.name,
        el: component.el,
        fingerprint: { id: component.id, name: component.name },
    });

    // message.updateQueue do v2 a partir das chamadas do commit do v3 ($refresh vira type 'refresh').
    const v2Message = (component, commit) => ({
        component: v2Component(component),
        updateQueue: (commit?.calls || []).map((call) => (
            call.method === '$refresh'
                ? { type: 'refresh', payload: {} }
                : { type: 'callMethod', payload: { method: call.method, params: call.params } }
        )),
    });

    const hook = Livewire.hook.bind(Livewire);

    const v2Hooks = {
        // Depois do DOM atualizado (é onde gráficos, tooltips e o ajuste de tabelas se reaplicam).
        'message.processed': (callback) => hook('commit', ({ component, commit, succeed }) => {
            succeed(() => queueMicrotask(() => callback(v2Message(component, commit), v2Component(component))));
        }),
        'message.sent': (callback) => hook('commit', ({ component, commit }) => callback(v2Message(component, commit), v2Component(component))),
        'message.failed': (callback) => hook('commit', ({ component, commit, fail }) => {
            fail(() => callback(v2Message(component, commit), v2Component(component)));
        }),
        'element.updating': (callback) => hook('morph.updating', ({ el, toEl, component }) => callback(el, toEl, v2Component(component))),
        'element.updated': (callback) => hook('morph.updated', ({ el, component }) => callback(el, v2Component(component))),
        'element.removed': (callback) => hook('morph.removed', ({ el, component }) => callback(el, v2Component(component))),
        'element.initialized': (callback) => hook('element.init', ({ el, component }) => callback(el, v2Component(component))),
        'component.initialized': (callback) => hook('component.init', ({ component }) => callback(v2Component(component))),
    };

    Livewire.hook = (name, callback) => (v2Hooks[name] ? v2Hooks[name](callback) : hook(name, callback));
}
