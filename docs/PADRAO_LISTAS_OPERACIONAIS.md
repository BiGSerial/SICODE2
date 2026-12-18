# Padrão de listas operacionais (telas de trabalho)

> Guia geral de telas (botões, ícones, cores, modais, checklist): `docs/PADRAO_TELAS.md`.

**Referência: Despacho → Lista para Pagamento** (`App\Http\Livewire\Dispatchs\Payment\Main`, view `livewire/dispatchs/payment/main.blade.php`). Uma lista operacional é onde alguém **trabalha em cima de linhas** (atribuir, despachar, conferir), diferente de uma dashboard, que responde perguntas com gráficos ([PADRAO_DASHBOARDS.md](PADRAO_DASHBOARDS.md)). Visual, tokens e wrapper são os mesmos da Home; o que muda é a anatomia, feita para velocidade de leitura e de ação.

Toda lista operacional nova, e toda lista antiga que for mexida, segue este padrão. Selos, datas, valores, cor de linha, filtros e paginação **são os mesmos componentes em todas as telas**: tamanho, raio, peso e cor não se redefinem por tela.

Já no padrão: Despacho → Lista para Pagamento (`Dispatchs\Payment\Main`), a da parceira (`Dispatchs\Payment\PartnerMain`, valor = MOA aberto) e Serviços → Lista de Pagamento (`Services\Payment\Main`, ação "Assumir"). As três dividem filtros e "limpar tudo" no trait `Concerns\WithNoteListFilters` e o `PaymentListRowPresenter` (perfis `dispatch`, `partner`, `service`); Despacho e parceira dividem também o memo de bloqueio (`Payment\Concerns\HasPaymentListFilters`). Copiar a nota/ordem é **só pelo ícone** `<x-ops.copy :value>` (já embutido no `<x-ops.note>`; comportamento global em `resources/js/ops/copy.js`, `[data-ops-copy]`, em qualquer tela): clicar no número ou num selo (RI, D5, prioridade, revisão) abre o detalhe, nunca copia. Não use mais `.copy-text`/`data-value` nem script de cópia na view.

## 1. Camadas

| Camada | Regra | Na Lista para Pagamento |
|---|---|---|
| Componente Livewire | Estado da tela (busca, tipo, atalhos, seleção), consulta paginada e ações. Sem HTML, sem regra de cor. | `Dispatchs\Payment\Main` |
| Filtros | Trait `WithListFilters`: o componente só declara os filtros e de onde vêm as opções. | `listFilterDefinitions()` / `listFilterOptions()` |
| Apresentador da linha | Transforma o model na linha pronta, já com tom semântico. A view só desenha. | `Services\Payment\PaymentListRowPresenter` |
| Regras de cor | Prazo e situação da linha vêm de classes únicas, nunca de `if` na view. | `Support\Ops\Deadline`, `Support\Ops\RowState` |
| Componentes Blade | `<x-ops.*>`: hero, busca, segmentado, atalho, filtros, chips, selo, data, valor, legenda, paginação, barra de seleção. | `resources/views/components/ops/` |
| JS | Alpine registrado em `resources/js/ops/` (`opsFilterPanel`, `opsSelection`). Sem `<script>` em Blade. | `filter-panel.js`, `selection.js` |
| CSS | Um SCSS, escopo `.ops-list`, tokens `--mp-*`. Sem `<style>` em Blade nem CSS por tela. | `resources/sass/ops/_ops.scss` |
| Excel | Job na fila `exports` com `SystemNotification`, lendo os mesmos filtros da tela. | `ExportDispatchPaymentJob` |

## 2. Anatomia (nesta ordem)

Wrapper obrigatório: `<div class="closure-dash my-panel ops-list" x-data="opsSelection()">`.

1. **Hero** `<x-ops.hero eyebrow title subtitle :updated-at>`: título em minúsculas com a primeira maiúscula, uma frase dizendo para que serve a tela. Ações globais no slot: `<x-ops.legend />` e `Exportar Excel` (`btn btn-light btn-sm btn-dash`).
2. **Ferramentas** `<section class="ops-toolbar">`, em linhas:
   - Linha 1: `<x-ops.search>` (sempre `wire:model.debounce.500ms`), `<x-ops.segmented>` para o tipo, `<x-ops.toggle>` para atalhos liga/desliga, "Limpar tudo" à direita quando houver critério.
   - Linha 2: `<x-ops.filters :payload="$this->listFilterPayload()" />`.
   - Linha 3 (só com filtro ativo): `<x-ops.chips :chips="$this->listFilterChips()" />`.
3. **Painel** `<section class="mp-panel">`: `mp-panel-head` (título, contagem de registros, "Atualizando…" via `wire:loading.delay`) → barra de carregamento → tabela → `<x-ops.pager>`.
4. **Estado vazio** `<x-closure.empty-state>` com texto que diz o que fazer; com critério ativo, botão "Limpar filtros".
5. **Barra de seleção** `<x-ops.selection-bar>` (dentro de `wire:ignore`), que só aparece com linhas marcadas. É o lugar das ações em lote ("Atribuir selecionadas", "Exportar selecionadas").

## 3. Tabela e cor da linha

**Cabeçalho fixo:** a tabela da lista fica em `<div class="ops-table-wrap">` (com `ops-table` ou `mp-table`), nunca em `table-responsive`, que cria área de rolagem própria e impede o cabeçalho de fixar. Há teste que barra.

- Uma tabela `.ops-table` com `colgroup` de larguras fixas (somar no máximo ~1.460 px para caber num monitor de 1920 sem rolagem lateral), sem altura máxima (a rolagem vertical é só a da página, nunca uma segunda barra dentro do painel; só há rolagem lateral se a tabela não couber), centralizada, texto de nome alinhado à esquerda (`is-left`).
- **Largura:** as larguras do `colgroup` são o mínimo de cada coluna; `resources/js/ops/table-fit.js` reparte a sobra entre elas (proporcional) para a tabela ocupar toda a área do painel em monitor largo, e some sozinho quando não há sobra (aí vale a rolagem lateral). Não crie coluna "curinga" nem CSS por tela para isso.
- Primeira coluna: caixa de seleção com `data-ops-row` e `@change="recount()"`. Última coluna: **ação como botão** (`btn btn-primary btn-sm ops-action`, ícone + verbo), nunca ícone solto.
- Rodapé `tfoot` com totais da página quando houver valor somável.
- **Cor da linha = situação**, fonte única `RowState` (a legenda `<x-ops.legend>` lê dela). A linha ganha uma barra de acento à esquerda e um fundo suave (`ops-row-{estado}`); linha livre fica branca.

| Situação | Cor | Significado |
|---|---|---|
| `free` Livre | branca | Sem atividade aberta; pode ser atribuída |
| `assigned` Com usuário | azul | Atribuída a um usuário, em andamento |
| `stack` Na pilha | âmbar | Na pilha da empresa, ainda sem usuário |
| `done` Concluída | verde | Concluída há menos de 24 h; aguardando SAP |
| `late` SAP pendente | vermelha | Concluída há 24 h ou mais sem o SAP atualizar, ou informe rejeitado |

**Atalhos "SAP pendente" e "Não atribuídos" (Medição e Fiscalização):** contam e filtram pela COR da linha, com o mesmo avaliador que pinta a tela (`Concerns\WithRowStateShortcuts`): "SAP pendente" = linha vermelha por SAP pendente; "Não atribuídos" = linha livre (branca). O índice de situação de todas as linhas do recorte fica em cache de 60 s por recorte e usuário; o filtro entra antes de paginar e o Excel leva as mesmas linhas. Regra SQL paralela é proibida (divergia da tela: medição/fiscalização confirmada e vermelha fora da conta; linha concluída contada como livre).

Outra lista com outra regra de situação **mapeia para estas cinco**; não cria cor de linha nova.

## 4. Selos, datas e valores (iguais em toda tela)

