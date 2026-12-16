// Clique no número da nota/ordem (`.copy-text[data-value]`) copia o valor e mostra o toast (`torrada`) sem chamar o servidor.
// Delegado no documento: continua funcionando depois de cada atualização do Livewire. Só dentro de `.ops-list`.
document.addEventListener('click', (event) => {
    const cell = event.target.closest('.ops-list .copy-text');
    if (!cell || event.target.closest('a, button, input')) { return; }

    const value = cell.getAttribute('data-value');
    if (!value) { return; }

    // Aviso só no navegador (mesmo evento `torrada` do layout): emitir `getCopy` ao Livewire fazia uma ida ao servidor e um novo
    // render da lista inteira a cada clique, sem que nenhum dado mudasse.
    const done = () => window.dispatchEvent(new CustomEvent('torrada', {
        detail: { status: 'success', menssage: `Valor "${value}" copiado para a área de transferência.` },
    }));

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(value).then(done);
        return;
    }

    const area = document.createElement('textarea');
    area.value = value;
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    document.body.removeChild(area);
    done();
});

// Botão que copia um texto pronto (`[data-ops-copy="…"]`, ex.: "Copiar acesso" do usuário). Copia no próprio clique, sem ida
// ao servidor: em http (servidor interno) o navegador só libera a cópia dentro do gesto do usuário.
export function opsCopyText(text, message = 'Copiado para a área de transferência.') {
    const done = () => window.dispatchEvent(new CustomEvent('torrada', { detail: { status: 'success', menssage: message } }));

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done);
        return;
    }

    const area = document.createElement('textarea');
    area.value = text;
    area.setAttribute('readonly', '');
    area.style.position = 'fixed';
    area.style.opacity = '0';
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    document.body.removeChild(area);
    done();
}

document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-ops-copy]');
    if (!button) { return; }

    event.preventDefault();
    opsCopyText(button.getAttribute('data-ops-copy') || '', button.getAttribute('data-ops-copy-message') || undefined);
});
