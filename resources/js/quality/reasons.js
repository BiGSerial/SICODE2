// Motivos da devolução (categoria + subcategoria + observação), usados na decisão da Nota e no checklist.
// Uso: <div data-quality-reasons data-categories='[{"id":1,"name":"Croqui","children":[{"id":2,"name":"…"}]}]'></div>
//      <button type="button" data-quality-add-reason="id-do-container">Adicionar outro motivo</button>
// Cada container começa com um motivo; a subcategoria vira obrigatória quando a categoria tem subcategorias.
const escape = (text) => String(text).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function addReason(holder) {
    const categories = JSON.parse(holder.dataset.categories || '[]');
    // `data-optional`: o motivo fica no mesmo formulário de outra ação (ex.: Salvar checklist); só o servidor o exige ao devolver.
    const required = holder.dataset.optional ? '' : 'required';
    const i = Number(holder.dataset.next || 0);
    holder.dataset.next = String(i + 1);

    const row = document.createElement('div');
    row.className = 'quality-reason';
    row.innerHTML = `
        <div class="d-flex gap-1 mb-1">
            <select class="form-select form-select-sm" name="reasons[${i}][category_id]" ${required}>
                <option value="">Categoria do motivo</option>${categories.map((c) => `<option value="${c.id}">${escape(c.name)}</option>`).join('')}
            </select>
            <button type="button" class="btn btn-sm btn-outline-danger" aria-label="Remover motivo"><i class="ri-delete-bin-line"></i></button>
        </div>
        <select class="form-select form-select-sm mb-1" name="reasons[${i}][subcategory_id]"><option value="">Subcategoria</option></select>
        <input class="form-control form-control-sm" name="reasons[${i}][observation]" maxlength="2000" placeholder="Observação deste motivo (opcional)">`;

    const [category, sub] = row.querySelectorAll('select');
    category.addEventListener('change', () => {
        const found = categories.find((c) => String(c.id) === category.value);
        sub.innerHTML = '<option value="">Subcategoria</option>' + (found ? found.children.map((s) => `<option value="${s.id}">${escape(s.name)}</option>`).join('') : '');
        sub.required = !holder.dataset.optional && !!(found && found.children.length);
    });
    row.querySelector('button').addEventListener('click', () => row.remove());
    holder.appendChild(row);
}

document.querySelectorAll('[data-quality-reasons]').forEach((holder) => addReason(holder));

document.addEventListener('click', (e) => {
    const add = e.target.closest('[data-quality-add-reason]');

    if (add) {
        const holder = document.getElementById(add.dataset.qualityAddReason);
        if (holder) {
            addReason(holder);
        }

        return;
    }

    // Painel de decisão da Nota (Aprovar | Rejeitar): um formulário por vez.
    const button = e.target.closest('#q-decision .decision-btn');

    if (button) {
        document.querySelectorAll('#q-decision .decision-btn').forEach((b) => b.classList.toggle('is-active', b === button));
        document.querySelectorAll('#q-decision .decision-pane').forEach((pane) => pane.classList.toggle('d-none', '#' + pane.id !== button.dataset.pane));
    }
});