Tom semântico único: `green` (ok/concluído), `blue` (informativo/em andamento), `amber` (atenção), `red` (problema/vencido), `teal` (identidade/categoria), `muted` (neutro). Mesmos tons do `closure-dash` (`closure/_tones.scss`).

- **Selo** `<x-ops.badge tone label icon hint sm mono>`: 22 px de altura (`sm` = 18 px), pílula, 800. `mono` para códigos curtos (status de operação do SAP). Sempre `hint` explicando o que é.
- **Nota/OV** `<x-ops.note :note :kind :tone :hint :sub>`: número simples, ou dentro do selo com `kind="d5"` / `kind="ri"` (RI usa o mesmo selo do 1º ciclo da D5: azul; 2º ciclo verde; despachada cinza).
- **Etiqueta do informe** `<x-ops.informe-tag :id :partial :scopes compact :codes>`: duas linhas. Em cima, segmentos coloridos que se esticam na largura: tipo (FINAL verde / PARCIAL amarelo) + escopo (Rede azul, Ligação amarelo, Geral azul claro); embaixo, em branco, o número do informe. Nas listas use `compact` (siglas F, P, R, L, G) na coluna **Tipo**, e não repita o número sob a nota. Na linha do tempo de Produção do search a etiqueta usa `codes` (RI teal, D5 azul, P, F) e, sem informe, a linha de baixo fica em branco. Só use `<x-ops.note :informe :parcial>` onde a lista não tem coluna de tipo. Nunca `Informe #…` em texto solto (`ops-sub`).
- **Data** `<x-ops.date :date :tone time hint>`: sempre `dd/mm/aaaa` (hora opcional em segunda linha). Tom `muted` = só informação, sem fundo; qualquer outro tom ganha fundo e cor. Sem data mostra "—".
- **Valor** `<x-ops.money :value signed>`: `R$ 1.234,56`, algarismos tabulares; `signed` pinta negativo de vermelho e positivo de verde (saldo).
- **Ausência** é sempre "—" (`.ops-empty`), nunca vazio, `---` ou `----`.

Cor por prazo vem de `Deadline`, nunca de `if` na view:

| Regra | Função | Faixas |
|---|---|---|
| Dias para vencer | `Deadline::remaining($dias, $avisoAte = 15)` | vencido vermelho; até `$avisoAte` dias âmbar; acima verde |
| Idade do que envelhece | `Deadline::age($dias, $okAte = 14, $avisoAte = 20)` | até 14 verde; até 20 âmbar; acima vermelho |

Prazos da Lista para Pagamento: **ADS** = idade (14/20); **Vencimento** = dias para vencer (15); **Fiscalizado** da Parcial = fiscalização + 5 dias, dias para vencer com aviso abaixo de 5 (o Informe Final mostra a data sem cor); Informe e Final OP20 são informativos. O texto do tooltip da data diz a regra.

### 4.1 Gramática da linha (decidida em 17/12/2026; piloto: D5 aguardando resolução)

Decisão e análise: `docs/decisoes/LISTA_GRAMATICA_DA_LINHA.md`. Vale para toda lista nova ou alterada.

1. **Duas linhas no máximo por célula**: principal (0,86rem) e apoio (0,72rem, cinza), cada uma numa linha só, cortada com reticências e com o texto inteiro no `title`. Use `<x-ops.cell :sub="…">principal</x-ops.cell>` (o `sub` aceita slot). A linha da tabela fica sempre com a mesma altura.
2. **Nada sai da célula**: o CSS limita todo conteúdo à largura da coluna; se a tabela não cabe, ela rola na horizontal. Nunca sobrepõe, em nenhuma resolução ou zoom.
3. **Pares na mesma coluna** quando um dado qualifica o outro (nota → rubrica, empreiteira → motivo, etapa → tempo nela, pessoa → status) ou quando são do mesmo tipo e se comparam (despacho / retorno). Cabeçalho "A · B". **Não juntar** carimbo de informe com ordem (cada um na sua coluna), nem dois dados que o usuário filtra ou ordena separadamente sem oferecer a ordem no seletor.
4. **Alinhamento à esquerda** para texto, nota e data, com o `th` na mesma borda (`is-left`); seleção e ação nas pontas.
5. **Um selo forte por célula.** Estado secundário é `<x-ops.state tone>` (ponto + texto; clicável quando abre algo). Marca extra pequena (Passivo) vai ao lado do selo principal.
6. **Sem repetição**: não mostrar o que a cor já diz (ciclo da D5), o status que repete a etapa, "—" junto de "Não atribuído", nem o título da tela de novo no painel (o painel mostra a quantidade). Explicação longa vai no `title` do cabeçalho.
7. **No Excel, cada dado na sua coluna**: o que a tela junta numa célula (D5 · Nota, Empreiteira · Motivo, Despacho · Retorno, Etapa · Tempo, nome · status · empresa) sai em colunas separadas, com data e hora completas. A tela mescla, a exportação separa; mudar o desenho da linha nunca muda as colunas do Excel.

## 5. Filtros centralizados (`WithListFilters`)

Nenhum filtro é componente Livewire à parte (o `components.filter.filter` legado custa um roundtrip por filtro, guarda estado em `$_SESSION` e não vai para a URL). No padrão:

```php
use WithListFilters;

protected $queryString = [/* … */ 'filters' => ['except' => [], 'as' => 'f']];

protected function listFilterDefinitions(): array
{
    return [
        'region'   => ['label' => 'Região'],
        'regional' => ['label' => 'Regional', 'depends' => ['region']],
    ];
}

protected function listFilterOptions(): array
{
    return [
        'region'   => $this->rememberFilterOptions('region', fn () => /* [['v' => 'Sul', 'l' => 'Sul']] */),
        'regional' => $this->rememberFilterOptions('regional', fn () => /* [['v' => 'X', 'l' => 'X', 'p' => ['region' => 'Sul']]] */),
    ];
}
```

- `$filters` (`key => [valores]`) vai para a URL (`?f[region][0]=Sul`), então a tela é compartilhável e sobrevive ao F5. Leia com `$this->filterValues('region')`.
- **Cascata genérica**: `depends` + `p` nas opções. A opção só aparece se, havendo pai marcado, o valor-pai dela estiver entre os marcados. O JS descarta o que saiu do escopo e o servidor revalida (`normalizeFilters`): valor ou chave desconhecidos nunca chegam à consulta.
- **Uma chamada só**: a seleção fica pendente no navegador (`opsFilterPanel`) e vai ao servidor ao fechar o menu (`applyListFilters`). O painel é `wire:ignore`; o servidor avisa a seleção final pelo evento `ops-filters` (chip removido, "limpar").
- Opções em cache de 10 min (`rememberFilterOptions`), por escopo (`listFilterCacheScope`).
- Aplicar filtro volta à página 1 e zera a seleção em lote.
- Para a consulta ler os filtros sem `$_SESSION`: `NoteFilter::filter($busca, $grupo, $this->filters)`. O Job de exportação continua recebendo os mesmos parâmetros.

## 6. Desempenho

- **Busca**: `debounce.500ms`. Sem o modificador, cada tecla vira uma requisição (o `bounce` antigo não existe no Livewire 2).
- **Trabalho por linha uma vez só**: avaliações caras (bloqueio, pilha da empresa) ficam em memo por requisição (`rowDispatchState`), zerado a cada render. Antes eram 3 avaliações por linha (tela, "selecionar todos", verificação do mestre).
- **Dados de cabeçalho em cache curto** (data da última atualização, `Bancoupdate`): 60 s.
- Carregamento percebido: após ~200 ms a tabela dá lugar ao esqueleto (`<x-ops.skeleton wire:loading.delay.class.remove="d-none" class="d-none">` + `wire:loading.delay.class="d-none"` na tabela); respostas rápidas não piscam.
- Seleção em lote conta no navegador (`opsSelection`); só vai ao servidor quando se age.
- Filtro por coluna indexada; opção de filtro com contagem por opção só se for agregada numa consulta (não uma por opção).
- Meça antes de mexer: o Debugbar da stack Orca mostra as consultas; o alvo é **consultas por linha ≈ 0** (carregar relações por `with`/`load` depois da paginação).

