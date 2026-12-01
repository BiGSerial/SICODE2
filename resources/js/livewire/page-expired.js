// "Página expirada" (419) numa ação do Livewire 2.
//
// Acontece quando a sessão desta aba já não é a do servidor: ficou parada além do tempo de sessão, o usuário saiu e entrou de novo em
// outra aba, ou foi feito logout em outra aba. O padrão do Livewire é um `confirm()` em inglês; aqui a página é recarregada com um
// aviso em português (com sessão válida ela volta igual; sem sessão, o servidor leva ao login guardando o destino).
document.addEventListener('livewire:initialized', () => {
    if (!window.Livewire || typeof window.Livewire.onPageExpired !== 'function') { return; }

    let reloading = false;

    window.Livewire.onPageExpired(() => {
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
    });
});
