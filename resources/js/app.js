// import './bootstrap';
import './livewire/v2-compat'; // PRIMEIRO: API do Livewire 2 no v3 (sai na Fase 4)
import './livewire/loading-guard';
import './livewire/page-expired';
import './livewire/storage-error';
import './closure';
import './home';
import './nav';
import './ops';
import './tours';
import './search';
import './inform/gallery';
import './hierarchy';
import './layout/tech-stack';
import './quality';

window.addEventListener('livewire-upload-error', () => {
    const message = 'O arquivo não foi enviado. Cada arquivo pode ter no máximo 40 MB. Verifique também o formato permitido e tente novamente.';

    if (window.Swal) {
        window.Swal.fire({
            icon: 'warning',
            title: 'Upload não concluído',
            text: message,
        });

        return;
    }

    window.alert(message);
});