## 7. Como migrar outra lista

1. Wrapper `closure-dash my-panel ops-list` e `x-ops.hero`; apague o `<style>` e o `list-shell-style`.
2. Troque os `@livewire('components.filter.filter')` pelo trait `WithListFilters` + `<x-ops.filters>`; leve `filters` para o `$queryString` e passe `$this->filters` para a consulta e para o Job do Excel.
3. Crie o apresentador da linha (ou leve o `@php` da view para uma classe) e devolva tons, não classes Bootstrap (`text-bg-*`, `table-danger`).
4. Mapeie a situação da linha para `RowState`; prazos para `Deadline`.
5. Troque selos, datas, valores e "sem dado" pelos componentes `<x-ops.*>`.
6. Troque `x-showselected`/botão de lote pela `<x-ops.selection-bar>`; troque a paginação por `<x-ops.pager>`.
7. Rode o Pest da tela, `npm run build` e confira no navegador (tela larga e estreita) antes de dar como pronta.

## 8. Checklist de PR

- [ ] Wrapper `closure-dash my-panel ops-list`; hero → ferramentas → painel → paginação.
- [ ] Sem `<style>`, `<script>`, `style=""` de layout nem classe `text-bg-*`/`table-*` na view.
- [ ] Filtros pelo `WithListFilters`, na URL; nenhum `@livewire('components.filter.filter')`.
- [ ] Busca com `debounce`; nenhuma requisição por tecla.
- [ ] Cor de linha só por `RowState`; cor de prazo só por `Deadline`.
- [ ] Selos, datas e valores só pelos `<x-ops.*>`; ausência é "—".
- [ ] Ação de linha é botão com verbo; ação em lote na barra de seleção.
- [ ] Estado vazio com texto e, se houver critério, "Limpar filtros".
- [ ] Excel por Job lendo os mesmos filtros.
- [ ] Sem N+1 por linha (medido); avaliações caras em memo.
- [ ] Testes (Pest) para as regras de cor/filtro novas e `OperationalListPatternTest` verde.
- [ ] Conferida no navegador, em tela larga e estreita.

## 9. Anti-padrões

- Cor de linha ou de prazo calculada na view (`@php if ($dias > 20) …`).
- Selo, data ou valor desenhados à mão (`<span class="badge text-bg-…">`, `number_format` solto).
- Filtro como componente Livewire próprio, estado em `$_SESSION`, ou um roundtrip por filtro.
- `wire:model` de busca sem `debounce`.
- Ícone solto como ação de linha.
- Tooltip com código interno (`production_assigned_to_user`) em vez de texto em português.
- Tabela sem `colgroup`, ou que obriga rolagem lateral num monitor de 1920.

## 10. Lista de controle (variante)

Lista de **acompanhamento** do que já foi despachado (ex.: Despacho → Controle de Pagamento, `Dispatchs\Payment\Stack`). Usa a mesma base (componentes `<x-ops.*>`, `WithListFilters`, esqueleto, paginação, seleção em lote), mas **não pode ser confundida com a lista operacional**, onde se despacha:

- **Wrapper** `closure-dash my-panel ops-list ops-control`; hero em índigo (`ops-hero--control`), eyebrow "Controle · {atividade}", selo "Lista de controle" e botão para a lista operacional da atividade.
- **Painel de situação** (`<x-ops.stat>`) logo abaixo do hero, discreto: contagem por status. Os cartões são filtros (`toggleStatus`) e contam no mesmo recorte da lista, sem o filtro de status. Analítico só aqui; nada de gráfico pesado.
- **Cor de linha só para prioridade e para a finalizada que aguarda o SAP.** A situação vive no selo de **Status** (`Tone::forProductionStatus`). A linha ganha **prioridade** (barra e fundo vermelhos suaves, `ops-row-priority`) e, desde 2026-12-03, a cor da **finalizada que ainda aguarda o SAP**: verde até 24 h ("Aguardando SAP", `ops-row-done`) e vermelha depois ("SAP pendente", `ops-row-late`), com o selo `<x-ops.sap-control-badge>` sob o Status.
- **Finalizadas que aguardam o SAP ficam no controle** (`App\Support\Ops\ControlSapWaiting`): o controle mostra o que já mostrava (abertas, ou não confirmadas) MAIS as finalizadas pela MESMA regra da pilha do usuário: Medição/Fiscalização/Publicação = operação 0050/0030/0020 ainda não confirmada em todas as ordens do informe (`ReportSapPending`); atividades por nota = SAP igual ao da atribuição e nota na condição da pilha da atividade (`SapUnchanged`; no Desenho também a finalizada em Análise de Projeto). RI, D5, Parcial e status 98/99 (e, por ora, 29) não esperam o SAP. A consulta usa `ControlSapWaiting::scope()`; a view recebe `sapByProduction` (`ControlSapWaiting::badges()`, uma consulta por página).
- **Comandos em dropdown** são o jeito do controle: "Ações em massa" (com a explicação de cada ação sob o nome, e "Forçar e ignorar a pausa") no painel e na barra de seleção, e o menu "⋮" por linha. Ação de linha é menu, não botão de despacho.
- **Filtros refletem a origem.** Clicar numa pessoa na Ocupação (menu lateral) dispara `filterUser`: o filtro "Usuário" fica marcado, aparece o chip e a URL (`f[user][0]=…`) muda. "Limpar filtros" (`clearAllCriteria`) zera filtros, busca, tipo e prazo; o chip individual remove um filtro só.
- **Uma consulta só** (`controlQuery()`) para lista, Excel e contagem dos cartões, para nunca divergirem. O Excel respeita os filtros (antes exportava tudo).
- **Sem subcomponente por linha.** Re-atribuir e Remover despacho são métodos do próprio componente (`askReattribute`/`confirmReattribute`, `askRemove`/`confirmRemove`), com a regra em `Services\Production\ProductionActions` (os subcomponentes `production.actions.*` das outras listas usam a mesma classe). Cada ação confere se a Production é visível naquele controle antes de agir e confirma por `chave` (hash do id) guardada em `pendingProductionId`.
- **Desempenho medido** (100 linhas, mesma base): de ~8,4 s e ~12.900 consultas para ~0,4 s e ~40 consultas. Causas: feriados lidos um a um para cada dia do prazo (`MeasurementDeadlinePolicy` agora lê o conjunto uma vez), 200 subcomponentes serializando a Production inteira, `Note` carregada por linha no escopo do informe, 2 consultas jurídicas por linha (agora 2 no total) e a mesma regra de `system_settings` lida por linha (memo por requisição web em `SystemSetting::getValue`).

## 11. Modais

**A regra é a de `docs/PADRAO_TELAS.md` §8** (sempre `<x-ops.modal>` aberto por estado, sem `data-bs-toggle="modal"`, sem
`showModal`/`hideModal`, sem modal sobre modal) e, para arquivos no modal, §9 (`<x-ops.files>`, `<x-ops.dropzone>`, carrossel
que fecha só ele). Aqui fica só o desenho que o `<x-ops.modal>` já entrega (SCSS global `resources/sass/ops/_modal.scss`):

- **Cabeçalho** em degradê (mesmo do hero) com o `eyebrow` (o assunto ou a nota/ordem) e o título; fechar com o X branco.
- **Corpo** sobre fundo claro: explicação em `.ops-modal-note`; blocos em `.ops-modal-box`; informação em `.ops-modal-card`
  (cabeçalho no tom do assunto, corpo, `.ops-modal-meta` com data, pessoa e atividade); campos com `form-label`.
