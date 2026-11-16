# Checklist de navegador do upgrade (Laravel 13 + Livewire 4)

Item 4 da Fase 0 (`LARAVEL13_LIVEWIRE4.md` §5). Rodar **ao fim de cada fase**, na stack Orca do worktree (`scripts/orca-worktree-setup.sh`, banco `sicode_upgrade` = cópia da produção) e de novo em QA. Teste verde não basta: o grosso das quebras do Livewire é JS e DOM.

## Como a lista foi montada

Ordem por uso real: tabela `audits` da cópia de produção, 90 dias até 2026-11-10 (alterações em `Production` por serviço):

| Serviço | Alterações | Usuários |
|---|---:|---:|
| Análise | 32.612 | 22 |
| Fluxo Reverso | 21.073 | 12 |
| Desenho | 18.253 | 59 |
| Levantamento | 16.852 | 54 |
| Pré-análise | 9.652 | 5 |
| Fiscalização | 9.240 | 52 |
| Pagamento | 9.010 | 8 |
| Publicação | 8.871 | 12 |
| Cadastro | 2.155 | 7 |
| Comissionamento | 183 | 23 |
| Cancelamentos | 152 | 19 |

Desenho, Levantamento, Fiscalização e Comissionamento têm 50+ usuários porque incluem as parceiras: o `/partner` entra na lista.

## O que olhar em toda tela

Em toda tela, com o console do navegador aberto (aba Console **e** Network):
1. Nenhum erro JS no console e nenhuma resposta 500 em `/livewire/…` (no v4, `/livewire-…/`).
2. **Busca e filtros atualizam sozinhos** ao digitar/escolher (risco do `wire:model` → `.live`).
3. **Paginação** troca de página e o filtro continua na URL depois de recarregar (F5).
4. **Gráficos e ajuste de tabela continuam lá depois de filtrar** (hook `message.processed`; contrato `data-my-panel-chart`).
5. **Modal abre e fecha**, e o SweetAlert aparece com o texto certo (`showModal`/`hideModal`/`swal`/`alertar`).
6. Ação em lote atualiza **só** a lista certa (evento `refresh_list` não recarrega outras listas da página).
7. Prazos e idades (D5, vencimento, "há N dias") batem com a mesma tela em produção para a mesma nota (Carbon 3, fase 3).

## Telas

Marcar OK / FALHOU + observação, por fase. `{s}` = pasta do serviço (`analises`, `fluxo_reverso`, `desenho`, `levantamento`, `analises_pre`, `fiscalizacao`, `pagamento`, `publicacao`, `cadastro`, `comissionamento`).

| # | Tela | URL | Ação a testar | F1 | F2 | F3 |
|---|---|---|---|---|---|---|
| 1 | Home (Meu painel) | `/home` | trocar período; gráficos re-renderizam; exportar Excel | | | |
| 2 | Lista para Pagamento (referência) | `/dispatch/pagamento/main` | buscar (debounce), filtro em cascata, atalho "SAP pendente", selecionar 2 linhas → ação em lote | | | |
| 3 | Controle do Pagamento | `/dispatch/pagamento/stack` | menu "⋮" de linha; paginar; filtros na URL após F5 | | | |
| 4 | Despacho Análise | `/dispatch/analises/main` | despachar 1 nota (modal de despacho); lista recarrega | | | |
| 5 | Controle Análise | `/dispatch/analises/stack` | filtro de ocupação; reatribuir | | | |
| 6 | Atividade Análise (executor) | `/services/analises` | abrir produção, preencher formulário, anexar arquivo, concluir | | | |
| 7 | Despacho Fluxo Reverso | `/dispatch/fluxo_reverso/main` | despachar; "última atualização" (cache com Carbon) | | | |
| 8 | Atividade Fluxo Reverso | `/services/fluxo_reverso` | concluir uma atividade | | | |
| 9 | Despacho Desenho | `/dispatch/desenho/main` + `/stack` | despachar para parceira; controle | | | |
| 10 | Atividade Desenho | `/services/desenho` | formulário com upload; Retorno Interno (modal) | | | |
| 11 | Despacho Levantamento | `/dispatch/levantamento/main` | despachar; filtros | | | |
| 12 | Despacho Pré-análise | `/dispatch/analises_pre/main` + `/stack` | despachar; controle | | | |
| 13 | Fiscalização (lista) | `/dispatch/fiscalizacao/main` | vencimento (DueWindow), atalhos, cartões | | | |
| 14 | Atividade Fiscalização | `/services/fiscalizacao` | formulário com evidência (upload até 30 MB) | | | |
| 15 | Atividade Pagamento (Medição) | `/services/pagamento` | formulário; Excel; prazo de medição | | | |
| 16 | Publicação | `/dispatch/publicacao/main` + `/services/publicacao` | despachar e concluir; dias de pilha | | | |
| 17 | Cadastro | `/services/cadastro` | busca (colisão `search` propriedade/método) | | | |
| 18 | Parceira: painel | `/partner` | login como usuário de parceira; cards e gráficos | | | |
| 19 | Parceira: informe de obra | `/partner/workreport` | enviar informe com anexo; `hasFile` (colisão) | | | |
| 20 | Parceira: lista de trabalhos | `/partner/workedlist` | filtros; Retorno; D5 | | | |
| 21 | Parceira: ADS | `/partner/ads_requests` | solicitar ADS | | | |
| 22 | Cancelamentos | `/dispatch/{s}/cancellations/queue` e `/services/{s}/cancellations/ongoing` | aprovar/rejeitar; evidência | | | |
| 23 | Reclamações: despacho | `/protests/dispatch` + `/monitoring` | SLA e "desejado em" (diffIn com sinal) | | | |
| 24 | Reclamações: serviço | `/protests/services` + `/accompany` | acompanhar; upload de evidência | | | |
| 25 | Painel da equipe | `/reports/team-panel` | trocar equipe/período; Excel | | | |
| 26 | Dashboard de atividade | `/dispatch/{s}/dashboard` | gráficos após filtrar | | | |
| 27 | Engenharia | `/engineers`, `/engineers/informes_sem_saldo_pep`, `/engineers/notas_d5` | dashboards e alertas de PEP | | | |
| 28 | Encerramento | `/encerramento`, `/encerramento/despacho`, `/encerramento/minha-atividade` | caixas de pendência, RI, modal de despacho | | | |
| 29 | Jurídico | `/juridico/fila`, `/juridico/dashboard`, `/juridico/demanda/{uuid}` | triagem; anexos; tempos (diffInMinutes com sinal) | | | |
| 30 | Wall | `/config/wall` e uma tela em tela cheia | atualização automática (`wire:poll`), gráficos in-place | | | |
| 31 | Administração | `/admin/user/list`, `/admin/user/hierarchy`, `/admin/company/list` | editar usuário; organograma (`window.livewire.hook` em `hierarchy/org.js`) | | | |
| 32 | Catálogos | Administração → Catálogos | criar/editar categoria | | | |
| 33 | Exportações | Controle Exportação | gerar Excel por Job e baixar | | | |
| 34 | Menu e notificações | topo e lateral | contadores (`TopbarCounts`), sino de notificações, toast | | | |

## Registro

| Fase | Data | Quem | Ambiente | Resultado |
|---|---|---|---|---|
| 0 (retrato antes) | | | Orca `sicode_upgrade` | |
