// Armazenamento de arquivos indisponível (App\Services\Files\StorageOutage): o servidor responde 503 com `storageError` e o
// texto com o código do erro. Sai no alerta padrão, sem a janela de erro do Livewire e sem perder o que está na tela.
const install = () => {
    if (!window.Livewire || typeof window.Livewire.interceptRequest !== 'function') { return; }

    window.Livewire.interceptRequest(({ onError }) => {
        onError(({ response, body, preventDefault }) => {
            if (!response || response.status !== 503) { return; }

            let data = null;
            try { data = JSON.parse(body); } catch (e) { return; }
            if (!data || !data.storageError) { return; }

            preventDefault();
            window.opsError?.({ title: 'Arquivos indisponíveis', message: data.message });
        });
    });
};

if (window.Livewire) { install(); } else { document.addEventListener('livewire:init', install, { once: true }); }