- **Rodapé** branco: "Fechar"/"Cancelar" (`btn-outline-secondary`) à esquerda da ação principal (`btn-primary`, ícone + verbo).
- **Cadastro com vários assuntos** é um modal só, com `<x-ops.modal-tabs>` (seção no estado do servidor) e blocos
  `ops-modal-box`. Referência: `Admin\Company\Action\Update`.
- Sem `<style>`/`<script>` na view do modal: estilo no SCSS e comportamento em `resources/js/ops/`.
- Modais antigos ainda no Bootstrap (`<div class="modal fade ops-modal">` aberto por `data-bs-toggle` ou `showModal`) estão
  nas listas de exceção do teste e saem conforme as telas são mexidas.

## 12. Tokens (CSS centralizado)

- **Um arquivo de verdade:** `resources/sass/ops/_tokens.scss` guarda toda cor, degradê, sombra e raio dos componentes `ops-*` como variáveis `--ops-*` (escopo `.ops-list` e `.ops-modal`). `_ops.scss` (telas) e `_modal.scss` (modais) **não têm cor literal**: só `var(--ops-*)`. Mudar o visual de todas as listas e modais = editar o `_tokens.scss`.
- **Tons semânticos** (`green|blue|amber|red|teal|muted`) continuam em `closure/_tones.scss`; a cor da linha por situação é `--ops-row-*` (e `--ops-row-priority` no controle).
- **Regra de PR:** nada de `#hex`, `rgb()` ou `style="…"` de cor/cursor em view ou SCSS de lista. Precisa de uma cor nova? Crie o token em `_tokens.scss` com nome pelo papel (`--ops-warn-bg`), não pela cor. Utilitários prontos: `.ops-clickable` (cursor de mão em selo/valor que abre algo) e `.ops-row-actions` (dropdown da linha sem ser cortado).
- Único `style` aceito: o que carrega **dado** da view (largura de coluna do `colgroup`, `--w` do esqueleto).

## 13. Datas com prazo (regra para toda lista)

Data que antes pintava a **célula inteira** (`text-bg-*`, `table-*`, fundo por prazo) passa a ser sempre o selo `<x-ops.date>`, com o tom vindo de `Deadline` (`remaining` para "dias para vencer", `age` para idade) ou de uma regra da atividade escrita no apresentador/componente, nunca na view. A célula fica neutra; só o selo tem cor. Data informativa (sem prazo) usa o mesmo componente com tom `muted`. O texto do tooltip (`hint`) diz a regra.

### Vencimento da atividade no banco (`DueWindow`): ordenar, filtrar e contar

Lista com prazo parametrizado (Medição, Fiscalização…) **não** apresenta a lista inteira em PHP para filtrar por prazo. O vencimento só cresce com a data base (início da contagem), então `App\Services\Ops\DueWindow` calcula, uma vez por requisição e com a regra da parametrização (dias, úteis ou corridos, feriados do estado), as **datas de corte** de cada faixa e o SQL só compara datas:

- **Atalhos** No prazo · Vencendo · Vencidos (`<x-ops.due-toggles>`) e **cartões** (`<x-ops.due-stats>`, no padrão `x-ops.stat`) ligam e desligam independentes, combináveis (`prazos`, na URL `prazo[]`). Os cartões contam o recorte atual sem o filtro de prazo (uma consulta, cache de 60 s por recorte).
- **Ordenação** pelo título "Vencimento" (`<x-ops.sort-th>`): crescente → decrescente → ordem padrão (`sortDue`, na URL `venc`); sem prazo por último.
- **Desempate** sempre pelo id (oculto), para as linhas não trocarem de lugar quando o resto empata.
- O componente usa o trait `WithDueWindow` e diz a regra (`dueWindow()`) e o desempate (`dueTieColumns()`); o apresentador da linha usa `DueWindow::due()`, a mesma regra do SQL (há teste que compara as duas faixa a faixa).

| Lista | Regra | Base |
|---|---|---|
| Lista para medição (Despacho) e Lista de pagamento (Serviços) — `MeasurementDueWindow` | `payment.accompany_deadline` (Parcial/Final) | Parcial: aprovação do engenheiro · Final: entrega da ADS (tácita: entrega da tácita); a nota entra pelo informe mais urgente |
| Lista para fiscalização (Despacho) — `SupervisionDueWindow` | despacho fiscal + fiscalização de `post_work_process.limits` (padrão 2 + 3 dias úteis) | informe (ou ADS, se `start_basis` = ads_delivery); Parcial: informe da Parcial; D5 de 2º ciclo sem prazo |

Medido (dev): ordenar/filtrar não custa mais que a lista sem vencimento; os cartões, ~0,15 s. Se um filtro de base da lista for lento, o custo é dele, não do vencimento.

### Linha de baixo da data: sempre legível (`DateLabel`)

Toda data com contagem é o `<x-ops.date>` (data em cima, texto pequeno embaixo); o texto sai de `App\Support\Ops\DateLabel`, nunca é montado na view:

| Sentido | Como chamar | Texto |
|---|---|---|
| Há quanto tempo (despacho, atribuição, informe, ADS, status) | `:since="$dias"` ou `since` (calcula da data) | "hoje", "1 dia", "12 dias" |
| Quanto falta (a data é o vencimento) | `due` (calcula da data) ou `:left="$diasQueFaltam"` (+ `business` para dias úteis) | "faltam 12 dias", "falta 1 dia útil", "vence hoje", "3 dias vencidos" |

Proibido: "12 d", "dia(s)", número negativo, ou **dias consumidos do prazo embaixo da data de vencimento** (era o caso de Desenho, Pré-análise, Levantamento: "31" sob o vencimento não diz se falta ou passou). `sub` fica só para texto que não é contagem ("D5"). O `<x-ops.badge-stack>` foi removido.

### D5: conclusão da D5 pela parceira como marco do prazo (Fiscalização e Medição do 2º ciclo)

Desde 2026-12-03 a D5 tem prazo, contado da data em que a **parceira concluiu a D5** (`five_notes.completed_at`, gravada ao concluir a D5), nunca do informe. O ciclo é o da própria atividade, parametrizado:

- **Fiscalização (Lista e Controle):** D5 do informe ainda não fiscalizada e D5 passiva. Regra = vencimento da Lista para Fiscalização (despacho fiscal + fiscalização do Processo Pós-Obra, `post_work_process.limits`, úteis ou corridos — `SupervisionDueWindow`). A coluna "Informado em · D5" (lista) / "Informe · D5" (controle) mostra a conclusão; o vencimento (lista) ou o selo de prazo (controle) contam dela; a dica diz o vencimento e quantos dias a D5 levou da conclusão até o despacho. `SupervisionDueWindow::baseSql` usa a mesma base, então atalhos, cartões e ordenação contam a D5 igual à linha. Classe: `App\Services\Supervision\D5SupervisionDeadline`.
- **Medição: só o 2º ciclo** (D5 já fiscalizada, retorno para liberar a carta — `FiveNote::isEligibleForPaymentReturn()`). Regra = o mesmo ciclo do Informe Final (`payment.accompany_deadline.final`), contado da conclusão da D5 (`PaymentAccompanyRowPresenter::d5Deadline`). A coluna da ADS mostra a conclusão ("conclusão D5", cinza: a ADS não conta); o vencimento tem cor e entra nos atalhos (`MeasurementDueWindow`, inclusive a D5 de 2º ciclo sem informe). O 1º ciclo continua pela ADS. Vale para a Lista para Medição (Despacho e Serviços), o Controle de Medição e o Excel da lista.
- D5 sem data de conclusão: sem prazo ("—"). Excel do Controle de Fiscalização: conclusão, vencimento, dias restantes e dias da conclusão ao despacho em colunas próprias.

### Data + dias nas telas de controle: `<x-ops.age>`

