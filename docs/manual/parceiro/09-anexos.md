## 12. Glossário

| Termo | O que é |
|---|---|
| **Parceira / empreiteira** | Empresa contratada pela EDP para executar obras e serviços. |
| **Nota / OV** | Número do serviço no SAP (nota) ou da ordem de venda (OV). É a "chave" de busca em quase todas as telas. |
| **Ordem** | Ordem de execução ligada à nota. Uma nota pode ter várias ordens. |
| **Diagrama** | Identificação do projeto; também aceita na busca de obras. |
| **Rubrica** | Tipo/classe do serviço (ex.: Expansão, Recomposição, Remoção, Mercado). |
| **Criticidade** | Urgência da obra: *Normal*, *Emergente* ou *Informativo*. |
| **Viabilidade** | Vistoria que diz se o projeto pode ser executado como está ou precisa de alteração. |
| **FTVEO / FVTO** | Ficha Técnica de Viabilidade e Execução de Obras: o checklist impresso para a vistoria. |
| **Tratativa** | Conversa entre a parceira e a engenharia depois que a viabilidade é rejeitada. |
| **Tácita** | Viabilidade que venceu o prazo sem resposta. Precisa de justificativa. |
| **Informe de conclusão** | Declaração de que a obra foi concluída, com ordens, datas, equipamentos e evidências. |
| **Informe parcial** | Entrega por etapas, com ADS parcial e pagamento da parte entregue. |
| **Reinformar** | Corrigir e reenviar um informe rejeitado. |
| **ADS** | Documento de entrega da obra, enviado pela parceira em até 3 dias úteis depois da conclusão informada. |
| **ASBUILT** | Projeto "como construído": mostra o que realmente foi executado. Obrigatório quando há alteração no projeto. |
| **Escopo** | Parte da obra que o informe cobre: *Geral*, *Ligação* etc. |
| **Equipe WPA** | Equipe que executou a obra, informada no formulário. |
| **DD** | Número da DD (o último relacionado à obra), pedido no formulário de informe. |
| **Fiscalização** | Conferência da EDP de que a obra foi executada como informado. |
| **Medição** | Etapa em que a EDP mede o que foi executado para pagar. |
| **D5** | Nota de reparo/serviço complementar despachada para a parceira concluir. *Passivo* é uma D5 antiga importada. |
| **PEP** | Código do projeto financeiro (ex.: D/000000-0). Nas imagens aparece parcialmente oculto. |
| **Reclamação / Medida / Job** | Reclamação de cliente → medida (ação corretiva) → Job (a atividade que você executa). |
| **SLA** | Prazo de atendimento da atividade. Passa a contar quando você clica em **Iniciar atividade**. |
| **Pendência de encerramento** | Pedido do Encerramento para resolver algo que impede fechar a ordem (material, MIGO, documentos). |
| **MIGO** | Movimentação de material no SAP. *MIGO pendente* significa que a baixa do material não foi feita. |
| **Trava a ordem** | A ordem não avança enquanto a pendência não for respondida. |
| **Depósito bloqueado** | Pendência que impede o encerramento financeiro da ordem. |
| **Administrador da parceira** | Usuário da parceira que cadastra e gerencia os usuários da própria empresa. |

---

## 13. Dúvidas frequentes

**Não vejo um item do menu.** Cada usuário só vê o que a empresa e o seu perfil permitem. Peça ao **administrador da parceira** para liberar.

**Esqueci a senha.** Peça ao administrador da parceira para **redefinir a senha**. No próximo acesso o SICODE pede uma nova.

**A lista está vazia, mas devia ter obras.** Limpe os **filtros** (botão **Limpar**) e confira o **período**. Os filtros ficam gravados no endereço da página.

**Preciso de uma planilha.** Use **Exportar Excel** (ou **Exportar CSV**) na própria tela; ele respeita os filtros.

**Quanto tempo tenho para entregar a ADS?** 3 dias úteis depois da conclusão informada. As entregas atrasadas aparecem em vermelho no **Principal**.

**Informei uma obra por engano.** Fale com a fiscalização da EDP. Sem a devolução, o informe não aparece para reinformar.

**Mandei um arquivo que não abre.** Respeite os formatos e tamanhos informados na tela do envio e tente de novo.

**Um botão não responde.** Aguarde alguns segundos e atualize a página (F5). Se continuar, fale com o suporte do SICODE da EDP informando a tela e o número da nota.

---

## Resumo em 30 segundos

1. Comece pelo **Principal**: veja o que está atrasado, o que venceu e o que foi devolvido.
2. **Viabilidade:** *À viabilizar* → vistoria → **⋮ → Encerrar atividade** (entrega da viabilidade). Rejeitada? Responda em *Em tratativa*. Venceu? Justifique em *Tácitas*.
3. **Obra concluída:** *Informar conclusão de obras* → escolha ordens, datas e evidências → termo de aceite → **Enviar informe**. Em seguida, **Entregar ADS** em até 3 dias úteis. Rejeitado? **Informes rejeitados → Reinformar**.
4. **Entrega por etapas:** *Informar parcialmente* e acompanhe em *Obras parciais informadas*.
5. **D5, reclamações e encerramento:** conclua as **D5**, **inicie e encerre** os Jobs de reclamação e **responda as pendências de encerramento** com evidências.
6. **Administrador?** Cadastre, redefina senhas e desative usuários em **Administração**.

---

## Controle de versões

| Versão | Data | Descrição | Autor |
|---|---|---|---|
| 0.1 | 11/11/2026 | Primeira versão: portal, painel, buscar notas, viabilidade, informes de conclusão e parciais, reclamações, D5, encerramento e administração de usuários. | Will Oliveira |
