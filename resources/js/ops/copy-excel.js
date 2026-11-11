// "Copiar para Excel" das listas de acompanhamento: o componente manda `lists` = [[nota, [ordens]], …] e aqui vira texto para colar numa
// planilha (colunas por tabulação, linhas por CRLF; várias ordens na mesma célula, entre aspas e separadas por quebra de linha).
window.addEventListener('copyToExcel', (event) => {
    const text = (event.detail.lists || []).map((row) => {
        const cols = [...row];

        if (Array.isArray(cols[1])) {
            cols[1] = cols[1].length ? `"${cols[1].join('\r\n').replace(/"/g, '""')}"` : '';
        }

        return cols.join('\t');
    }).join('\r\n');

    const done = () => window.Livewire && window.Livewire.emit('getCopy', 'Dados copiados para área de transferência');

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done);
        return;
    }

    const area = document.createElement('textarea');
    area.value = text;
    document.body.appendChild(area);
    area.select();
    document.execCommand('copy');
    document.body.removeChild(area);
    done();
});
