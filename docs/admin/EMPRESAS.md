# Empresas e contratos

Administração → Cadastros → **Empresas e contratos** (`admin.company.list`). É a única tela do assunto: empresa, unidade,
endereço, centro/depósito, contrato, atividade liberada e permissões da parceira. A antiga tela de Contratos
(`admin.company.contracts_list`) só redireciona para cá.

## Peças

| Peça | Papel |
|---|---|
| `Admin\Company\Table` | lista, cartões, filtros, desativar/reativar |
| `Admin\Company\Action\Update` | cadastro completo em um modal com seções (`openModal(id, seção)`) |
| `Admin\Company\Create` | nova empresa ou unidade; ao salvar abre o cadastro em Contratos |
| `Admin\Company\Bulk` | planilha em massa |
| `CompanyListQuery` | consulta única da tela, dos cartões e do Excel |
| `CompanyAdminService` | regras de gravação (erros 570 a 575) |
| `ContractTerm` | régua da vigência |
| `ExportCompanyListJob` | Excel, uma linha por contrato |

## Regras

- **Vigência:** vale o contrato que termina por último. Vencendo = até 60 dias do fim. Contrato sem data não vence.
- **Desativar:** recusado se houver usuário com acesso (570) ou unidade ativa (571). É a mesma regra da planilha.
  O cadastro fica guardado, com endereços, e pode ser reativado.
- **Contrato:** número, validade, tipo e ao menos uma atividade são obrigatórios. O número não se repete na mesma empresa
  (573). Contrato ligado a usuários não é removido (572).
- **Item de outra empresa** é recusado (574). Associação de unidade inválida: 575.
- **Permissões** só são gravadas quando alguém muda algo nelas.
- "Salvar alterações" vale para Dados e Permissões. As outras seções gravam item a item.

Testes: `tests/Feature/AdminCompaniesManagementTest.php`, `AdminCompanyModalTest.php`, `AdminCompanyBulkTest.php`.
