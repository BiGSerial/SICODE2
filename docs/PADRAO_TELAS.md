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

- Sempre `<x-ops.modal>`, aberto por estado do Livewire (`@if ($open)`). Nada de `data-bs-toggle="modal"`.
- Rodapé: Cancelar ou Fechar à esquerda, ação principal à direita. Esc fecha.
- Cadastro com vários assuntos usa `<x-ops.modal-tabs>`: a seção é estado do servidor, nunca aba do Bootstrap.
- Blocos do corpo em `ops-modal-box`; erro de validação embaixo do campo.
- Não abra modal sobre modal: use uma seção ou um bloco que aparece no próprio modal.

## 9. Confirmação, aviso e erro

- Confirmação simples: `data-confirm` (SweetAlert2). Se precisa explicar o efeito, `<x-ops.modal>`. Nunca `confirm()`.
- Diga o que acontece e se dá para desfazer.
- Erro sempre com código (`ErrorCode`, `docs/ERROS.md`), pelo trait `ShowsErrorAlert`. Nunca `$e->getMessage()` cru.
- A regra mora no service. Se a planilha ou outra tela faz a mesma ação, ela segue a mesma regra.

## 10. Texto

PT-BR, frase curta, palavra do dia a dia. Ausência de dado é "—". Lista vazia diz o que fazer. Texto nunca encosta na
borda do card (`mp-panel-body`, `mp-table`, `ops-table`).

## 11. Toda entrega de tela inclui

- [ ] Item no `*Nav` da área (`docs/PADRAO_MENU_LATERAL.md`, `docs/MenuSuperior.md`).
- [ ] Busca: `ScreenCatalog` + `php artisan screens:inventory` (`docs/BUSCA_DE_TELAS.md`).
- [ ] Tutorial: `TourRegistry`, `data-tour` e simulação com dado fictício (`docs/TOURS.md`).
- [ ] Excel por Job, se for lista ou dashboard.
- [ ] Prazo novo entra no aviso diário (`docs/AVISO_DE_PENDENCIAS.md`) e respeita a região (`docs/REGRAS_POR_REGIAO_SP_ES.md`).
- [ ] Testes da regra e do acesso; `./vendor/bin/pint --dirty`; `npm run build`.
- [ ] Conferência no navegador: rolar a lista (cabeçalho fixo), abrir cada modal, tela larga e estreita.

## 12. O que o teste barra

`tests/Unit/Screens/ScreenPatternGuardTest.php` recusa em view nova: `<style>`, cor em `style=`, modal fora do
`ops-modal`, filtro legado, `confirm()`, `text-bg-*`, ícone de outra biblioteca, aba do Bootstrap, ícone `ri-*`
inexistente e lista paginada em `table-responsive`.

As telas antigas estão em `tests/Unit/Screens/legacy_baseline.php` com a quantidade de desvios de cada uma. **A lista só
diminui.** Mexeu numa tela antiga? Migre o que tocou e atualize com:

```bash
UPDATE_SCREEN_BASELINE=1 ./vendor/bin/pest tests/Unit/Screens
```

Regra nova de tela? Escreva aqui (ou no documento do assunto, com o ponteiro aqui) e, se der, acrescente ao teste.
