// Padrão de mensagem de erro no SweetAlert2 (docs/ERROS.md § "Como a tela mostra o erro").
//
// Todo erro sai no mesmo layout: título, texto, faixa "Código do erro" com o id único (código + momento + sufixo,
// ex. DES-307-261210143205-K3XQ, o mesmo gravado no log), região, data/hora e botão Copiar, e o botão "Entendi".
// Sem timer: quem recebe o erro precisa de tempo para ler e copiar o código.
//
// Três entradas, mesmo layout:
//   1. Qualquer Swal.fire já existente (evento `swal`, `notification:toast`, telas antigas) cujo texto traga o código é
//      convertido aqui, sem mudar a tela.
//   2. Evento do servidor:  $this->dispatchBrowserEvent('ops-error', ['title' => '…', 'message' => $e->userMessage()])
//      (no Livewire use o trait App\Http\Livewire\Concerns\ShowsErrorAlert).
//   3. Script:  window.opsError({ title: '…', message: '… (DSP-903-261210143205-K3XQ)' })
if (!window.__opsErrorAlertBound) {
    window.__opsErrorAlertBound = true;

    // (DES-307-261210143205-K3XQ): código D{UF}-NNN, momento AAMMDDhhmmss e sufixo aleatório.
    const CODE = /\s*\(((D([A-Z]{2})-(\d{3}))(?:-(\d{12})-([A-Z0-9]{4}))?)\)\.?/;
    const UNEXPECTED = /^\s*Erro inesperado\s*\(([^)]+)\)\.?\s*Informe este código ao suporte\.?\s*$/;
    const REGIONS = { SP: 'São Paulo', ES: 'Espírito Santo' };

    const escapeHtml = (value) => String(value ?? '')
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

    /** Lê o código de um texto: { id, code, region, number, when, rest } ou null. */
    const parse = (text) => {
        if (typeof text !== 'string') {
            return null;
        }

        const unexpected = text.match(UNEXPECTED);
        const source = unexpected ? `(${unexpected[1]})` : text;
        const match = source.match(CODE);

        if (!match) {
            return null;
        }

        const stamp = match[5];

        return {
            id: match[1],
            code: match[2],
            region: REGIONS[match[3]] || match[3],
            number: Number(match[4]),
            when: stamp ? `${stamp.slice(4, 6)}/${stamp.slice(2, 4)}/20${stamp.slice(0, 2)} ${stamp.slice(6, 8)}:${stamp.slice(8, 10)}:${stamp.slice(10, 12)}` : null,
            rest: unexpected ? '' : text.replace(CODE, '').trim(),
        };
    };

    /** Monta as opções do Swal no padrão. `message` pode ser HTML (`isHtml`) ou texto. */
    const build = ({ title, message, isHtml = false, icon, found }) => {
        const unexpected = found.number >= 900;
        const body = message
            ? (isHtml ? message : `<p class="ops-swal__message">${escapeHtml(message)}</p>`)
            : `<p class="ops-swal__message">${unexpected ? 'Ocorreu um erro não previsto ao concluir a ação.' : ''}</p>`;
        const meta = [found.region, found.when].filter(Boolean).join(' · ');
        const hint = unexpected
            ? 'Erro não previsto: copie o código e informe ao suporte.'
            : 'O código identifica a regra que impediu a ação. Copie-o se precisar falar com o suporte.';

        return {
            title: title || (unexpected ? 'Erro inesperado' : 'Não foi possível concluir'),
            html: `${body}
                <div class="ops-swal__code" role="group" aria-label="Código do erro">
                    <span class="ops-swal__code-label">Código do erro</span>
                    <div class="ops-swal__code-row">
                        <code class="ops-swal__code-value">${escapeHtml(found.id)}</code>
                        <span class="ops-swal__code-meta">${escapeHtml(meta)}</span>
                        <button type="button" class="ops-swal__copy" data-ops-copy-code="${escapeHtml(found.id)}">
                            <i class="ri-file-copy-line" aria-hidden="true"></i><span>Copiar</span>
                        </button>
                    </div>
                    <p class="ops-swal__hint">${hint}</p>
                </div>`,
            icon: icon || (unexpected ? 'error' : 'warning'),
            confirmButtonText: 'Entendi',
            buttonsStyling: false,
            customClass: {
                popup: `ops-swal ops-swal--${unexpected ? 'error' : 'rule'}`,
                title: 'ops-swal__title',
                htmlContainer: 'ops-swal__html',
                confirmButton: 'ops-swal__ok',
            },
            __opsError: true,
        };
    };

    /** Converte opções do Swal que trazem código; devolve null quando não há código. */
    const convert = (options) => {
        if (!options || typeof options !== 'object' || options.__opsError) {
            return null;
        }

        for (const key of ['html', 'text', 'title']) {
            const found = parse(options[key]);

            if (!found) {
                continue;
            }

            const fromTitle = key === 'title';
            const message = fromTitle ? (options.html || options.text || found.rest) : found.rest;
            const isHtml = key === 'html' || (fromTitle && Boolean(options.html));
            // Título que era a própria mensagem (title: $e->getMessage()) vira o texto; o título fica genérico.
            const title = fromTitle ? (options.html || options.text ? found.rest : null) : options.title;
            const icon = ['error', 'warning'].includes(options.icon) ? options.icon : null;

            return build({ title, message, isHtml, icon, found });
        }

        return null;
    };

    const install = () => {
        const Swal = window.Swal;

        if (!Swal || Swal.__opsErrorWrapped) {
            return Boolean(Swal);
        }

        const fire = Swal.fire.bind(Swal);

        Swal.fire = (...args) => {
            // Forma curta Swal.fire(title, html, icon).
            const options = typeof args[0] === 'string' ? { title: args[0], html: args[1], icon: args[2] } : args[0];
            const converted = convert(options);

            return converted ? fire(converted) : fire(...args);
        };
        Swal.__opsErrorWrapped = true;

        window.opsError = ({ title, message, icon } = {}) => {
            const inMessage = parse(message);
            const found = inMessage || parse(title);

            if (!found) {
                return fire({ title: title || 'Não foi possível concluir', text: message || '', icon: icon || 'error' });
            }

            // Código no texto: título fica. Código no título (sem texto): o título vira o texto e o título fica genérico.
            return fire(inMessage
                ? build({ title, message: inMessage.rest, icon, found })
                : build({ title: message ? found.rest : null, message: message || found.rest, icon, found }));
        };

        return true;
    };

    if (!install()) {
        window.addEventListener('DOMContentLoaded', install, { once: true });
        window.addEventListener('load', install, { once: true });
    }

    window.addEventListener('ops-error', (event) => {
        install();
        window.opsError?.(event.detail || {});
    });

    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-ops-copy-code]');

        if (!button) {
            return;
        }

        const label = button.querySelector('span');
        const done = () => {
            button.classList.add('is-copied');
            if (label) {
                label.textContent = 'Copiado';
            }
        };

        if (navigator.clipboard?.writeText) {
            navigator.clipboard.writeText(button.dataset.opsCopyCode).then(done, done);
        } else {
            done();
        }
    });
}
