# Padrão da ficha da Nota (Buscar Nota/OV)

Tela: **Consultas → Buscar** (`/search`, `Reports\Search`, view `livewire/reports/search.blade.php`). Mostra o dossiê de **uma** Nota/OV: dados da nota, produção por atividade, D5, obra, viabilidades, cancelamentos, parciais e arquivos. Não é lista (não usa `ops-list`) nem dashboard analítico; usa as mesmas peças visuais de ambos. Plano geral: [PADRAO_DASHBOARDS.md](PADRAO_DASHBOARDS.md) (anatomia) e [PADRAO_LISTAS_OPERACIONAIS.md](PADRAO_LISTAS_OPERACIONAIS.md) (selos, datas, respiro).

## Anatomia (nesta ordem)

1. Wrapper `closure-dash my-panel report-search-page`.
2. **Hero** `mp-hero`: eyebrow, `<h1>`, subtítulo (com a nota, criação e atualização quando há resultado).
3. **Busca** `mp-filters filter-bar`: campo + botão; a busca vai na URL (`?s=`).
4. **Estado vazio** `<x-closure.empty-state>`: "Informe a Nota ou OV" (sem busca) ou "Nota/OV não encontrada".
5. **Seções** da ficha, uma por assunto, na ordem fixa: Dados da nota → Produção por atividade → D5 → Obra → Viabilidades → Cancelamentos → Arquivos.

## Regras

- **Sem CSS/JS inline.** O estilo da ficha está em `resources/sass/reports/_search.scss` (prefixo `.rs-*`, escopo `.report-search-page`). Nada de `style=""` novo; `cursor` e cor por classe.
- Selo, data e valor por `<x-ops.badge>`, `<x-ops.date>`, `<x-ops.money>`; ausência é "—".
- Texto nunca colado na borda (conteúdo em `.mp-panel-body`).
- A janela "Análise técnica" (`components.historic.analises`) mostra cada campo como cartão (rótulo em cima, valor embaixo) e SIM/NÃO como selo.
- Seção pesada carrega sob demanda (já há `loadHistorico`); não acrescentar relação ao `findNote` sem medir.

## Situação da migração

| Parte | Estado |
|---|---|
| Wrapper, hero, busca, estado vazio | Feito |
| CSS inline → SASS compartilhado | Feito (copiado sem alterar as regras das seções) |
| Janela Análise técnica (cartões, NE, Meio Ambiente) | Feito |
| Seções da ficha em componentes Blade, `<x-ops.*>` e fim dos `style=""` (≈10 `cursor:pointer`) | **Pendente** |
| ~10 modais Livewire embutidos: avaliar abrir sob demanda | **Pendente** |
| `findNote` com 20+ relações: medir e dividir por seção | **Pendente** |
| Conferência no navegador | **Pendente** |
