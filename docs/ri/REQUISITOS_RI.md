# Retorno Interno (RI): requisitos iniciais

Levantados em 2026-11-30, no workspace D5. Detalhados e implementados no módulo `app/Services/InternalReturn/` (decisões em [PLANO_RI.md](PLANO_RI.md) §6, código em §8).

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

## Respondido (antes em aberto)
- **Quem abre um RI e de qual tela:** cada origem registrada em `config/internal_returns.php` pede pela tela dela, sempre pelo contrato `InternalReturns` (Encerramento, Órgão externo, Engenharia, Responsável, Análise de Projeto, aprovação tácita, Contratação, contestação da parceira e Medição → Fiscalização). As rotas origem × destino ficam em Administração → Configurações → Retorno interno.
- **Onde o prazo é configurado:** por atividade de destino, em Administração → Configurações → Retorno interno (padrão: 2 dias úteis a partir do despacho ao executor). Região = deployment próprio, então cada banco tem a sua configuração. A validação pela origem tem prazo próprio (ou nenhum, como na Contratação).
- **Como incomodar o usuário:** lembrete diário por notificação, destaque no topo da HOME, contador no topbar (Ocorrências → Retorno interno) e telas Meus RIs / Pool.
- **Estouro de prazo:** selo vermelho e o caso fica registrado (evento `breached`, aviso ao executor uma vez) para mensurar; sem bloqueio.

## Ainda em aberto
- Prazo maior para Levantamento e Fiscalização: valores a definir (hoje o padrão de 2 dias úteis, ajustável na configuração).
- Relação do prazo do RI com a spec de prazos de processo (`docs/prazos/PRAZOS_DE_PROCESSO.md`).
- Fase 6: leitores antigos de `reclaims` fora do módulo migram aos poucos para o `InternalReturnQuery` (catraca em `tests/Unit/InternalReturn/legacy_baseline.php`).

## Andamento
- 2026-11-30: fase de **estudo** (rever todo o processo do RI). Proposta do módulo e decisões pendentes em [PLANO_RI.md](PLANO_RI.md) (§6).
- 2026-12-10: Fases 0 a 5 implementadas, Fase 6 iniciada, origem Medição → Fiscalização e Pool do RI (log em [PLANO_RI.md](PLANO_RI.md)).
