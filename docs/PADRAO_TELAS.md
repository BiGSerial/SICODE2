# Padrão de telas: comece por aqui

Guia único de **como se faz qualquer tela do SICODE**. Vale para pessoa e para agente de IA. Leia antes de criar ou
mudar tela, botão, ícone, cor, filtro, lista, modal, aviso ou tutorial. Cada tópico dá a regra e aponta o documento
com os detalhes. O que dá para conferir por código é barrado em `tests/Unit/Screens/ScreenPatternGuardTest.php`.

## 1. Antes de criar: um assunto, uma tela

1. **Procure se já existe.** Ctrl+K no sistema, `docs/BUSCA_LEVANTAMENTO.md` e os `*Nav` em `app/Support/Menu`.
2. Se o dado pertence a um cadastro que já tem tela, ele é **uma seção desse cadastro**, não uma tela nova.
   Exemplo: contrato é da empresa, então se edita no cadastro da empresa (`docs/admin/EMPRESAS.md`).
3. Uma visão diferente do mesmo dado (vencendo, inativos, sem contrato) é **filtro ou cartão** da lista, não outra tela.
4. Ao juntar telas: apague as views e os componentes antigos, mantenha o **nome da rota redirecionando** para a tela
   que ficou, tire o item do menu e registre a rota em `OUT` no `ScreenCatalog`.

## 2. Que tipo de tela é?

| A pessoa vai… | Tipo | Referência | Documento |
|---|---|---|---|
| trabalhar linha a linha numa fila | lista operacional (`ops-list`) | Lista para Pagamento | `docs/PADRAO_LISTAS_OPERACIONAIS.md` |
| controlar, cadastrar ou consultar | lista de controle (`ops-list ops-control`) | Usuários, Empresas | o mesmo, §10 |
| manter categoria, motivo ou conclusão | catálogo (sem tela nova) | Categorias e motivos | `docs/admin/CATALOGOS.md` |
| analisar números | dashboard | Home ("Meu painel") | `docs/PADRAO_DASHBOARDS.md` |
| tratar pendência do Encerramento | telas `x-closure.*` | Encerramento | `docs/encerramento/PADRAO_UI_ENCERRAMENTO.md` |

## 3. Esqueleto de uma lista

```blade
<div class="closure-dash my-panel ops-list ops-control">
    <x-ops.hero …>            {{-- título, frase curta e ações da tela --}}
    <x-ops.stat …>            {{-- cartões que filtram --}}
    <div class="ops-tools">   {{-- <x-ops.search>, <x-ops.segmented>, <x-ops.filters>, <x-ops.chips> --}}
    <section class="mp-panel">
        <x-ops.skeleton wire:loading.delay />
        <div class="ops-table-wrap">
            <table class="table ops-table"><colgroup>…</colgroup>…</table>
        </div>
        <x-ops.pager …>
    </section>
</div>
```

Copie de `resources/views/livewire/admin/company/table.blade.php` (controle) ou da Lista para Pagamento (operacional).

- **Cabeçalho fixo:** a tabela da lista fica em `ops-table-wrap`. Dentro de `table-responsive` o cabeçalho **não fixa**,
  porque aquela classe cria uma área de rolagem própria. `table-responsive` só em tabela curta, dentro de modal ou painel.
- **`colgroup` sempre, em px**, e a soma tem de caber em 1.380 px (tela de 1.780 px com o menu aberto).
- Juntar colunas na tela nunca muda o Excel.

## 4. Botões

| Uso | Como |
|---|---|
| Ação principal (uma por bloco) | `btn btn-primary`, verbo no texto: "Salvar contrato" |
| Ação secundária, Cancelar, Fechar | `btn btn-outline-secondary` |
| Ação da linha | `ops-action` com ícone e verbo: "Editar" |
| Outras ações da linha (controle) | menu "⋮" (`ri-more-2-fill`) |
| Ação perigosa | vermelho, por último, sempre com confirmação |
| Ação em lote | `<x-ops.selection-bar>` |

- Texto é verbo + objeto, em PT-BR. Nada de "OK", "Enviar" solto ou botão só com ícone sem `aria-label`.
- Ação que chama o servidor tem `wire:loading.attr="disabled"`.

## 5. Ícones

Só **Remix Icon** (`ri-*`), versão de `public/assets/vendor/remixicon`. Ícone que não existe nessa versão aparece em
branco; há teste que barra. O mesmo assunto usa sempre o mesmo ícone:

