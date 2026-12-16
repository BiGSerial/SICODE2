// Busca de telas (docs/BUSCA_DE_TELAS.md): Ctrl+K ou a lupa do topo. O índice vem uma vez do servidor, já só com o que a pessoa pode
// abrir; cada letra é resolvida aqui no navegador (rank.js).
import { createSearch } from './rank';

const KINDS = { tela: 'Tela', acao: 'Função', tutorial: 'Tutorial' };

const start = (button) => {
    const dialog = document.querySelector('[data-screen-search]');
    document.body.append(dialog); // fora do topo fixo
    const input = dialog.querySelector('[data-screen-search-input]');
    const list = dialog.querySelector('[data-screen-search-list]');
    const status = dialog.querySelector('[data-screen-search-status]');
    const context = { service: button.dataset.service || null, role: button.dataset.role || null };
    let engine = null;
    let loading = null;
    let options = [];
    let active = 0;
    let registered = true;

    const load = () => {
        loading ??= fetch(button.dataset.url, { headers: { Accept: 'application/json' } })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error(String(response.status)))))
            .then((data) => {
                engine = createSearch(data);
            })
            .catch(() => {
                loading = null; // a próxima abertura tenta de novo
                status.textContent = 'Não foi possível carregar as telas. Verifique a conexão e abra a busca de novo.';
            });

        return loading;
    };

    // Uma linha por busca: ao abrir um resultado ou ao fechar sem abrir nada.
    const register = (chosen) => {
        const term = input.value.trim();

        if (registered || (!chosen && term.length < 3)) {
            return;
        }

        registered = true;
        fetch(button.dataset.url, {
            method: 'POST',
            keepalive: true,
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': button.dataset.token },
            body: JSON.stringify({ term: term.slice(0, 120), results: term ? options.length : 0, chosen: chosen?.id || null, context: button.dataset.route || null }),
        }).catch(() => {}); // o registro nunca atrapalha a navegação
    };

    const highlight = (index) => {
        active = index;
        [...list.querySelectorAll('[role="option"]')].forEach((el, i) => {
            el.setAttribute('aria-selected', String(i === index));

            if (i === index) {
                input.setAttribute('aria-activedescendant', el.id);
                el.scrollIntoView({ block: 'nearest' });
            }
        });
    };

    const text = (tag, className, value) => {
        const el = document.createElement(tag);
        el.className = className;
        el.textContent = value;

        return el;
    };

    const row = (entry) => {
        const el = document.createElement(entry.url ? 'a' : 'button');
        const index = options.push(entry) - 1;
        el.className = 'screen-search-item';
        el.id = `screen-search-${index}`;
        el.setAttribute('role', 'option');
        el.tabIndex = -1;

        if (entry.url) {
            el.href = entry.url;
        } else {
            el.type = 'button';
        }

        const icon = document.createElement('i');
        icon.className = `${entry.icon} screen-search-ico`;
        icon.setAttribute('aria-hidden', 'true');
        const body = document.createElement('span');
        body.className = 'screen-search-text';
        body.append(text('strong', '', entry.name), text('span', 'screen-search-path', entry.path));

        if (entry.phrase) {
            body.append(text('span', 'screen-search-phrase', entry.phrase));
        }

        el.append(icon, body, text('span', `screen-search-kind is-${entry.kind}`, KINDS[entry.kind]));
        el.addEventListener('mousemove', () => active !== index && highlight(index));
        el.addEventListener('click', (e) => {
            register(entry);

            // Ctrl+clique abre em outra aba e deixa a busca como está.
            if (e.ctrlKey || e.metaKey || e.shiftKey) {
                return;
            }

            const tour = entry.tour && document.querySelector('[data-tour-page]');
            const request = new CustomEvent('tour:run', { detail: { key: entry.tour }, cancelable: true });

            if (tour) {
                dialog.close();

                // O tutorial desta tela começa aqui mesmo; se não servir, vai para a tela dele.
                if (!document.dispatchEvent(request)) {
                    e.preventDefault();
                }
            }
        });

        return el;
    };

    const group = (title, entries) => {
        if (!entries.length) {
            return;
        }

        if (title) {
            const head = text('p', 'screen-search-group', title);
            head.setAttribute('role', 'presentation');
            list.append(head);
        }

        list.append(...entries.map(row));
    };

    const render = () => {
        if (!engine) {
            return;
        }

        list.replaceChildren();
        options = [];
        const term = input.value.trim();

        if (term) {
            group(null, engine.find(term, context));
            status.textContent = options.length ? '' : 'Nada encontrado com essas palavras. Tente o nome da atividade ou o que você quer fazer, como "transferir obra".';
        } else {
            const { used, here, doors } = engine.start(context);
            group('Mais usadas por você', used);
            group('Nesta atividade', here);
            group('Suas atividades', doors);
            status.textContent = options.length ? '' : 'Digite o nome da tela ou o que você quer fazer.';
        }

        input.removeAttribute('aria-activedescendant');

        if (options.length) {
            highlight(0);
        }

        list.scrollTop = 0;
    };

    const open = () => {
        if (dialog.open || document.querySelector('.swal2-container, .driver-active')) {
            return;
        }

        input.value = '';
        registered = false;
        status.textContent = engine ? '' : 'Carregando…';
        dialog.showModal();
        input.focus();
        render();
        load().then(render);
    };

    document.addEventListener('keydown', (e) => {
        if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey && e.key.toLowerCase() === 'k') {
            e.preventDefault(); // no navegador, Ctrl+K vai para a barra de endereço

            if (dialog.open) {
                dialog.close();
            } else {
                open();
            }
        }
    });
    button.addEventListener('click', open);
    input.addEventListener('input', render);
    input.addEventListener('keydown', (e) => {
        const step = { ArrowDown: 1, ArrowUp: -1 }[e.key];

        if (step && options.length) {
            e.preventDefault();
            highlight((active + step + options.length) % options.length);
        } else if (e.key === 'Enter' && options.length) {
            e.preventDefault();
            list.querySelectorAll('[role="option"]')[active].dispatchEvent(new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: e.ctrlKey, metaKey: e.metaKey }));
        }
    });
    dialog.addEventListener('click', (e) => {
        if (e.target === dialog || e.target.closest('[data-screen-search-close]')) {
            dialog.close();
        }
    });
    dialog.addEventListener('close', () => register(null));
    // O modal do Bootstrap que estiver por baixo não pode puxar o foco de volta nem fechar com o Esc daqui.
    dialog.addEventListener('focusin', (e) => e.stopPropagation());
    dialog.addEventListener('keydown', (e) => e.key === 'Escape' && e.stopPropagation());
};

window.addEventListener('load', () => {
    const button = document.querySelector('[data-screen-search-open]');

    if (button) {
        start(button);
    }
});
