// Proteção do `wire:loading` do Livewire 2 contra nó reaproveitado pelo morph.
//
// O Livewire guarda, quando o elemento nasce, cada `wire:loading.class|attr` do componente e lê o valor do atributo ao vivo a cada
// requisição. Se uma atualização reaproveita o nó para outro conteúdo (bloco @if sem wire:key: chips dos filtros que aparecem antes
// de um painel, estado vazio no lugar da tabela), o atributo some e a entrada fica no registro. Na requisição seguinte o Livewire
// quebra em startLoading (`null.split`): a mensagem fica presa, o carregamento não termina e as ações enfileiradas disparam em
// sequência (o "loop" das listas e dos dashboards ao filtrar e exportar).
//
// Depois de cada resposta, tira do registro as entradas cujo elemento saiu da página ou perdeu o atributo.
const alive = ({ el, directive }) => el.isConnected && el.hasAttribute(directive.rawName);

const prune = (component) => {
    if (Array.isArray(component.genericLoadingEls)) {
        component.genericLoadingEls = component.genericLoadingEls.filter(alive);
    }

    const byAction = component.targetedLoadingElsByAction;

    if (byAction && typeof byAction === 'object') {
        Object.keys(byAction).forEach((action) => {
            byAction[action] = (byAction[action] || []).filter(alive);
        });
    }
};

document.addEventListener('livewire:initialized', () => {
    if (!window.Livewire || !window.Livewire.hook) { return; }

    window.Livewire.hook('message.processed', (message, component) => prune(component));
});
