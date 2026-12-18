// Imagem que não carrega (arquivo apagado, fora do disco ou sem acesso), em qualquer tela: no lugar do ícone de imagem quebrada do
// navegador, a marca "imagem indisponível" (CSS `.ops-img-missing`, tokens `--ops-img-missing-*`). Escuta na captura porque o evento
// `error` de imagem não sobe. O padrão de arquivos (<x-ops.files>) e o carrossel têm a própria troca e ficam de fora.
// Se o Livewire devolver o `src` original numa atualização, a imagem falha de novo e é trocada de novo.
const BLANK = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

document.addEventListener('error', (event) => {
    const img = event.target;

    if (!(img instanceof HTMLImageElement) || img.dataset.opsMissing === img.getAttribute('src') || img.src === BLANK) { return; }
    if (img.closest('.ops-file-thumb, .ops-gallery, [data-no-img-fallback]')) { return; }

    img.dataset.opsMissing = img.getAttribute('src') || '';
    img.classList.add('ops-img-missing');
    if (!img.title) { img.title = 'Imagem indisponível: o arquivo não foi encontrado.'; }
    img.src = BLANK;
}, true);
