// Administração → Sistema → Tecnologias e versões: versão das bibliotecas carregadas no navegador, lida pela
// constante oficial de cada uma. Só age onde a página tem [data-tech-js] (a linha fica oculta se a biblioteca não
// estiver carregada). Livewire 3/4 traz o Alpine (window.Alpine.version); Bootstrap e Chart.js vêm de public/assets/vendor.
const readers = {
    alpine: () => window.Alpine?.version,
    bootstrap: () => window.bootstrap?.Tooltip?.VERSION,
    chartjs: () => window.Chart?.version,
};

function fill() {
    document.querySelectorAll('[data-tech-js]').forEach((el) => {
        const version = readers[el.dataset.techJs]?.();
        const row = el.closest('[data-tech-row]');

        if (version) {
            el.textContent = version;
            if (row) { row.hidden = false; }
        }
    });
}

// "load": os <script> clássicos (Bootstrap, Chart.js) e o livewire.js já rodaram.
if (document.querySelector('[data-tech-js]')) {
    if (document.readyState === 'complete') {
        fill();
    } else {
        window.addEventListener('load', fill, { once: true });
    }
}
