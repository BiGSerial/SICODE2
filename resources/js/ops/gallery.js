// Carrossel de imagens do sistema (docs/PADRAO_TELAS.md §9), usado por <x-ops.files>. Clicar na miniatura (ou no "Ver") abre a
// imagem por cima de tudo, inclusive do modal, e navega entre as imagens do mesmo bloco (`data-ops-gallery`): setas na tela,
// ← → no teclado. Esc, o X ou o clique fora fecham SÓ o carrossel: o modal por baixo continua aberto.
// Estilo em resources/sass/ops/_files.scss. Sem carrossel do Bootstrap nem modal sobre modal.
if (!window.__opsGalleryBound) {
    window.__opsGalleryBound = true;

    let items = [];
    let index = 0;
    let root = null;

    const el = (tag, cls, html) => {
        const node = document.createElement(tag);
        if (cls) node.className = cls;
        if (html) node.innerHTML = html;
        return node;
    };

    const build = () => {
        root = el('div', 'ops-gallery');
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.innerHTML = `
            <div class="ops-gallery-bar">
                <span class="ops-gallery-title"></span>
                <span class="ops-gallery-count"></span>
                <a class="ops-gallery-btn" data-act="download" title="Baixar"><i class="ri-download-2-line" aria-hidden="true"></i></a>
                <button type="button" class="ops-gallery-btn" data-act="close" title="Fechar (Esc)"><i class="ri-close-line" aria-hidden="true"></i></button>
            </div>
            <div class="ops-gallery-stage">
                <button type="button" class="ops-gallery-nav is-prev" data-act="prev" title="Anterior (←)"><i class="ri-arrow-left-s-line" aria-hidden="true"></i></button>
                <i class="ri-loader-4-line ops-dropzone-spin ops-gallery-loading" aria-hidden="true"></i>
                <img class="ops-gallery-img" alt="">
                <div class="ops-gallery-missing" hidden><i class="ri-image-line" aria-hidden="true"></i><span>Imagem indisponível: o arquivo não foi encontrado.</span></div>
                <button type="button" class="ops-gallery-nav is-next" data-act="next" title="Próxima (→)"><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button>
            </div>
            <div class="ops-gallery-strip"></div>`;

        root.addEventListener('click', (e) => {
            e.stopPropagation();
            const act = e.target.closest('[data-act]')?.dataset.act;
            const thumb = e.target.closest('[data-strip]');

            if (act === 'prev') show(index - 1);
            else if (act === 'next') show(index + 1);
            else if (act === 'close' || e.target === root || e.target.classList.contains('ops-gallery-stage')) close();
            else if (thumb) show(Number(thumb.dataset.strip));
        });

        document.body.appendChild(root);
    };

    const show = (i) => {
        if (!items.length) return;
        index = (i + items.length) % items.length;
        const item = items[index];

        const img = root.querySelector('.ops-gallery-img');
        const loading = root.querySelector('.ops-gallery-loading');
        loading.hidden = false;
        const missing = root.querySelector('.ops-gallery-missing');
        missing.hidden = true;
        img.hidden = false;
        img.onload = () => { loading.hidden = true; };
        img.onerror = () => { loading.hidden = true; img.hidden = true; missing.hidden = false; };
        img.src = item.src;
        root.querySelector('.ops-gallery-img').alt = item.title;
        root.querySelector('.ops-gallery-title').textContent = item.title;
        root.querySelector('.ops-gallery-count').textContent = `${index + 1} de ${items.length}`;
        const download = root.querySelector('[data-act="download"]');
        download.hidden = !item.download;
        if (item.download) download.href = item.download;
        root.querySelectorAll('[data-strip]').forEach((node) => node.classList.toggle('is-active', Number(node.dataset.strip) === index));
        root.classList.toggle('is-single', items.length < 2);
    };

    const open = (group, src) => {
        items = [...document.querySelectorAll(`[data-ops-gallery="${group}"]`)].map((node) => ({
            src: node.dataset.src,
            title: node.dataset.title || '',
            download: node.dataset.download || '',
            thumb: node.querySelector('img')?.src || node.dataset.src,
        }));

        if (!items.length) return;
        if (!root) build();

        const strip = root.querySelector('.ops-gallery-strip');
        strip.innerHTML = '';
        items.forEach((item, i) => {
            const button = el('button', 'ops-gallery-thumb');
            button.type = 'button';
            button.dataset.strip = String(i);
            button.title = item.title;
            const thumb = Object.assign(document.createElement('img'), { src: item.thumb, alt: '' });
            thumb.onerror = () => { button.innerHTML = '<i class="ri-image-line" aria-hidden="true"></i>'; };
            button.appendChild(thumb);
            strip.appendChild(button);
        });

        root.classList.add('is-open');
        document.body.classList.add('ops-gallery-lock');
        show(Math.max(0, items.findIndex((item) => item.src === src)));
    };

    const close = () => {
        if (!root) return;
        root.classList.remove('is-open');
        root.querySelector('.ops-gallery-img').removeAttribute('src');
        document.body.classList.remove('ops-gallery-lock');
    };

    // Fase de captura: chega antes do Livewire e dos handlers do modal do Bootstrap.
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-ops-gallery], [data-ops-gallery-open]');

        if (!trigger) return;
        e.preventDefault();
        open(trigger.dataset.opsGallery || trigger.dataset.opsGalleryOpen, trigger.dataset.src);
    }, true);

    // Teclado só enquanto o carrossel está aberto. Captura + stopPropagation: o Esc não chega ao modal por baixo
    // (nem ao Bootstrap nem ao @keydown.escape.window do <x-ops.modal>).
    document.addEventListener('keydown', (e) => {
        if (!root?.classList.contains('is-open')) return;

        if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); close(); }
        else if (e.key === 'ArrowLeft') show(index - 1);
        else if (e.key === 'ArrowRight') show(index + 1);
    }, true);
}