Em toda tela de **controle** (stack), a coluna que diz "há quanto tempo" (despachado, atribuído, informado) é o selo `<x-ops.age>`: a data em cima, os **dias corridos** embaixo ("N d") e o tom do prazo. Não se escreve `<x-ops.date ... :sub="$dias . ' d'">` à mão nem se calcula o tom na view.

| `rule` | O que mede | Verde | Âmbar | Vermelho |
|---|---|---|---|---|
| `dispatch` | Despachado há N dias | até 21 | até 30 | acima |
| `assigned` | Atribuído ao responsável atual há N dias | até 7 | até 9 | acima |
| `informed` | Informado há N dias | até 5 | até 8 | acima |

```blade
<td><x-ops.age :date="$row['dispatchAt']" rule="dispatch" /></td>
<td><x-ops.age :date="$row['attAt']" :days="$row['attDays']" rule="assigned" /></td>   {{-- :days = já calculado pelo apresentador --}}
```

- As faixas moram em `App\Support\Ops\ControlAge::RULES` (cor por `Deadline::age`); o tooltip diz a regra em português. Uma tela com faixa própria passa `:ok` e `:warn`; faixa nova que valha para várias telas entra em `ControlAge`, nunca em `@php`.
- Prazo que **vence** (dias que faltam) continua sendo `Deadline::remaining` com `<x-ops.date>` (ex.: Vencimento, Prazo da medição); `<x-ops.age>` é só para o que **envelhece**.
- Sem data aparece "—". O teste `ControlAgeTest` falha se uma coluna de despacho ou atribuição de um `stack` voltar a ficar sem cor.

### Acompanhamento de Serviços (a fila do usuário): `IsActivityAccompanyList`

O **Acompanhamento** (`services.accompany`) é a fila de trabalho do próprio usuário: as Notas/OVs que ele assumiu ("Assumir" na lista da atividade manda a nota para cá) e ainda não concluiu. Ele segue a anatomia das listas operacionais (hero → ferramentas → abas → painel → paginação) e tem o mesmo comportamento em todas as atividades "por nota": Análises (e Desenho), Pré-análise, Cadastro, Incorporação e Fluxo Reverso.

- **Uma base, um perfil por atividade.** O componente da atividade só usa `IsActivityAccompanyList`; tela, filtros e ações são os mesmos. O que é característica da atividade mora em `App\Services\Accompany\ActivityAccompanyProfile` (chave = `services.folder`): formulário e evento que o abre, limite de pausa, encerramento em massa (`analysis`, `preanalysis` ou `reverse`; Cadastro e Incorporação não encerram em massa), origem do prazo real e as colunas que só algumas têm (Grupo 2, "Em pausa"). Atividade nova = uma entrada no perfil, não uma tela copiada.
- **Linha pronta no apresentador.** `NoteAccompanyRowPresenter` devolve estado, tons e textos; a view só desenha. Coluna "Atribuído" = `<x-ops.age rule="assigned">` (§ acima).
- **Prazo real** (`App\Support\Ops\PrazoReal`): 30 dias de execução. Análises e Pré-análise contam os dias corridos desde a criação da nota; Cadastro, Incorporação e Reverso usam os dias que faltam do SAP (já sem os status não contabilizáveis). O selo (`<x-ops.prazo>`) mostra sempre a **data de vencimento** da nota e, embaixo, os dias que faltam ("N d") ou "N dias vencidos". Cor: vencido e até 5 dias vermelho, 6 a 9 âmbar, 10 ou mais verde. Regra geral: todo prazo em lista mostra data e dias (`<x-ops.date>` / `<x-ops.age>` / `<x-ops.prazo>`), nunca só o número.
- **Filtros** pelo `WithListFilters` (Rubrica e Município, na URL), opções só do que está na fila do usuário. Busca simples e em lote (`#buscar_multi`); a busca fica **sempre dentro do escopo do usuário** (um `OR` fora do grupo já vazou a fila de outros).
- **Visão administrativa:** só o superadm escolhe a fila de outro usuário (`user_s`, na URL como `usuario`); para os demais o parâmetro é ignorado. Iniciar e transferir só valem para a produção da fila que está na tela.
- **Ações** como botões com verbo: Iniciar (ou Continuar/Retomar, conforme o status) e Transferir. `wire:init="checkOpen"` continua abrindo a nota que já está em atividade. O limite de pausa avisa antes de iniciar outra.
- **Encerramento em massa** unificado em `ClosesAccompanyInBulk` (só encerra o que é do usuário da tela), com a barra de seleção `<x-ops.selection-bar>` e o modal no padrão `ops-modal`.
- **Modais legados** (formulário da atividade, pausa, transferência, histórico de status) continuam sendo os componentes de sempre, apenas com o cabeçalho no padrão.

### Busca das filas de Serviços (`AccompanySearch`)

Toda fila do próprio usuário em Serviços (Acompanhamento de Pagamento, Fiscalização, Publicação, a fila "por nota" de Análises/Pré-análise/Cadastro/Incorporação/Reverso/Desenho, Comissionamento e Levantamento) busca pela mesma regra, `App\Services\Accompany\AccompanySearch`: **nota/OV, pedido, material e ordem**; em **Fiscalização e Medição/Pagamento também pelo número da D5** (`five_notes.note_d5`), porque no 2º ciclo a D5 chega a quem fiscaliza ou mede com o número dela (caso real: a D5 17224920 estava na fila, mas a busca só olhava a nota 15865192). Busca simples = parte do número; busca em massa = número exato (sem material). A regra roda sobre `productions.note_id` com `EXISTS`, dentro de um grupo (nunca escapa do escopo do usuário), e o Excel da fila usa a mesma. Testes: `AccompanySearchTest`.

### Abas do acompanhamento e Transferências

- **Abas por servidor, nunca Bootstrap.** Produção/Transferências usam `<div class="mp-presets">` com `$tab` (`producao`|`transferencias`), `setTab()` e `?aba=` na URL, como em `IsActivityAccompanyList` e `Services\Supervision\Main`. Aba `nav-tabs` com `data-bs-toggle` + `wire:click` **volta sozinha para a primeira** quando o componente re-renderiza (o morph do Livewire restaura a classe `active`); por isso não se usa em tela nova.
- **Transferências** é sempre `@livewire('components.transprod.translist', ['service' => $service->id], key(...))`, sem painel em volta: o `Translist` já traz o próprio `mp-panel` (cabeçalho, contagem, `ops-table` com `colgroup`, selos `x-ops.badge`, data `x-ops.date`, estado vazio e ações com verbo: Aceitar, Rejeitar, Cancelar, OK).

### Acompanhamento de Pagamento: prazo de medição

`Services\Payment\Accompany\Main` segue o mesmo desenho do Acompanhamento por nota (hero → ferramentas → abas → painel), com filtros do `WithNoteListFilters` (Empreiteira, Rubrica, Região, Regional, Município) na URL e a linha pronta em `Services\Payment\PaymentAccompanyRowPresenter`. O prazo de medição é de **8 dias úteis** (sem sábado, domingo e feriado do estado, em ES e SP; `MeasurementDeadlinePolicy::businessDueAt`), contado:

- **Parcial:** da aprovação do engenheiro (`partials.decision_at`);
- **Final:** da entrega da ADS do informe (`tacit_delivered_at` na ADS tácita; senão `created_at` da ADS). ADS tácita ainda não entregue = sem prazo.

O selo mostra a data de vencimento e, embaixo, os dias úteis que faltam ("N d úteis") ou "N dias vencido". Cor: verde com mais de 1 dia útil, âmbar de 1 a 0, vermelho vencido (a mesma faixa do Controle de Pagamento). O Controle de Pagamento continua com a regra própria (`payment.measurement_deadline`, 15 corridos em ES).

