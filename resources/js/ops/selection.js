// Contador de seleção em lote das listas operacionais. Uso: <div x-data="opsSelection()"> … <input type="checkbox" data-ops-row> … <x-ops.selection-bar>.
// Conta no navegador (as caixas usam wire:model.defer) e recontarem depois de cada resposta do Livewire (paginação, "selecionar todos").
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
    };
};
