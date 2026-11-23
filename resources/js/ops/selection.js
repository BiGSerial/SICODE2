// Contador de seleção em lote das listas operacionais. Uso: <div x-data="opsSelection()"> … <input type="checkbox" data-ops-row> … <x-ops.selection-bar>.
// Conta no navegador (as caixas usam wire:model sem .live: o estado vai junto na próxima ação) e recontarem depois de cada resposta do Livewire (paginação, "selecionar todos").
window.opsSelection = window.opsSelection || function () {
    return {
        count: 0,
        init() {
            this.recount();
            // Livewire 3: o morph recria o componente Alpine; o hook é desfeito no destroy() (instância antiga fica sem $root).
            if (window.Livewire && window.Livewire.hook) { this._offHook = window.Livewire.hook('message.processed', () => this.recount()); }
        },
        destroy() { if (typeof this._offHook === 'function') { this._offHook(); } },
        recount() {
            if (!this.$root) { return; }
            this.count = this.$root.querySelectorAll('input[data-ops-row]:checked').length;
        },
        // "Marcar a página": marca/desmarca as caixas habilitadas e avisa o wire:model de cada uma (sem .live: sem requisição).
        togglePage(on) {
            this.$root.querySelectorAll('input[data-ops-row]:not(:disabled)').forEach((box) => {
                if (box.checked !== on) { box.checked = on; box.dispatchEvent(new Event('change', { bubbles: true })); }
            });
            this.recount();
        },
        pageChecked() {
            const boxes = this.$root.querySelectorAll('input[data-ops-row]:not(:disabled)');
            return boxes.length > 0 && this.count >= boxes.length;
        },
    };
};
