// import './bootstrap';
import './livewire/loading-guard';
import './livewire/page-expired';
import './closure';
import './home';
import './nav';
import './ops';
import './tours';
import './search';
import './inform/gallery';
import './hierarchy';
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
