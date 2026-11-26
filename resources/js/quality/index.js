import './checklist';
import './reasons';

// Qualidade: linha clicável das listas de obras e visualizador de imagem/PDF (antes em <script> dentro de quality/_styles.blade.php).
document.addEventListener('click', (e) => {
    const card = e.target.closest('.wk-table-row[data-href]');

    if (card && !e.target.closest('a, button, input, label, select, textarea')) {
        window.location = card.dataset.href;
    }
});

document.addEventListener('click', (e) => {
    const thumb = e.target.closest('[data-lightbox]');
    const modal = document.getElementById('quality-lightbox');

    if (!thumb || !modal) {
        return;
    }

    const body = document.getElementById('quality-lightbox-body');
    document.getElementById('quality-lightbox-title').textContent = thumb.dataset.title || '';
    body.innerHTML = thumb.dataset.kind === 'pdf'
        ? '<iframe class="quality-lightbox-frame" src="' + thumb.dataset.lightbox + '"></iframe>'
        : '<img class="quality-lightbox-img" src="' + thumb.dataset.lightbox + '" alt="">';
    window.bootstrap.Modal.getOrCreateInstance(modal).show();
});

document.addEventListener('hidden.bs.modal', (e) => {
    if (e.target.id === 'quality-lightbox') {
        document.getElementById('quality-lightbox-body').innerHTML = '';
    }
});

// Busca antes de um <select>: <input data-select-filter="id-do-select">. Esconde as opções que não batem com o texto
// (sem acento e sem caixa) e, havendo uma só, já a deixa escolhida.
const normalize = (text) => (text || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();

document.addEventListener('input', (e) => {
    const input = e.target.closest('[data-select-filter]');
    const select = input && document.getElementById(input.dataset.selectFilter);

    if (!select) {
        return;
    }

    const term = normalize(input.value.trim());
    const visible = [];

    select.querySelectorAll('option').forEach((option) => {
        const show = !option.value || !term || normalize(option.textContent).includes(term);
        option.hidden = !show;

        if (show && option.value) {
            visible.push(option);
        }
    });

    select.querySelectorAll('optgroup').forEach((group) => {
        group.hidden = ![...group.querySelectorAll('option')].some((option) => !option.hidden);
    });

    if (visible.length === 1) {
        select.value = visible[0].value;
    } else if (select.selectedOptions[0]?.hidden) {
        select.value = '';
    }
});

// Abas da Nota: abre a aba indicada no endereço (ex.: #q-checklist depois de aceitar/rejeitar um retorno).
const tabFromHash = document.querySelector(`#q-tabs [data-bs-target="${window.location.hash}"]`);

if (window.location.hash && tabFromHash && window.bootstrap) {
    window.bootstrap.Tab.getOrCreateInstance(tabFromHash).show();
}
