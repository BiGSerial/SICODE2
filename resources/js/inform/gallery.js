// Carrossel de imagens dos modais de informe (<x-inform.files>). Clicar na miniatura (ou no "Ver") abre a imagem por cima do modal e
// navega entre as imagens do mesmo bloco: setas na tela, ← → no teclado, Esc fecha. Estilo em resources/sass/inform/_inform-modal.scss.
if (!window.__informGalleryBound) {
    window.__informGalleryBound = true;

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
        root = el('div', 'inform-gallery');
        root.setAttribute('role', 'dialog');
        root.setAttribute('aria-modal', 'true');
        root.innerHTML = `
            <div class="inform-gallery-bar">
                <span class="inform-gallery-title"></span>
                <span class="inform-gallery-count"></span>
                <a class="inform-gallery-btn" data-act="download" title="Baixar"><i class="ri-download-2-line" aria-hidden="true"></i></a>
                <button type="button" class="inform-gallery-btn" data-act="close" title="Fechar (Esc)"><i class="ri-close-line" aria-hidden="true"></i></button>
            </div>
            <div class="inform-gallery-stage">
                <button type="button" class="inform-gallery-nav is-prev" data-act="prev" title="Anterior (←)"><i class="ri-arrow-left-s-line" aria-hidden="true"></i></button>
                <img class="inform-gallery-img" alt="">
                <button type="button" class="inform-gallery-nav is-next" data-act="next" title="Próxima (→)"><i class="ri-arrow-right-s-line" aria-hidden="true"></i></button>
            </div>
            <div class="inform-gallery-strip"></div>`;

        root.addEventListener('click', (e) => {
            const act = e.target.closest('[data-act]')?.dataset.act;
            const thumb = e.target.closest('[data-strip]');

            if (act === 'prev') show(index - 1);
            else if (act === 'next') show(index + 1);
            else if (act === 'close' || e.target === root || e.target.classList.contains('inform-gallery-stage')) close();
            else if (thumb) show(Number(thumb.dataset.strip));
        });

        document.body.appendChild(root);
    };

    const show = (i) => {
        if (!items.length) return;
        index = (i + items.length) % items.length;
        const item = items[index];

        root.querySelector('.inform-gallery-img').src = item.src;
        root.querySelector('.inform-gallery-img').alt = item.title;
        root.querySelector('.inform-gallery-title').textContent = item.title;
        root.querySelector('.inform-gallery-count').textContent = `${index + 1} de ${items.length}`;
        root.querySelector('[data-act="download"]').href = item.download;
        root.querySelectorAll('[data-strip]').forEach((node) => node.classList.toggle('is-active', Number(node.dataset.strip) === index));
        root.classList.toggle('is-single', items.length < 2);
    };

    const open = (group, src) => {
        items = [...document.querySelectorAll(`[data-inform-gallery="${group}"]`)].map((node) => ({
            src: node.dataset.src,
            title: node.dataset.title || '',
            download: node.dataset.download || node.dataset.src,
            thumb: node.querySelector('img')?.src || node.dataset.src,
        }));

        if (!items.length) return;
        if (!root) build();

        const strip = root.querySelector('.inform-gallery-strip');
        strip.innerHTML = '';
        items.forEach((item, i) => {
            const button = el('button', 'inform-gallery-thumb');
            button.type = 'button';
            button.dataset.strip = String(i);
            button.title = item.title;
            button.appendChild(Object.assign(document.createElement('img'), { src: item.thumb, alt: '' }));
            strip.appendChild(button);
        });

        root.classList.add('is-open');
        document.body.classList.add('inform-gallery-lock');
        show(Math.max(0, items.findIndex((item) => item.src === src)));
    };

    const close = () => {
        if (!root) return;
        root.classList.remove('is-open');
        root.querySelector('.inform-gallery-img').removeAttribute('src');
        document.body.classList.remove('inform-gallery-lock');
    };

    // Fase de captura: chega antes do Livewire e dos handlers do modal do Bootstrap.
    document.addEventListener('click', (e) => {
        const trigger = e.target.closest('[data-inform-gallery], [data-inform-gallery-open]');

        if (!trigger) return;
        e.preventDefault();
        open(trigger.dataset.informGallery || trigger.dataset.informGalleryOpen, trigger.dataset.src);
    }, true);

    // Teclado só enquanto o carrossel está aberto; Esc não fecha o modal do informe por baixo.
    document.addEventListener('keydown', (e) => {
        if (!root?.classList.contains('is-open')) return;

        if (e.key === 'Escape') { e.stopPropagation(); close(); }
        else if (e.key === 'ArrowLeft') show(index - 1);
        else if (e.key === 'ArrowRight') show(index + 1);
    }, true);
}
