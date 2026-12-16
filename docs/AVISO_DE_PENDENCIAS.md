# Aviso diário de pendências

Todo dia, na primeira tela que a pessoa abre, uma janela lista o que está com ela e **venceu, vence hoje ou vence no próximo dia**. Cada linha tem o botão **Abrir**, que leva direto à pendência. A janela só para de aparecer quando a pessoa clica em **Confirmar, estou ciente**, e volta no dia seguinte enquanto houver algo vencido ou vencendo.

## Regras

| Situação | O que acontece |
|---|---|
| Nada vencido nem vencendo | A janela não abre |
| Confirmou | Só volta no dia seguinte |
| Clicou em "Abrir" sem confirmar | Espera 30 minutos (`SNOOZE_MINUTES`) para a pessoa trabalhar e volta na próxima tela |
| Trocou de tela sem confirmar | Abre de novo |
| Esc ou clique fora | Não fecha |
| Empreiteira (`onlyparner`) | Nunca aparece |
| Vendo o sistema como outro usuário | Nunca aparece, e nada é registrado |

## De onde vem cada pendência

O aviso não calcula prazo: lê a regra que já vale na tela do assunto.

| Assunto | Prazo | Abre em |
|---|---|---|
| Atividade | Idade e prazo do Meu painel (`ProcessClock`, Administração → Configurações → Prazos do processo pós-obra) | Lista ou Acompanhamento da atividade, com a nota na busca |
| RI para resolver | `dueAt` do módulo de RI | Detalhe do RI |
| RI para validar | `validationDueAt` do módulo de RI | Detalhe do RI |
| Reclamação | `protest_jobs.sla_due_at` | A reclamação |

**Hoje só Fiscalização e Medição têm prazo de atividade.** As outras (Desenho, Levantamento, Análise, Encerramento, Fluxo reverso…) não têm limite parametrizado, então não entram. Quando ganharem limite no `ProcessClock`, entram sozinhas. RI sem prazo configurado também não entra.

## Peças

| Peça | Onde |
|---|---|
| Regras e fontes | `App\Services\PendingAlert\PendingAlertService`, linha em `PendingItem` |
| Confirmação e espera | tabela `pending_alert_states` (uma linha por usuário) |
| Janela | `GET` e `POST /avisos/pendencias` (`PendingAlertController`), `resources/views/pending-alert/modal.blade.php` |
| Gancho nos layouts `padrao` e `padrao_ext` | `<x-nav.pending-alert>`: uma consulta por página e, depois de confirmar, nada |
| Comportamento e aparência | `resources/js/ops/pending-alert.js`, `resources/sass/ops/_pending-alert.scss` |
| Testes | `tests/Feature/PendingAlertTest.php` |

A lista é buscada depois que a tela abre, então não atrasa nenhuma página. Sem a tabela (código novo antes da migration), o aviso só não aparece.

## Acrescentar um assunto

Um método novo no `PendingAlertService` que devolve `PendingItem`s e a chamada dele em `itemsFor`. Use o prazo da regra dona do assunto, o endereço que abre a pendência já localizada e um ícone em `modal.blade.php`.
