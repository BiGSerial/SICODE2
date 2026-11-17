// Rodapé: versão das bibliotecas do navegador pela constante oficial de cada uma (<x-layout.tech-stack />).
// Livewire 3 traz o Alpine (window.Alpine.version); Bootstrap e Chart.js vêm de public/assets/vendor.
const readers = {
    alpine: () => window.Alpine?.version,
    bootstrap: () => window.bootstrap?.Tooltip?.VERSION,
    chartjs: () => window.Chart?.version,
};

function fill() {
    document.querySelectorAll('[data-tech-js]').forEach((el) => {
        const version = readers[el.dataset.techJs]?.();

        if (version) {
            el.textContent = `${el.dataset.techName} ${version}`;
            el.hidden = false;
        }
    });
}

// "load": os <script> clássicos (Bootstrap, Chart.js) e o livewire.js já rodaram.
if (document.readyState === 'complete') {
    fill();
} else {
    window.addEventListener('load', fill, { once: true });
}
