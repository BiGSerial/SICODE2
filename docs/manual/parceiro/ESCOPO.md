# Manual da Parceira — plano de escopo e andamento

Documento de trabalho (não é publicado). Um único manual "Manual do usuário SICODE — Portal da Parceira", montado por `scripts/manual/build_parceiro.sh` a partir das partes `NN-*.md` desta pasta (concatenadas em `docs/manual/manual-parceiro.md`). Sumário clicável (PDF: links internos; Word: campo TOC com `\h`).

Fonte da verdade do menu: `app/Support/Menu/PartnerNav.php`. Rotas: `routes/web.php` (prefixo `/partner`). Permissões: `PartnerAccessGate` + `PartnerPermissionCatalog`.

## Partes (ordem do manual)
| # | Parte | Telas / rotas | Estado |
|---|---|---|---|
| 00 | Introdução e como usar o manual | visão geral, perfis, acesso, glossário geral | concluída v0.1 |
| 01 | Portal: Principal (dashboard) e Buscar notas | `partner.main.viability`, `partner.search.notes` | concluída v0.1 |
| 02 | Viabilidade | À viabilizar, formulário `forms.viability`, Em tratativa, Tácitas a justificar, Histórico | concluída v0.1 |
| 03 | Informes de conclusão | Informar conclusão, Rejeitados (+reinformar), Entregar ADS, Solicitações de ADS, Obras concluídas, Equipamentos declarados | concluída v0.1 |
| 04 | Informes parciais | Informar parcialmente, Obras parciais informadas | concluída v0.1 |
| 05 | Reclamações | Aguardando resolução, ver/responder, Meu histórico | concluída v0.1 |
| 06 | Notas D5 | Aguardando, Rejeitadas, Meu histórico | concluída v0.1 |
| 07 | Encerramento | Pendências, obra, pendência, Meu histórico | concluída v0.1 |
| 08 | Administração (gerenciamento de usuários) | Usuários (lista, criar, editar, importar em massa, redefinir senha, desativar/restaurar), Auditoria | concluída v0.1 |
| 09 | Anexos | Glossário, perguntas frequentes, resumo em 30 segundos, controle de versões | concluída v0.1 |

## Regras
- Padrão EDP aprovado (ver memória feedback_edp_word_template); censurar PEP, pessoas ("Usuário N") e cliente.
- Telas que gravam dados: retrato do banco antes e restauração depois (`snapshot_tables.php` / `restore_new_rows.php`). Nunca confirmar ações irreversíveis.
- Cada parte: visão geral, como chegar, colunas/botões numerados, passo a passo, dúvidas da parte.
- Marcar o estado aqui ao concluir cada parte.

## Andamento
- 2026-11-11: plano fechado; sumário clicável implementado no PDF (`scripts/manual/build_pdf.mjs`, âncoras `#sec-N`); levantamento de 23 telas feito (prints brutos no scratchpad, `pt_*.png`). Todas abrem para o superadm; **`/partner/ads_requests` deu 504 (timeout) — repetir com timeout maior**.
- Dashboard (Principal): hero, filtros (mês/datas), 4 cartões do painel executivo (ADS final solicitado, ADS parcial solicitado, entregas em atraso, a vencer em 3 dias), aviso de valores informativos, 6 gráficos (ver `docs/partner/DASHBOARD_PARCEIRA.md`), Exportar resumo / pendências.
- Próximo passo: parte 00 + 01 (texto + capturas numeradas), depois 02…08 em ordem, gerando PDF/Word parcial a cada parte.
- 2026-11-11: **nomes de empresas parceiras sempre borrados** nos prints (`capture_lib.mjs`, arquivo local `companies_names.json`). A tela Administração → Usuários vem vazia para a empresa "Edp Espirito Santo"; para a parte 08 escolher uma empresa parceira no filtro do portal.
- 2026-11-11: **v0.1 gerada** (`scripts/manual/build_parceiro.sh` → `docs/manual/manual-parceiro.{md,pdf,docx}`, 62 págs, 50 figuras, sumário clicável). Lacunas conhecidas: sem print de Solicitações de ADS (504 por timeout), do formulário de Entrega de ADS e do parcial após *Processar* (exigem arquivo/informe liberado), do atendimento de Reclamações (sem demandas), do quadro "Seu retorno" do Encerramento (perfil observador) e de Tácitas com itens. Banco: só `users.company_id` do superadm foi trocado para capturar Administração e restaurado (verificado).
