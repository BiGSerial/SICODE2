// Arrastar e soltar do sistema (<x-ops.dropzone>, docs/PADRAO_TELAS.md §9). Cada arquivo sobe sozinho pelo $wire.upload do
// Livewire, com barra de progresso; em propriedade array o Livewire acrescenta, em propriedade simples troca. O tipo é conferido
// aqui (o `accept` do campo não vale para o que é solto na área); tamanho e regra de negócio, no servidor (updatedX + @error).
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

    return {
        over: false,
        busy: false,
        progress: 0,
        current: '',
        error: '',

        pick() {
            if (!this.busy) this.$refs.input.click();
        },

        choose(event) {
            this.send([...event.target.files]);
            event.target.value = '';
        },

        drop(event) {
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

            for (const [index, file] of ok.entries()) {
                this.current = ok.length > 1 ? `${file.name} (${index + 1} de ${ok.length})` : file.name;
                this.progress = 0;

                // eslint-disable-next-line no-await-in-loop
                await new Promise((resolve) => {
                    this.$wire.upload(
                        config.model,
                        file,
                        () => resolve(),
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
        },
    };
};
