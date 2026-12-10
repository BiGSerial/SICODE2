# Retorno Interno (RI): requisitos iniciais

Levantados em 2026-11-30, no workspace D5. Ainda falta detalhar antes de implementar.

## O que é
- RI é a atividade gerada quando uma atividade específica errou, ou deixou faltar algo, e precisa ser corrigida ou complementada.
- Qualquer atividade pode gerar um RI.

## Regras
- **Prioridade:** a produção de RI tem prioridade sobre as demais.
- **Prazo de resolução:** 2 dias em média, configurável, como já acontece na Fiscalização e no Levantamento.
- **Transparente:** o RI não pode atrapalhar as atividades que já estão em aberto.
- **Insistente:** o RI precisa incomodar os usuários atribuídos enquanto eles tiverem RI aberto.

## Leitura antes de começar
- `docs/encerramento/CAIXAS_PENDENCIAS_E_RI_CHECKLIST.md`: o contrato do RI no Encerramento, as fases e o log. Conferir se o RI deste documento é o mesmo conceito ou se o generaliza.
- `docs/prazos/PRAZOS_DE_PROCESSO.md`: os prazos de processo auditáveis.
- `docs/PADRAO_LISTAS_OPERACIONAIS.md`: `Deadline`, `RowState`, D5 e RI dentro do selo.

## Em aberto
- Quem abre um RI e a partir de qual tela.
- Onde o prazo é configurado: por atividade ou por região.
- Como "incomodar" o usuário: contador no topbar, notificação, banner ou bloqueio.
- O que acontece quando o prazo estoura.

## Andamento
- 2026-11-30: fase de **estudo** (rever todo o processo do RI). Proposta do módulo e decisões pendentes em [PLANO_RI.md](PLANO_RI.md) (§6). Nada implementado.