| Assunto | Ícone | Assunto | Ícone |
|---|---|---|---|
| Criar | `ri-add-line` | Excel | `ri-file-excel-2-line` |
| Editar | `ri-edit-2-line` | Baixar | `ri-download-2-line` |
| Salvar | `ri-save-line` | Buscar | `ri-search-line` |
| Remover | `ri-delete-bin-line` | Limpar filtros | `ri-filter-off-line` |
| Ver | `ri-eye-line` | Histórico | `ri-history-line` |
| Atribuir | `ri-user-add-line` | Prazo | `ri-time-line` |
| Devolver | `ri-arrow-go-back-line` | Desativar, bloquear | `ri-forbid-line` |
| Concluído | `ri-checkbox-circle-line` | Lista vazia | `ri-inbox-line` |

Ícone decorativo leva `aria-hidden="true"`.

## 6. Cores

- Cor, degradê e sombra só em `resources/sass/ops/_tokens.scss` (`--ops-*`). Nas views, nada de `#hex`, `rgb()`,
  `<style>` ou `style=` de cor.
- Situação é `<x-ops.badge tone="…">`, nunca `text-bg-*` do Bootstrap:

| Tom | Significa |
|---|---|
| `green` | certo, vigente, concluído |
| `blue` | em andamento, atribuído |
| `amber` | atenção, vencendo |
| `red` | vencido, recusado, perigo |
| `teal` | informação do sistema |
| `muted` | neutro, inativo, sem dado |

- Cor de linha só por `RowState`. Data com prazo é selo (`Deadline`), com os dias escritos: "351 dias vencidos".
- Barra de rolagem fina: regra global em `resources/sass/_scrollbars.scss`.

## 7. Filtros e busca

- Trait `WithListFilters` + `<x-ops.filters>`; para Notas/OVs, `WithNoteListFilters`. Tudo na URL.
- Busca com `wire:model.debounce.500ms`. Cartão que mostra número também filtra ao clicar.
- Tela, cartões e Excel leem a **mesma consulta** (ex.: `CompanyListQuery`), para nunca divergirem.

## 8. Modais

Regra única do sistema; `docs/PADRAO_LISTAS_OPERACIONAIS.md` §11 só mostra o desenho por dentro e aponta para cá.

- Sempre `<x-ops.modal>`, aberto e fechado por estado do Livewire (`@if ($editingId)` … `close="cancelar"`). Nada de
  `data-bs-toggle="modal"`, `wire:ignore.self` em modal nem evento `showModal`/`hideModal` (`dispatchBrowserEvent`) em código novo.
- Cabeçalho: `eyebrow` com o assunto ou a nota/ordem, título com o verbo. Calcule o `eyebrow` num `@php` antes da tag
  (um `->` dentro do atributo quebra o tutorial do modal).
- Rodapé: Cancelar ou Fechar à esquerda (`btn-outline-secondary`), ação principal à direita (`btn-primary`, ícone + verbo). Esc fecha.
- Cadastro com vários assuntos usa `<x-ops.modal-tabs>`: a seção é estado do servidor, nunca aba do Bootstrap.
- Blocos do corpo em `ops-modal-box`, explicação em `ops-modal-note`; erro de validação embaixo do campo.
- Não abra modal sobre modal: use uma seção ou um bloco no próprio modal. Imagem abre no carrossel do sistema (§9), que
  fica por cima e fecha sozinho, nunca num segundo modal.
- Modal tem tutorial: `tour="nome"` no componente e `modal: 'nome'` no `TourRegistry` (`docs/TOURS.md`).
- Exemplos: "Marcar informe como tratado" (`Engineers\PepAlerts`), "Adicionar prazo" (`Responsible\Actions\AddTimeToViab`),
  "Avaliação de justificativas" (`Responsible\JustifyViab`), termo da carta (`Engineers\PaymentLetters`).

## 9. Arquivos (lista, miniatura, carrossel e envio)

Vale para modal **e** página. Um jeito só de mostrar e de enviar arquivo, para não virar um estilo por tela.

**Mostrar: `<x-ops.files :files="…" />`** (`resources/views/components/ops/files.blade.php`)
- Aceita `File`, `EvidenceFile`, upload do Livewire ou array; tudo vira `App\Support\Files\FileItem` (nome, tipo, tamanho,
  miniatura, ações). Ícone e cor por tipo saem do `FileItem`, iguais em toda tela.
- **Imagem sempre com miniatura** (gerada no servidor: `files.preview?thumbnail=1`). **PDF com miniatura da 1ª página**,
  desenhada no navegador (`resources/js/ops/pdf-thumb.js`, pdf.js baixado só quando há PDF na tela); sem acesso, fica o ícone.
- Demais arquivos em lista: colunas de no mínimo 280px, nome com reticências e nome completo no `title`. Miniatura com
  largura máxima e proporção fixa (4:3): em tela grande sobram colunas, nada estica nem distorce; em tela pequena vira uma coluna.
