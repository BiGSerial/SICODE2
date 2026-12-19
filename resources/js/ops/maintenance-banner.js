// Manutenção programada (docs/admin/MANUTENCAO_PROGRAMADA.md). O aviso <x-nav.maintenance-banner> vem com o estado da página; daqui:
// - contagem regressiva a cada segundo (no navegador, a partir dos segundos que o servidor mandou: o relógio do PC não importa);
// - fechar esconde até abrir outra tela; nos últimos 30 min o aviso fica fixo (sem fechar) e vermelho;
// - consulta o servidor de tempos em tempos (1 min com manutenção anunciada, 5 min sem) para aparecer, mudar ou sumir;
// - quando zera, ou o servidor responde 503, cobre a tela; ao ser liberado, a página recarrega sozinha.
const two = (n) => String(n).padStart(2, '0');

const format = (seconds) => {
    const s = Math.max(0, Math.floor(seconds));

    return `${two(Math.floor(s / 3600))}:${two(Math.floor((s % 3600) / 60))}:${two(s % 60)}`;
};

const time = (iso) => new Date(iso).toLocaleTimeString('pt-BR', { hour: '2-digit', minute: '2-digit' });

const start = () => {
    const banner = document.querySelector('[data-maintenance-banner]');
    const overlay = document.querySelector('[data-maintenance-overlay]');

    if (!banner || !overlay) {
        return;
    }

    const el = (sel, root = banner) => root.querySelector(sel);
    let state = null;
    let target = 0; // momento (Date.now) do início
    let closed = false;
    let down = false;
    // Página aberta com o sistema em manutenção: quem entrou pelo link de entrada (superadm) precisa usar a tela para liberar.
    const bypass = banner.dataset.bypass === '1';

    const apply = (data) => {
        if (data && state && data.id !== state.id) {
            closed = false; // outra manutenção: aviso novo
        }

        state = data;
        target = data ? Date.now() + data.seconds * 1000 : 0;

        if (data) {
            el('[data-maint-title]').textContent = `Manutenção programada hoje às ${time(data.starts_at)}`;
            el('[data-maint-message]').textContent = data.message;
            el('[data-maint-end]').textContent = `Previsão de volta: ${data.expected_end}.`;
            el('[data-maint-overlay-message]', overlay).textContent = data.message;
            el('[data-maint-overlay-end]', overlay).textContent = `Previsão de volta: ${data.expected_end}.`;
        }
    };

    const showOverlay = () => {
        down = true;
        banner.hidden = true;
        overlay.hidden = false;
    };

    const render = () => {
        if (down) {
            return;
        }

        if (!state) {
            banner.hidden = true;

            return;
        }

        const left = (target - Date.now()) / 1000;

        if (bypass && state.active) {
            banner.classList.add('is-locked');
            el('[data-maint-title]').textContent = 'Sistema em manutenção: você entrou pelo link de entrada';
            el('[data-maint-end]').textContent = 'Os demais usuários estão bloqueados. Libere em Administração → Sistema → Manutenção programada.';
            el('[data-maint-count]').textContent = 'Fora do ar';
            el('[data-maint-close]').hidden = true;
            banner.hidden = false;

            return;
        }

        if (state.active || left <= 0) {
            showOverlay();

            return;
        }

        const locked = left <= state.lock_seconds;

        banner.classList.toggle('is-locked', locked);
        el('[data-maint-close]').hidden = locked;
        el('[data-maint-count]').textContent = format(left);
        banner.hidden = closed && !locked;
    };

    const poll = async () => {
        let response;

        try {
            response = await fetch(banner.dataset.url, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, cache: 'no-store' });
        } catch {
            return; // sem rede: tenta de novo na próxima volta
        }

        if (response.status === 503) {
            showOverlay();

            return;
        }

        if (!response.ok) {
            return;
        }

        const { maintenance } = await response.json();

        // Estava coberta e o sistema voltou (liberado): recarrega a página.
        if (down && !maintenance?.active) {
            window.location.reload();

            return;
        }

        apply(maintenance);
        render();
    };

    const schedule = () => setTimeout(async () => {
        await poll();
        schedule();
    }, down || state ? 60_000 : 300_000);

    el('[data-maint-close]').addEventListener('click', () => {
        closed = true;
        render();
    });

    // Ação do Livewire que bate no sistema já em manutenção: cobre a tela em vez da janela de erro do Livewire.
    document.addEventListener('livewire:initialized', () => {
        if (window.Livewire && typeof window.Livewire.onError === 'function') {
            // Livewire 2: onError(status, response); só existe um callback, e este é o único do sistema.
            window.Livewire.onError((statusCode) => {
                if (statusCode === 503) {
                    showOverlay();

                    return false;
                }

                return undefined;
            });
        }
    });

    apply(JSON.parse(banner.dataset.state || 'null'));
    render();
    setInterval(render, 1000);
    schedule();
};

// Janelas de aviso (manutenção agendada e avisos do sistema): uma de cada vez, depois de outras janelas da tela. Ao fechar (Entendi,
// X ou Esc) registra para não voltar no período (manhã ou tarde) e abre a próxima.
const notice = () => {
    const queue = [...document.querySelectorAll('[data-system-notice]')];

    if (!queue.length || !window.bootstrap) {
        return;
    }

    const next = () => {
        const modal = queue.shift();

        if (!modal) {
            return;
        }

        document.body.appendChild(modal);

        modal.addEventListener('hidden.bs.modal', () => {
            fetch(modal.dataset.url, {
                method: 'POST',
                keepalive: true,
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': modal.dataset.token },
                body: JSON.stringify({ id: Number(modal.dataset.id), kind: modal.dataset.kind }),
            }).catch(() => {});
            setTimeout(next, 400);
        }, { once: true });

        const open = () => {
            if (document.querySelector('.modal.show, dialog[open], .swal2-container')) {
                setTimeout(open, 1500);

                return;
            }

            window.bootstrap.Modal.getOrCreateInstance(modal).show();
        };

        open();
    };

    setTimeout(next, 600);
};

const boot = () => {
    start();
    notice();
};

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}