A **Lista de Pagamento/Medição** (`Services\Payment\Main`, perfil `service` do `PaymentListRowPresenter`) usa o mesmo prazo, pelo `PaymentAccompanyRowPresenter::deadline()`: a coluna Vencimento é a data da regra acima, a coluna ADS mostra a data da ADS também na Parcial, e o atalho **Todos · Vencendo · Vencidos** (`prazo` na URL) filtra pelo tom do vencimento. Como o prazo é calculado em PHP, com o atalho ligado a lista inteira é apresentada e paginada depois.

### Encerramento · Em acompanhamento (Medição e Fiscalização)

`Closure\Inbox\Index` (`dispatch/{service}/closure_inbox`) é uma **lista de controle** do despacho: Ordens do Encerramento em status mapeado para a área, despachadas ou não; a Ordem sai sozinha quando o status muda. Cartões de status (`<x-ops.stat>`) filtram; filtros Status usuário, Responsável (Encerramento) e Empresa (informe) pelo `WithListFilters` (na URL), busca com debounce, busca em massa e Excel. Linha pronta em `Closure\ClosureInboxRowPresenter`; a cor da linha é o `ClosureSignal`.

**Despachar** antecipa a obra por RI (`Closure\Inbox\Anticipate`); com RI aberto na atividade, a linha mostra o selo com quem está, no lugar do botão. O selo de antecipação nas listas do Encerramento é `<x-ri.ahead>`.

## 14. Situação da migração

Legenda: ✔ no padrão · — não existe · ✖ fora do padrão (a definir). Despacho = lista operacional (`Main`) e a da parceira (`PartnerMain`); Controle = `Stack` e `PartnerStack`; Serviços = lista do usuário.

| Atividade | Despacho (Main / Parceira) | Controle (Stack / Parceira) | Serviços | Accompany |
|---|---|---|---|---|
| Pagamento | ✔ / ✔ | ✔ / ✔ | ✔ | ✔ (`Services\Payment\Accompany\Main`; prazo de medição abaixo) |
| Publicação | ✔ / ✔ | ✔ / ✔ | ✔ (hoje sem uso na tela: o menu monta o accompany) | ✔ (`Services\Publication\Accompany\Main`; abas Produção, Publicados em espera e Transferências por `$tab`; linha em `PublicationAccompanyRowPresenter`) |
| Fiscalização | ✔ / ✔ | ✔ / ✔ | ✔ | ✔ (`Services\Supervision\Main`; abas por `$tab`/`?aba=`, Transferências pelo `Translist` no padrão) |
| Levantamento | ✔ / ✔ | ✔ / ✔ (`Stack2` ✖: tela legada à parte) | ✔ | a definir |
| Desenho | ✔ / ✔ | ✔ / ✔ (menu "⋮" ainda monta `production.actions.*` uma vez por tela) | ✔ | ✔ (usa o de Análises) |
| Análises | ✔ / ✔ | ✔ / ✔ | ✔ | ✔ |
| Análises Pré | ✔ / ✔ | ✔ / ✔ | ✔ | ✔ |
| Comissionamento | ✔ / ✔ | ✔ / ✔ | ✔ | a definir |
| Fluxo Reverso | ✔ / ✔ | ✔ / ✔ | ✔ | ✔ |
| Default (Cadastro etc.) | ✔ / ✔ | ✔ / ✔ | — | a definir |
| Incorporação, Análise (inc), Cadastro, Entidade Externa | — | — | ✔ | ✔ Incorporação e Cadastro; Entidade Externa não expõe acompanhamento no menu |
| Encerramento | ✔ Despacho (`Closure\Dispatch\Index`, filtros pelo `WithListFilters`, cartões que ligam/desligam, depósito bloqueado marcado por Ordem); Controle e demais telas ainda no padrão próprio (`closure-dash`, ver `docs/encerramento/`) | | | |

### Outras telas no padrão operacional

- **Programação → Sem programação** (`WorkSchedules\Pending`): carteira, uma linha por obra, sem cor de linha; seleção com o lote "Enviar à parceira" e, na linha, o botão **Abrir** a obra. Consulta única (tela, contagem e Excel) em `PendingWorksQuery`; prazo pelo fim planejado da operação 20 (`Deadline::remaining`, 15 dias). Regras em `docs/programacao/README.md`.

### Outras telas no padrão de controle

- **Gestão de Usuários** (`admin/user/list`, `Admin\User\Table`): variante de controle; cartões-filtro (com acesso, online, nunca acessaram, removidos), segmentado Com acesso/Removidos/Todos, `WithListFilters` (empresa, perfil, atividade, conexão), busca **por contexto** (`UserIdentityMatcher`: nome incompleto, sem acento, com erro, e-mail/nome antigo; ordena pelo mais parecido), menu "⋮" (Copiar acesso, Redefinir senha, Ver como, Remover) e barra de seleção. Consulta única `UserListQuery` (tela, cartões, Excel). "Novo usuário" é um assistente em passos que confere duplicidade antes de criar e reativa o cadastro antigo em vez de duplicar. Ver `docs/admin/USUARIOS.md`. Testes: `tests/Feature/AdminUsersManagementTest.php`.
- **Empresas e contratos** (`admin/company/list`, `Admin\Company\Table`): variante de controle e única tela do assunto; cartões por vigência do contrato, `WithListFilters` (matriz/unidade, UF, tipo, atividade), menu "⋮" e cadastro completo em um modal com seções. Consulta única `CompanyListQuery`. Ver `docs/admin/EMPRESAS.md`.

- **Usuários da empresa terceira** (`/partner/admin/users`): `Partner\Admin\Users` (Livewire) no padrão de controle (`ops-control`): cartões-filtro (ativos, online, nunca acessaram, administradores, desativados), `WithListFilters` (empresa/filial, perfil, conexão), menu "⋮" por linha e barra de seleção para ações em massa. Escopo (matriz + filiais, só `onlyparner`), regras de proteção (ninguém desativa a si mesmo nem remove o próprio admin; reset só em ativo) e auditoria ficam em `App\Services\PartnerAccess\PartnerUserManager`, também usado pelo `PartnerAdminController`. Toda alteração de acesso passa por modal de confirmação que explica o efeito; desativar é reversível (rota `users.restore`). Ação em massa grava um único evento de auditoria (`bulk_updated_users`); ação em um usuário grava o evento dela. Testes: `tests/Feature/PartnerAdminUsersTest.php`.

- **Histórico de despachos** (`dispatch/{service}/historic`, `Dispatchs\Historic`): variante de controle (`ops-control`, sem cor de linha); busca com debounce e em massa (`#buscar_multi`), tipo Nota/OV/Ambos, período do despacho por atalho (`mp-presets`: Todos, Últimos 7 dias, Últimos 30 dias, Mês atual, Entre datas) e os filtros do `WithNoteListFilters` (Empreiteira, Rubrica, Região, Regional, Município) mais Atribuído e Despachante (este só para o superadm), tudo na URL. Colunas Despachante, Atribuidor e Usuário com nome e empresa; linha pronta em `Services\Dispatchs\DispatchHistoryRowPresenter`. Testes: `tests/Feature/DispatchHistoricListTest.php`.

- **Controle de dados → Informe de obra** (`admin/control/workreports`, `Admin\Control\WorkReportList`): variante de controle. Cartões de aprovação (Pendentes, Aprovados, Rejeitados, Cancelados) e de **conferência** (`App\Services\WorkReports\WorkReportDataQuality`: Sem ordens, Ordem em outro informe, Aprovado e rejeitado, Sem data de informe; só informes ativos, só aparecem as regras com ocorrência), todos filtros na URL (`situacao`, `conferir`). Empresa e Situação no fluxo pelo `WithListFilters`; busca simples e em massa, que avisa o que não encontrou. Linha pronta em `WorkReportControlRowPresenter`; a conferência da página é uma consulta por regra (nunca por linha). Remover pede confirmação em `x-ops.modal` mostrando o que sai junto. O editor (`WorkReportEdit`) é um `ops-modal` aberto por estado, em abas por servidor (Dados, Ordens e escopo, Produções, ADS, Arquivos), com a faixa de conferência no topo levando à aba que resolve; aprovação é escolha única (pendente/aprovado/rejeitado) e salvar mantém o editor aberto. Estilo em `resources/sass/ops/_data-control.scss`; esta é a base para as demais telas de Controle de dados (Notas D5, Viabilidade, Notas, Informe parcial). Testes: `tests/Feature/AdminWorkReportControlListTest.php`.

