// Arrastar e soltar do sistema (<x-ops.dropzone>, docs/PADRAO_TELAS.md §9). Cada arquivo sobe sozinho pelo $wire.upload do
// Livewire, com barra de progresso; em propriedade array o Livewire acrescenta, em propriedade simples troca. O tipo é conferido
// aqui (o `accept` do campo não vale para o que é solto na área); tamanho e regra de negócio, no servidor (updatedX + @error).
// Reatividade: contador de arraste (sem piscar ao passar por cima do texto), arquivos arrastados na janela acendem todas as
// áreas da tela (`html.ops-dragging-files`), Ctrl+V cola arquivo/print com o mouse sobre a área, anel de progresso e "enviado".

if (!window.opsDropzoneDragWatch) {
    window.opsDropzoneDragWatch = true;
    let depth = 0;
    const root = document.documentElement;
    const hasFiles = (event) => [...(event.dataTransfer?.types || [])].includes('Files');
    const reset = () => { depth = 0; root.classList.remove('ops-dragging-files'); };

    window.addEventListener('dragenter', (event) => {
        if (!hasFiles(event)) return;
        depth += 1;
        root.classList.add('ops-dragging-files');
    });
    window.addEventListener('dragleave', (event) => {
        if (!hasFiles(event)) return;
        depth = Math.max(0, depth - 1);
        if (!depth) reset();
    });
    window.addEventListener('drop', reset);
    window.addEventListener('dragend', reset);
}

window.opsDropzone = window.opsDropzone || function (config) {
    const accepted = String(config.accept || '')
        .split(',')
        .map((type) => type.trim().toLowerCase())
        .filter(Boolean);

    const allowed = (file) => {
        if (!accepted.length) return true;
        const name = file.name.toLowerCase();
        const mime = (file.type || '').toLowerCase();

        return accepted.some((type) => (type.startsWith('.')
            ? name.endsWith(type)
            : (type.endsWith('/*') ? mime.startsWith(type.slice(0, -1)) : mime === type)));
    };

    let depth = 0;
    let doneTimer = null;

    return {
        over: false,
        hover: false,
        busy: false,
        progress: 0,
        current: '',
        error: '',
        done: 0,

        enter() {
            depth += 1;
            this.over = true;
        },

        leave() {
            depth = Math.max(0, depth - 1);
            if (!depth) this.over = false;
        },

        paste(event) {
            const files = [...(event.clipboardData?.files || [])];
            if (!files.length) return;
            event.preventDefault();
            // Print colado vem sem nome útil: dá um nome com data para aparecer na lista.
            this.send(files.map((file) => (file.name && file.name !== 'image.png')
                ? file
                : new File([file], `colado-${new Date().toISOString().slice(0, 19).replace(/[T:]/g, '-')}.png`, { type: file.type })));
        },

        pick() {
            if (!this.busy) this.$refs.input.click();
        },

        choose(event) {
            this.send([...event.target.files]);
            event.target.value = '';
        },

        drop(event) {
            depth = 0;
            this.over = false;
            this.send([...(event.dataTransfer?.files || [])]);
        },

        async send(files) {
            if (this.busy || !files.length) return;

            const list = config.multiple ? files : files.slice(0, 1);
            const refused = list.filter((file) => !allowed(file));
            const ok = list.filter((file) => allowed(file));

            this.error = refused.length
                ? `${refused.map((file) => file.name).join(', ')}: tipo não aceito aqui (${accepted.join(', ')}).`
                : '';

            if (!ok.length) return;

            this.busy = true;
            this.done = 0;
            clearTimeout(doneTimer);
            let sent = 0;

            for (const [index, file] of ok.entries()) {
                this.current = ok.length > 1 ? `${file.name} (${index + 1} de ${ok.length})` : file.name;
                this.progress = 0;

                // eslint-disable-next-line no-await-in-loop
                await new Promise((resolve) => {
                    this.$wire.upload(
                        config.model,
                        file,
                        () => { sent += 1; resolve(); },
                        () => {
                            this.error = `Não foi possível enviar ${file.name}. Confira o tipo e o tamanho e tente de novo.`;
                            resolve();
                        },
                        (event) => { this.progress = event.detail.progress; },
                    );
                });
            }

            this.busy = false;
            this.progress = 0;

            if (sent) {
                this.done = sent;
                doneTimer = setTimeout(() => { this.done = 0; }, 2200);
            }
        },
    };
};
