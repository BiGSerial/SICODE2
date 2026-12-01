// "Página expirada" (419) numa ação do Livewire.
//
// Acontece quando a sessão desta aba já não é a do servidor: ficou parada além do tempo de sessão, o usuário saiu e entrou de novo em
// outra aba, ou foi feito logout em outra aba. O padrão do Livewire é um `confirm()` em inglês; aqui a página é recarregada com um
// aviso em português (com sessão válida ela volta igual; sem sessão, o servidor leva ao login guardando o destino).
// Livewire 4: o gancho de página expirada do v2 não existe mais; o 419 é interceptado por `Livewire.interceptRequest` (onError).
const install = () => {
    if (!window.Livewire || typeof window.Livewire.interceptRequest !== 'function') { return; }

    let reloading = false;

    const expired = () => {
        if (reloading) { return; }
        reloading = true;

        const reload = () => window.location.reload();

        if (window.Swal && typeof window.Swal.fire === 'function') {
            window.Swal.fire({
                icon: 'info',
                title: 'Sessão renovada',
                text: 'Esta página ficou desatualizada (sessão expirada ou login em outra aba). Ela será atualizada; repita a ação.',
                timer: 2500,
                showConfirmButton: false,
            }).then(reload);

            return;
        }

        reload();
    };

    window.Livewire.interceptRequest(({ onError }) => {
        onError(({ response, preventDefault }) => {
            if (!response || response.status !== 419) { return; }
            preventDefault();
            expired();
        });
    });
};

// Módulos do Vite rodam antes do Livewire.start() (DOMContentLoaded): com o livewire.js já carregado, registra na hora.
if (window.Livewire) { install(); } else { document.addEventListener('livewire:init', install, { once: true }); }
