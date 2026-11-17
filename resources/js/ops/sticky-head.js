// Cabeçalho fixo quando a tabela rola para o lado (`.ops-table-wrap.is-scrolling`, ligado por table-fit.js). Nesse modo o wrapper é o
// contêiner de rolagem e o `position: sticky` deixaria de grudar na página; então o cabeçalho é deslocado (`--ops-head-shift`, lido
// pelo CSS em `transform`) para ficar logo abaixo da barra do topo enquanto a tabela passa por ali. Sem rolagem lateral o CSS resolve
// sozinho e o deslocamento fica zerado.
let queued = false;

const shift = (wrap) => {
    const head = wrap.querySelector(':scope > .ops-table > thead');
    if (!head) { return; }

    if (!wrap.classList.contains('is-scrolling')) {
        wrap.style.removeProperty('--ops-head-shift');
        return;
    }

    const top = parseFloat(getComputedStyle(wrap).getPropertyValue('--ops-sticky-top')) || 0;
    const rect = wrap.getBoundingClientRect();
    const max = Math.max(0, rect.height - head.offsetHeight);
    const offset = Math.min(Math.max(0, top - rect.top), max);

    wrap.style.setProperty('--ops-head-shift', offset + 'px');
};

const update = () => {
    queued = false;
    document.querySelectorAll('.ops-list.my-panel .ops-table-wrap').forEach(shift);
};

const schedule = () => {
    if (queued) { return; }
    queued = true;
    window.requestAnimationFrame(update);
};

window.addEventListener('scroll', schedule, { passive: true });
window.addEventListener('resize', schedule);
document.addEventListener('livewire:initialized', () => {
    schedule();

    // O morph do Livewire devolve o `style` do wrapper ao do servidor: recalcula depois de cada atualização.
    if (window.Livewire && window.Livewire.hook) { window.Livewire.hook('message.processed', schedule); }
});

export { schedule as refreshStickyHead };