- **Análise de Projeto → Lista para analisar** (`project-review/list`, `ProjectReview\Queue`): lista operacional. Busca com debounce e em massa (nota, pedido ou ordem, código inteiro), tipo Nota/OV, análise Inicial/Retorno, Custo 51%+, valor da ordem, período de envio e os filtros Status da nota (`notes.nstats`, com a contagem por status), Empresa e Desenhista pelo `WithListFilters`, tudo na URL. Consulta única em `App\Services\ProjectReview\ProjectReviewQueueQuery` (tela, contagem e Excel), linha pronta em `ProjectReviewQueueRowPresenter`, carregada só para a página (9 consultas por tela). Linha azul = há rascunho do analista. Aprovar e Finalizar em lote pela barra de seleção, com confirmação em `x-ops.modal`; a regra fica em `ProjectReviewDecisions`. A análise de uma produção é o componente à parte `ProjectReview\ReviewModal` (aberto por `openProjectReview` ou pelo link `?production=` da notificação), para que mexer na análise não refaça a consulta da lista. O modal segue o `ops-modal` em tela cheia (`resources/sass/ops/_project-review.scss`): cabeçalho com nota, rodada, Inicial/Retorno, status SAP, desenhista e prazo; à esquerda o contexto em seções que abrem e fecham no navegador (`<details>`: ordens e valores, encerramento, arquivos, conversa); à direita os apontamentos (ref, categoria, subcategoria, movimento e origem numa linha, itens como botões com filtro e marca de "já apontado", árvore ref → categoria → subcategoria) e o parecer; decisão no rodapé fixo (Liberar no SAP, Finalizar com confirmação no próprio rodapé, Reprovar, Aprovar com ressalvas, Aprovar). Comparativo e histórico de ordens em `ProjectReviewOrdersSummary` (antes ~180 linhas de `@php` na view); taxonomia, arquivos e mensagens são lidos por requisição em vez de viajar no estado do componente, e a rodada aberta não carrega relações depois de copiar os apontamentos. **Desempenho medido:** de ~34 s para ~0,7 s por tela (sem o índice) — o `withCount` de reprovações em `notetimelines` varria a tabela inteira por linha; a migration `idx_notetimelines_production_status` tira o resto. Testes: `tests/Feature/ProjectReviewFinalizeTest.php`, `tests/Unit/ProjectReviewOrdersSummaryTest.php`.

- **Análise de Projeto → Histórico das análises** (`project-review/history`, `ProjectReview\History`): variante de controle (`ops-control`, hero índigo, sem cor de linha). Cartões por **última decisão** (Aprovadas, Com ressalvas, Reprovadas, Finalizadas) contam o recorte e filtram (`decisao` na URL); busca simples e em massa, Nota/OV, período de envio da última rodada e os filtros Empresa, Analista e Desenhista pelo `WithListFilters`. Respeita o escopo de contrato (`ProjectReviewScope`). Consulta única em `ProjectReviewHistoryQuery` (tela, cartões e Excel), decididas mais recentemente primeiro; linha pronta em `ProjectReviewHistoryRowPresenter`: custo de cada ordem com seta frente à rodada anterior, **Variação** do custo total da 1ª para a última rodada (`ProjectReviewOrdersSummary::variation`), decisão e analista (a situação da produção só aparece quando não é óbvia pela decisão). "Retornar para análise" no menu "⋮" com confirmação (`x-ops.modal`), regra em `ProjectReviewDecisions::reopen`. O detalhe é o componente `ProjectReview\HistoryModal` (estado só com ids; produção, rodadas, apontamentos, arquivos e mensagens lidos por requisição): rodadas e laudos clicáveis, ordens, encerramento, arquivos, conversa e apontamentos da rodada agrupados (`ProjectReviewFindingsTree`); rodada não aprovada pode ter os apontamentos corrigidos (registro na timeline). Os cartões de ordens, arquivos e conversa são componentes compartilhados com o modal da análise (`<x-project-review.*>`). Testes: `tests/Feature/ProjectReviewHistoryTest.php`.

- **Contratação → Lista de contratação** (`construction.main`, `Construction\Hiring\Main`): lista operacional; consulta única `Services\Hiring\HiringListQuery` (tela, Excel `ExportHiringListJob` e conferência das ações, DES-510), linha em `HiringListRowPresenter`, filtros Empreiteira (centro da 0010)/Rubrica/Região/Regional/Município no `WithListFilters`, "Enviar para viabilidade" (modal `ops-modal`) e "Retorno interno" pela barra de seleção. Testes: `tests/Feature/Hiring/HiringListTest.php`.

- **Responsável e Engenharia (2026-12-07):** todas as telas do menu Responsável e as gêmeas da Engenharia saíram do filtro legado (`components.filter.filter`, estado em `$_SESSION` com grupos compartilhados `partner`/`engineer`/`analises` — a seleção vazava entre telas e várias consultas nem liam os filtros). Uma tela por assunto, com o perfil decidido no servidor (o Responsável nunca recebe ação ou filtro exclusivo da Engenharia; filtro proibido que chega pela URL é descartado; cada ação confere gate e escopo):
  - Viabilidade em andamento e aguardando liberação: `Viability\InProgressListBase` / `WaitingListBase`, regra em `Services\Viability\ViabilityWorkProfile` + `ViabilityWorkQuery`, Excel `ExportViabilityInProgressJob`. Testes: `ResponsibleViabInProgressListTest`.
  - Histórico e Em tratativa: `Responsible\ViabilityTracking\*`, regra em `ViabilityTrackingProfile`. Testes: `ResponsibleViabHistoryListsTest`.
  - Avaliação de justificativas e Retorno interno: `Responsible\Concerns\ListsViability*`, regra em `ViabilityReviewProfile` + `ViabilityReviewQuery`, Excel `ExportViabilityReviewListJob`. Testes: `ResponsibleViabJustifyAndReturnListsTest`.
  - Validação de projetos (Obras à validar = operacional; Em validação e Validados = controle): `ProjectValidation\Concerns\*`, regra em `Services\ProjectValidation\*`, Excel `ExportProjectValidationJob`. Testes: `ProjectValidationListsTest`.
  - Lista de informes, Histórico de parciais e Solicitações de ADS: `Responsible\Workedlist extends Engineers\Workedlist`, `Engineers\PartialHist` (perfil pelo wrapper), `Responsible\AdsRequests` + `ResponsibleAdsRequestsQuery`. Testes: `ResponsibleInformListsTest`.
  - Notas D5 aguardando resolução (e Consulta geral D5): `D5\Concerns\ListsD5AwaitingResolution`, regra em `Services\D5\WaitingResolution\*`. Testes: `WaitingFiveNotesListsTest`.
  - Consultas → Informes → Obras informadas (`Reports\Workreports`): controle, consulta única `Services\Reports\WorkReportsReportQuery` para tela e Excel (`ExportWorkreportsJob`, só informes ativos); busca pelo começo do número (mín. 5 dígitos, usa índice) e em massa exata. Testes: `ReportsWorkreportsListTest`.
  - `/responsible` (raiz) leva à Em viabilidade.

