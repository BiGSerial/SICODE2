// Confirmação disparada pelo servidor: $this->dispatchBrowserEvent('alertar', [title, msg, icon, btnOktxt, btnCanceltxt, action,
// (target), (chave | action_id), (inputType…), cancel_titulo, cancel_msg]). Ao confirmar, emite `action` para o Livewire.
// Historicamente cada página colava o próprio ouvinte; página sem a cópia (ex.: "Meus RIs" da atividade) ficava sem resposta
// no botão. Este é o ouvinte único de reserva: espera a vez das cópias da página e só abre a confirmação se nenhuma abriu.
// Tela nova não cola ouvinte de 'alertar' na view.
if (!window.__opsAlertarBound) {
    window.__opsAlertarBound = true;

    const text = (html) => {
        const div = document.createElement('div');
        div.innerHTML = html || '';

        return div.textContent.trim();
    };

    const alreadyShown = (detail) => {
        const Swal = window.Swal;

        if (!Swal?.isVisible?.()) {
            return false;
        }

        return (Swal.getTitle?.()?.textContent || '').trim() === text(detail.title);
    };

    const emit = (detail, value) => {
        const args = [];

        if (detail.chave !== undefined) {
            args.push(detail.chave);
        } else if (detail.action_id !== undefined) {
            args.push(detail.action_id);
        }

        if (value !== undefined) {
            args.push(value);
        }

        if (detail.target) {
            window.Livewire.emitTo(detail.target, detail.action, ...args);
        } else {
            window.Livewire.emit(detail.action, ...args);
        }
    };

    window.addEventListener('alertar', (e) => {
        const detail = e.detail || {};

        if (!detail.action || !window.Swal) {
            return;
        }

        // Depois dos ouvintes síncronos das páginas antigas: se um deles já abriu esta confirmação, não abre outra.
        setTimeout(() => {
            if (alreadyShown(detail)) {
                return;
            }

            const config = {
                title: detail.title,
                html: detail.msg,
                icon: detail.icon || 'warning',
                showCancelButton: true,
                confirmButtonText: detail.btnOktxt || 'Confirmar',
                cancelButtonText: detail.btnCanceltxt || 'Cancelar',
                reverseButtons: true,
            };

            const hasInput = Object.prototype.hasOwnProperty.call(detail, 'inputType');

            if (hasInput) {
                config.input = detail.inputType || 'select';
                config.inputOptions = detail.inputOptions || {};
                config.inputValue = detail.inputValue || '';
                config.inputPlaceholder = detail.inputPlaceholder || '';
            }

            window.Swal.fire(config).then((result) => {
                if (result.isConfirmed) {
                    emit(detail, hasInput ? result.value : undefined);
                } else if (result.dismiss === window.Swal.DismissReason.cancel && detail.cancel_titulo) {
                    window.Swal.fire(detail.cancel_titulo, detail.cancel_msg || '', 'info');
                }
            });
        }, 0);
    });
}