- **Imagem abre no carrossel** (`resources/js/ops/gallery.js`): por cima de tudo, setas e ← → entre as imagens do mesmo
  bloco, baixar. **Esc, o X e o clique fora fecham só o carrossel; o modal de baixo continua aberto.** Nada de carrossel do
  Bootstrap nem de abrir a imagem num lugar qualquer da tela.
- Ações por ícone com `title`: Ver (imagem), Abrir (PDF, nova aba), Baixar e Remover. Download que confere acesso no
  componente: `download-action="metodo"` (recebe o id). Sem acesso: `locked` mostra o cadeado com o motivo.
- Marcar arquivos (ex.: "Baixar selecionados"): `select="propriedade"` (array de ids no Livewire); arquivo bloqueado não tem caixa.
- Ações extras por arquivo (editar, excluir…): `:actions="[['icon' => 'ri-pencil-line', 'label' => 'Editar', 'call' => "\$emitTo('x', 'editFile', {id})"]]"` Ação que apaga leva `'danger' => true, 'confirm' => 'Remover {name}?'` (confirmação SweetAlert2 antes de chamar).
  (`'danger' => true` pinta de vermelho). Selo por arquivo: `FileItem->with(tag: 'ADS TÁCITA')`; data/autor na linha de baixo: `->with(meta: …)`.
- Arquivos agrupados (por serviço, por etapa): um `<x-ops.files>` por grupo com o mesmo `gallery`, para o carrossel passar por todas as
  imagens (exemplo: `<x-files.note-attachments>`, painel de arquivos da Consulta de nota).
- **Imagem que não existe mais nunca aparece quebrada**: no `<x-ops.files>` fica o ícone do tipo; em qualquer outra `<img>` do sistema,
  `resources/js/ops/img-fallback.js` troca pela marca "imagem indisponível" (`.ops-img-missing`). Não escreva `onerror` por tela.

**Enviar: `<x-ops.dropzone model="anexo" :files="$anexo" accept=".pdf,.jpg" hint="PDF ou JPG até 20 MB" />`**
(`resources/views/components/ops/dropzone.blade.php`, `resources/js/ops/dropzone.js`)
- Área compacta em tom verde-petróleo (`--ops-drop-*`): selo do estado à esquerda, texto, botão "Escolher" à direita.
- Arrastar e soltar, colar (Ctrl+V com o mouse sobre a área, inclusive print) ou clicar; teclado (Enter/Espaço) também abre.
  Arquivo arrastado em qualquer ponto da janela acende as áreas da tela; em cima da área, "Solte para enviar".
- **Carregamento sempre visível**: anel de progresso no selo e barra com o nome do arquivo e a porcentagem; vários arquivos
  sobem um por vez ("2 de 5"); ao terminar, "N arquivos enviados" por alguns segundos.
- Bloqueada (`:disabled`): cadeado e o motivo em `disabled-text` (ex.: "Escolha o tipo de envio para liberar."), sem aviso solto
  fora da área.
- **Remover antes de salvar**: o que subiu aparece logo abaixo (com miniatura, quando é imagem) e sai com o botão Remover
  (`removeUpload` do Livewire, que apaga o temporário).
- Vários arquivos: `multiple` e a propriedade iniciada com `[]` (o Livewire acrescenta cada um). Um arquivo: soltar outro troca.
- O tipo é conferido na hora (o `accept` do navegador não vale para o que é solto); tamanho e regra de negócio, no servidor
  (`updatedAnexo()` + `@error`, que o componente já mostra).
- Exemplo: carta de pagamento no encerramento da Medição (`Services\Payment\Forms\Jobform`).

Estilo em `resources/sass/ops/_files.scss`, cor só por token (`--ops-file-*`, `--ops-drop-*`, `--ops-gallery-*` em `_tokens.scss`).
O teste barra em view nova `type="file"` solto, arrastar e soltar próprio e carrossel do Bootstrap.

## 9.1 Encerramento: passo a passo

Todo formulário que encerra uma atividade (inclusive quando ela resolve um RI) mostra **o que falta para encerrar**, para o
botão nunca parecer que "não faz nada":

- O componente Livewire usa o trait `HasFinishSteps` e implementa `finishSteps()`: lista de `App\Support\Finish\FinishStep`
  com **as mesmas condições** do método que encerra (que continua barrando, com o aviso dele), **na ordem da tela** (de cima
  para baixo: `finishScreenOrder()` lista as chaves na ordem em que os campos aparecem), terminando em
  `FinishStep::final('Clicar em "Encerrar" e confirmar no aviso', …)`. `check` = exigência (verde/amarela), `blocked` = espera
  que a pessoa não resolve no formulário (ex.: retorno do analista). Mudou a regra do botão? Mude o passo na mesma entrega.