- **Contratação → À contratar** (`construction.accompany`, `Construction\Hiring\Accompany`): lista operacional; consulta única `Services\Hiring\HiringToContractQuery` (tela, contador do menu `Countmycontrol` = aptas, e contratação em lote `HiringContractService`, códigos 520–526); filtros Centro de trabalho, Empreiteira, Responsável, Rubrica e localidade pelo `WithListFilters`, atalho "Aptas a contratar", tudo na URL; modal `Actions\Edit` no `ops-modal`. Testes: `tests/Feature/Hiring/HiringToContractListTest.php`.
- **Contratação → Consulta de notas/OV** (`construction.lookatnotes`, também em Consultas → `reports.lookatnotes`; `Construction\Hiring\Lookatnotes`): variante de controle, só consulta; consulta única `Services\Hiring\HiringLookupQuery` (regra de entrada antiga preservada; o índice ids + situação é uma consulta só para cartões e paginação), cartões por situação na Contratação (Aguardando validação, Em validação, Em RI, Na Contratação, Em viabilidade, Contratadas) e coluna Localização (`HiringLocation`), busca simples e em massa por nota/ordem, Nota/OV/Ambos e filtros Empreiteira (cenTrab da 0010), Rubrica e localidade pelo `WithListFilters`, tudo na URL; linha em `HiringLookupRowPresenter` (marcos da análise e "Aguardando"). O botão **Histórico** abre a linha do tempo da obra (`Services\Hiring\HiringTimeline`: validação, RIs, viabilidades e recontratações; contratado e parceira veem as etapas do RI sem os textos). Testes: `tests/Feature/Hiring/HiringLookupListTest.php`.

- **Contratação → Obras contratadas** (`construction/{service}/my_historic`, `Construction\Hiring\Histhiring`): controle (`ops-control`); cartões da 0010 (Todas · 0010 pendente no SAP · Sem pendência — o "pendente" é o antigo "Não contratadas" e o contador do menu `CheckHiring`), busca simples/em massa, Nota/OV, período por tipo de data (Recebido, Viabilizado, Completado, Contratado; dia final inteiro) e Empreiteira/Rubrica/Região/Regional/Município pelo `WithListFilters`, tudo na URL. Consulta única `Services\Hiring\HiringHistoryQuery` (tela, cartões, menu e `ExportHistHiringJob`), linha em `HiringHistoryRowPresenter`, regras em `HiringHistoryActions` (DES-530/531). Menu "⋮" Editar/Excluir; "Editar selecionadas" na barra de seleção. Testes: `tests/Feature/Hiring/HiringHistoryListTest.php`.
- **Contratação → Aguardando retorno interno** (`construction.waiting`, `Construction\Hiring\Waiting`): lista operacional só com os RIs que a **Contratação enviou** (espera `HiringWaiting` aberta). Consulta única `Services\Hiring\HiringReturnQuery` (tela, contador `CountReturn` e Excel `ExportHiringReturnsJob`), linha em `HiringReturnRowPresenter`, regras em `HiringReturnService` (códigos 500–503, 508–509). A linha é a **espera**; os dados do RI vêm do módulo (`InternalReturnQuery::findMany`/`ids`), nunca de `reclaims`. Obra com RI aberto no serviço por outra área ganha o RI da Contratação com a marca de conflito e o despachante do destino decide. **Atualizar pedido** (RI com o destino) e **Devolver** (entregue) abrem o detalhe do RI já na ação, com motivo e anexos; outra pessoa da Contratação confirma que passa a acompanhar. Enviar para a viabilidade valida o RI e leva pedido, atualizações, devoluções e entrega para a conversa da viabilidade (comentários restritos: a empreiteira não vê); cancelar cancela o pedido em resolução ou encerra o já entregue (o histórico fica). RI de antes do módulo é adotado no primeiro contato. Situação por `<x-ops.segmented>`; filtros Serviço, Centro de trabalho, Rubrica, Região/Regional/Município. Só linha concluída tem caixa de seleção ("Enviar para viabilidade" na barra, modal `Actions\Waitinghiring`); ações da linha no grupo `ops-actions` (Devolver · Cancelar — qualquer usuário com acesso à Contratação cancela). `construction.returned` redireciona para esta lista. Testes: `tests/Feature/Hiring/HiringReturnListTest.php`.

Pendências conhecidas (dívida que as migrações revelaram):
- **Telas de viabilidade internas abrem o modal da parceira** (`partner.actions.responserviab`) em "Ver detalhes": ele exige permissão do portal, então só o superadm o usa. Falta um modal de detalhes interno, só leitura.
- **Modais legados sem escopo:** `ViabRespResponsible::getInfoResponse`, `responsible.actions.return-intern-response`, `Responsible\Actions\RejectProject`, `partner.show.show-work-form`/`show-partial-info` e `components.d5.d5details` abrem qualquer id recebido, sem conferir gate/escopo; ainda confirmam pelo evento `alertar`.
- **Contadores do menu x listas:** `ToApprovalCount`/`InApprovalCount` e `WaitingFiveNotesCount` (Engenharia usa a regra do Responsável) já divergiam das listas.
- **Acompanhamento de Publicação** migrado: `WithListFilters` (Rubrica e Município, na URL), busca com `debounce.500ms` e em lote, tipo por `<x-ops.segmented>`, uma tabela (`publication/accompany/table.blade.php`) para as duas abas, selos/datas por `<x-ops.*>`, ações com verbo (Iniciar/Continuar/Retomar, Transferir, Devolver). Cor de linha: bloqueada = azul, informe em revisão = vermelho. Vencimento = `DaysLeft` (data da nota) com `Deadline::remaining(…, 15)`; "Informado" = `<x-ops.age rule="informed">`. "Copiar para Excel" copia nota + ordens da página (`resources/js/ops/copy-excel.js`).
- `services/{comissionamento,fiscalizacao,levantamento,desenho}/accompany` eram rota morta (componentes inexistentes ou `@livewire` comentado): as views foram removidas e `ServicesController::accompany` redireciona para a lista da atividade quando não há tela própria. O componente órfão `Analisesinc\Accompany\Main` foi apagado (o acompanhamento de Análise (inc) é o de Incorporação). Entidade Externa segue fora do padrão e sem entrada no menu de Serviços; `$_SESSION['waitingForm']` (gravado pelo Jobform da Fiscalização) ainda é lido por Pagamento, Fiscalização e Publicação.
- **Prazo "vencido":** a regra do padrão é vermelho (`Deadline::remaining`). Análises, Análises Pré, Comissionamento, Desenho, Fluxo Reverso e Default preservaram a regra antiga (vencido = cinza); Levantamento já usa vermelho. Decidir uma só.
- **Consultas lentas sem índice** (limite do banco, não da tela): `notes(nstats)` e `notes(type_note, nstats)` (Main de Desenho, Default, Análises Pré, Levantamento) e `count(*)` das regras de status (`RuleBuilder`).
- `Components\Transprod\Translist` (já no padrão visual) ainda faz um `UPDATE prodtransfers` por linha a cada render (`fixTransfer()`).
- **Abas por servidor:** Fiscalização, Desenho, Levantamento, Comissionamento e Publicação (3 abas: `producao`, `espera`, `transferencias`) já usam `$tab`/`setTab`/`?aba=` (teste `ServiceTabsAreServerDrivenTest`, que também barra `data-bs-toggle="tab"` e `tab-pane` nessas views). Falta Entidade Externa (`oexterno/protocols`, abas próprias).
- **Filtro legado** (`components.filter.filter2`) ainda na Entidade Externa (accompany, histórico, aguardando retorno); a tela também está sem o wrapper `ops-list`.
- `services/desenho/main` ainda carrega ~120 linhas de `<script>` (retomada e limpeza dos modais de análise) em `@push('script')`; mover para `resources/js/ops/`.
- `ExportDispatchSupervisionJob` (Controle de Fiscalização) ignora status e localidade; `exportToExcel` do Controle de Comissionamento chama o job de Pagamento.
- `x-user.status-name` ainda emite `text-bg-secondary` para usuário inativo.
- `stack-mass-actions` de Pagamento tem o nome da lista fixo; cada atividade criou o seu parcial.
