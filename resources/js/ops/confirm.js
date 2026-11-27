// Confirmação com o modal do SweetAlert2 (nunca o confirm() do navegador). Declarativa, em qualquer tela:
//   <button data-confirm="Despachar as obras marcadas?" data-confirm-title="Despachar" data-confirm-ok="Despachar">…</button>
//   <form data-confirm="Remover este critério?">…</form>
// Vale para botão de envio, formulário e botão com wire:click: o clique/envio é segurado até a confirmação e só então
// segue (com o mesmo botão, para manter formaction/name/value). Atributos opcionais: data-confirm-title, data-confirm-icon
// (question|warning|info), data-confirm-ok (texto do botão) e data-confirm-danger (botão de confirmar vermelho).
if (!window.__opsConfirmBound) {
    window.__opsConfirmBound = true;

    // Uso em script: if (!(await window.opsConfirm('Excluir esta tela?', { danger: true }))) return;
    window.opsConfirm = (html, opts = {}) => window.Swal.fire({
        title: opts.title || 'Confirmar',
        html,
        icon: opts.icon || (opts.danger ? 'warning' : 'question'),
        showCancelButton: true,
        confirmButtonText: opts.ok || 'Confirmar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
        focusCancel: !!opts.danger,
        confirmButtonColor: opts.danger ? '#dc3545' : undefined,
    }).then((result) => result.isConfirmed);

    const ask = (el) => window.Swal.fire({
        title: el.dataset.confirmTitle || 'Confirmar',
        html: el.dataset.confirm,
        icon: el.dataset.confirmIcon || 'question',
        showCancelButton: true,
        confirmButtonText: el.dataset.confirmOk || 'Confirmar',
        cancelButtonText: 'Cancelar',
        reverseButtons: true,
        focusCancel: el.dataset.confirmDanger !== undefined,
        confirmButtonColor: el.dataset.confirmDanger !== undefined ? '#dc3545' : undefined,
    });

    // Fase de captura: chega antes do Livewire e do envio do formulário.
    document.addEventListener('click', (e) => {
        const el = e.target.closest('[data-confirm]:not(form)');

        if (!el || el.dataset.confirmed === '1') {
            return;
        }

        // Botão de envio: deixa a validação nativa do formulário agir antes de perguntar.
        const form = el.form || el.closest('form');
        const submits = el.type === 'submit' || (el.tagName === 'BUTTON' && !el.getAttribute('type'));

        if (submits && form && !form.checkValidity()) {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();

        ask(el).then((result) => {
            if (result.isConfirmed) {
                el.dataset.confirmed = '1';
                el.click();
                delete el.dataset.confirmed;
            }
        });
    }, true);

    document.addEventListener('submit', (e) => {
        const form = e.target.closest('form[data-confirm]');

        if (!form || form.dataset.confirmed === '1') {
            return;
        }

        e.preventDefault();
        e.stopImmediatePropagation();

        ask(form).then((result) => {
            if (result.isConfirmed) {
                form.dataset.confirmed = '1';
                form.requestSubmit(e.submitter || undefined);
            }
        });
    }, true);
}