- View no **padrão da Pré-análise** (referência: `services/analises_pre/forms/analise.blade.php`): conteúdo em
  `<div class="ops-finish-form"><div class="container">`, resumo da nota em `.card.note-summary-card`, cada bloco em `.card`
  com `.card-header`; `<x-ops.finish-steps :steps="$this->finishSteps" />` no fim e o rodapé fixo
  `<x-ops.finish-bar :steps="$this->finishSteps">…botões…</x-ops.finish-bar>` (próximo passo à esquerda, "Faltam N passos" e os
  botões à direita; substitui os quadros "Próximo passo" antigos). Estilo só em `resources/sass/ops/_finish-form.scss`
  (tokens `--ops-finish-form-*`); nada de `<style>` no formulário.
- Modal hospedeiro igual ao da lista de acompanhamento: `modal fade ops-modal`, `modal-fullscreen modal-dialog-scrollable`,
  cabeçalho com `modal-eyebrow` + título.
- Modal com `data-tour-modal="<chave>-encerrar"` (ou `tour` no `<x-ops.modal>`) e tutorial `TourRegistry::finishTour(...)`;
  o pedido do RI, quando aparece, leva `data-tour="encerrar.pedido"`.
- A confirmação do servidor (`dispatchBrowserEvent('alertar', …)`) tem ouvinte global (`resources/js/ops/alertar.js`): não cole
  ouvinte de `alertar` em view nova.
- Teste: um passo pendente barra o encerramento e, sem pendência, o botão pede a confirmação. A lista dos formulários fica em
  `App\Support\Finish\FinishForms` e o guarda em `tests/Unit/Screens/FinishStepsPatternTest.php`.

## 10. Confirmação, aviso e erro

- Confirmação simples: `data-confirm` (SweetAlert2). Se precisa explicar o efeito, `<x-ops.modal>`. Nunca `confirm()`.
- Diga o que acontece e se dá para desfazer.
- Erro sempre com código (`ErrorCode`, `docs/ERROS.md`), pelo trait `ShowsErrorAlert`. Nunca `$e->getMessage()` cru.
- A regra mora no service. Se a planilha ou outra tela faz a mesma ação, ela segue a mesma regra.

## 11. Texto

PT-BR, frase curta, palavra do dia a dia. Ausência de dado é "—". Lista vazia diz o que fazer. Texto nunca encosta na
borda do card (`mp-panel-body`, `mp-table`, `ops-table`).

## 12. Toda entrega de tela inclui

- [ ] Item no `*Nav` da área (`docs/PADRAO_MENU_LATERAL.md`, `docs/MenuSuperior.md`).
- [ ] Busca: `ScreenCatalog` + `php artisan screens:inventory` (`docs/BUSCA_DE_TELAS.md`).
- [ ] Tutorial: `TourRegistry`, `data-tour` e simulação com dado fictício (`docs/TOURS.md`).
- [ ] Excel por Job, se for lista ou dashboard.
- [ ] Prazo novo entra no aviso diário (`docs/AVISO_DE_PENDENCIAS.md`) e respeita a região (`docs/REGRAS_POR_REGIAO_SP_ES.md`).
- [ ] Testes da regra e do acesso; `./vendor/bin/pint --dirty`; `npm run build`.
- [ ] Arquivo na tela: `<x-ops.files>` para mostrar, `<x-ops.dropzone>` para enviar (§9).
- [ ] Formulário de encerramento: passo a passo "Para encerrar" (§9.1).
- [ ] Conferência no navegador: rolar a lista (cabeçalho fixo), abrir cada modal, tela larga e estreita.

## 13. O que o teste barra

`tests/Unit/Screens/ScreenPatternGuardTest.php` recusa em view nova: `<style>`, cor em `style=`, modal fora do
`ops-modal`, modal aberto por `data-bs-toggle="modal"`, filtro legado, `confirm()`, `text-bg-*`, ícone de outra biblioteca,
aba do Bootstrap, carrossel do Bootstrap, `type="file"` e arrastar e soltar fora do `<x-ops.dropzone>`, ícone `ri-*`
inexistente e lista paginada em `table-responsive`. Em componente Livewire, recusa `dispatchBrowserEvent('showModal'|'hideModal')`.

As telas antigas estão em `tests/Unit/Screens/legacy_baseline.php` (views) e `legacy_modal_events.php` (componentes que
abrem modal por evento), com a quantidade de desvios de cada uma. **As listas só diminuem.** Mexeu numa tela antiga? Migre o que tocou e atualize com:

```bash
UPDATE_SCREEN_BASELINE=1 ./vendor/bin/pest tests/Unit/Screens
```

Regra nova de tela? Escreva aqui (ou no documento do assunto, com o ponteiro aqui) e, se der, acrescente ao teste.
