// Miniatura de PDF (<x-ops.files>, docs/PADRAO_TELAS.md §9): desenha a 1ª página no navegador quando a miniatura aparece na tela.
// O pdf.js só é baixado quando existe PDF na tela (import dinâmico). Se falhar (arquivo protegido, sem acesso, navegador antigo),
// fica o ícone do tipo. A imagem gerada fica em memória por endereço: o Livewire redesenha a tela e a miniatura volta na hora.
const cache = new Map();
const queue = [];
let running = 0;
let pdfjs = null;

const loadPdfJs = async () => {
    if (!pdfjs) {
        const [lib, worker] = await Promise.all([
            import('pdfjs-dist'),
            import('pdfjs-dist/build/pdf.worker.min.mjs?url'),
        ]);
        lib.GlobalWorkerOptions.workerSrc = worker.default;
        pdfjs = lib;
    }

    return pdfjs;
};

const paint = (el, src) => {
    if (el.querySelector(':scope > img')) return;
    const img = document.createElement('img');
    img.alt = '';
    img.src = src;
    el.prepend(img);
    el.classList.add('has-thumb');
};

const render = async (url) => {
    const lib = await loadPdfJs();
    // Baixa o arquivo inteiro e entrega o conteúdo: a leitura em partes pelo endereço falha em alguns navegadores.
    const response = await fetch(url, { credentials: 'same-origin' });

    if (!response.ok) throw new Error(`HTTP ${response.status}`);

    const doc = await lib.getDocument({ data: await response.arrayBuffer(), isEvalSupported: false }).promise;

    try {
        const page = await doc.getPage(1);
        const base = page.getViewport({ scale: 1 });
        const scale = Math.min(2, 360 / base.width);
        const viewport = page.getViewport({ scale });
        const canvas = document.createElement('canvas');
        canvas.width = Math.ceil(viewport.width);
        canvas.height = Math.ceil(viewport.height);
        await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;

        return canvas.toDataURL('image/webp', 0.82);
    } finally {
        doc.destroy();
    }
};

const next = () => {
    while (running < 2 && queue.length) {
        const el = queue.shift();
        const url = el.dataset.opsPdfThumb;
        running += 1;

        const job = cache.get(url) || render(url);
        cache.set(url, job);

        job.then((src) => {
            document.querySelectorAll('[data-ops-pdf-thumb]').forEach((node) => {
                if (node.dataset.opsPdfThumb === url) paint(node, src);
            });
        }).catch(() => {
            el.dataset.opsPdfFailed = '1';
        }).finally(() => {
            running -= 1;
            next();
        });
    }
};

const observer = 'IntersectionObserver' in window
    ? new IntersectionObserver((entries) => {
        entries.forEach((entry) => {
            if (!entry.isIntersecting) return;
            observer.unobserve(entry.target);
            queue.push(entry.target);
        });
        next();
    }, { rootMargin: '200px' })
    : null;

const scan = () => {
    document.querySelectorAll('[data-ops-pdf-thumb]:not([data-ops-pdf-failed])').forEach((el) => {
        if (el.querySelector(':scope > img')) return;

        const url = el.dataset.opsPdfThumb;
        const done = cache.get(url);

        if (done) {
            done.then((src) => paint(el, src)).catch(() => {});
        } else if (!el.dataset.opsPdfSeen && observer) {
            el.dataset.opsPdfSeen = '1';
            observer.observe(el);
        }
    });
};

document.addEventListener('DOMContentLoaded', scan);
document.addEventListener('livewire:initialized', () => {
    scan();
    window.Livewire?.hook?.('message.processed', () => setTimeout(scan, 0));
});
