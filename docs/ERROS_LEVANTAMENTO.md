# Levantamento dos disparos de erro (2026-12-10)

Inventário de **todo `throw` em `app/`** e de **todo `catch` amplo (`\Throwable`/`\Exception`) nas telas (`app/Http`)**, para alimentar o catálogo `docs/ERROS.md`. Gerado por `python3 scripts/errors/levantamento.py` (busca por regex: pode ter falso positivo pontual). Reexecute depois de mexer em erros.

## 1. Números

| Item | Qtde |
|---|---:|
| `throw` no total | 591 |
| Com código próprio (`ErrorCode::X`) | 165 |
| Com código da área (exceção `CodedException` sem caso específico) | 82 |
| Relança a exceção capturada | 78 |
| Validação de formulário (`ValidationException`, fica fora do catálogo) | 24 |
| **Sem código** | **242** |
| &nbsp;&nbsp;chega à tela | 133 |
| &nbsp;&nbsp;interno (job, comando, infraestrutura) | 109 |
| `catch` amplo nas telas | 234 |
| &nbsp;&nbsp;com código | 178 |
| &nbsp;&nbsp;getMessage() cru | 0 |
| &nbsp;&nbsp;texto genérico | 0 |
| &nbsp;&nbsp;só log | 8 |
| &nbsp;&nbsp;silencioso/fallback | 48 |

Regras sem código que chegam à tela, quando passam por `catch` amplo já tratado, aparecem com o 9xx da área e referência (`UnexpectedError::message`). Falta dar a elas código próprio (seção 2).

## 2. Regras sem código, por área

| Área | Sem código | Chega à tela | Interno |
|---|---:|---:|---:|
| Jobs (exportações/sync) | 66 | 0 | 66 |
| Jurídico | 24 | 24 | 0 |
| Infra | 19 | 0 | 19 |
| Catálogos | 18 | 18 | 0 |
| D5 | 15 | 15 | 0 |
| Medição (contexto) | 15 | 15 | 0 |
| Comandos | 14 | 0 | 14 |
| Encerramento | 13 | 10 | 3 |
| Administração | 10 | 10 | 0 |
| Reclamações | 8 | 3 | 5 |
| Outros | 6 | 6 | 0 |
| Importação manual | 6 | 6 | 0 |
| Project Review | 4 | 4 | 0 |
| Levantamento | 4 | 4 | 0 |
| Contratação | 3 | 3 | 0 |
| Serviços (telas) | 3 | 3 | 0 |
| Fiscalização | 3 | 3 | 0 |
| Viabilidade | 3 | 1 | 2 |
| Validação de projeto | 3 | 3 | 0 |
| Configuração | 2 | 2 | 0 |
| Cancelamento | 2 | 2 | 0 |
| Produção | 1 | 1 | 0 |

## 3. `catch` amplo nas telas ainda sem código

Nenhum.

## 4. Apêndice: todo `throw` sem código

### Jobs (exportações/sync)

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Jobs/Ads/AdsDashboardExportJob.php` | 71 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Ads/ExportAdsRequestsHistoryJob.php` | 106 | RuntimeException | interno | Arquivo nao foi gerado no disco esperado. |
| `Jobs/Ads/ExportResponsibleAdsRequestsJob.php` | 68 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Construction/ExportHistHiringJob.php` | 153 | RuntimeException | interno | Arquivo nao foi gerado no disco esperado. |
| `Jobs/Dispatchs/ActivityDashboardExportJob.php` | 64 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Dispatchs/ExportCancellationHistoryJob.php` | 84 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Dispatchs/ExportCancellationQueueJob.php` | 95 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Dispatchs/ExportDispatchDrawingMainJob.php` | 48 | RuntimeException | interno | Usuário ou serviço não encontrado para exportação. |
| `Jobs/Dispatchs/ExportDispatchDrawingMainJob.php` | 82 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Dispatchs/ExportDispatchPaymentJob.php` | 56 | RuntimeException | interno | Serviço inválido para export. |
| `Jobs/Dispatchs/ExportDispatchPaymentJob.php` | 302 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Dispatchs/ExportDispatchSupervisionJob.php` | 60 | RuntimeException | interno | Usuário ou atividade não encontrados para a exportação. |
| `Jobs/Dispatchs/ExportDispatchSupervisionJob.php` | 85 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Dispatchs/ExportDispatchSurveyJob.php` | 43 | RuntimeException | interno | Serviço não encontrado para exportação. |
| `Jobs/Dispatchs/ExportPartnerDispatchJob.php` | 49 | RuntimeException | interno | Componente Partner inválido para exportação. |
| `Jobs/Dispatchs/ExportPartnerDispatchJob.php` | 130 | RuntimeException | interno | Arquivo de exportação não foi criado. |
| `Jobs/Dispatchs/ExportPartnerDispatchJob.php` | 173 | RuntimeException | interno | Export Partner não mapeado: {$kind}/ |
| `Jobs/Dispatchs/ExportReturnD5Job.php` | 67 | RuntimeException | interno | Serviço inválido para exportar os retornos internos. |
| `Jobs/Dispatchs/ExportReturnD5Job.php` | 80 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Engineers/ExportAdsSituationJob.php` | 69 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Engineers/ExportPartialHistoryJob.php` | 65 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Engineers/ExportWaitingFiveNotesJob.php` | 106 | RuntimeException | interno | Arquivo nao foi gerado. |
| `Jobs/Engineers/InformDashboardExportJob.php` | 73 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Engineers/PepAlertsExportJob.php` | 81 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Engineers/ViabilityDashboardExportJob.php` | 80 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Engineers/WorkedListExportJob.php` | 86 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/ExportFiveNotesJob.php` | 77 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/ExportPendingD5CreateJob.php` | 72 | RuntimeException | interno | Arquivo nao foi gerado. |
| `Jobs/ExportSupervisionList.php` | 80 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Files/GenerateFileDownloadBatchJob.php` | 49 | RuntimeException | interno | Não foi possível criar o arquivo ZIP. |
| `Jobs/Files/GenerateFileDownloadBatchJob.php` | 70 | RuntimeException | interno | Checksum divergente ou cópia inválida para  |
| `Jobs/Files/GenerateFileDownloadBatchJob.php` | 83 | RuntimeException | interno | Nenhum arquivo disponível para compactação. |
| `Jobs/Home/PersonalProductionsJob.php` | 75 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Partner/ExportDeclaredEquipmentJob.php` | 74 | RuntimeException | interno | Arquivo nao foi gerado no disco esperado. |
| `Jobs/Partner/ExportDeclaredEquipmentJob.php` | 107 | RuntimeException | interno | Nao foi possivel criar o arquivo CSV. |
| `Jobs/ProjectValidation/ExportProjectValidationJob.php` | 80 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ExportCancellationListJob.php` | 91 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ExportExternalReclaimsJob.php` | 60 | RuntimeException | interno | Arquivo nao foi gerado. |
| `Jobs/Reports/ExportFiveNoteActionHistoryReportJob.php` | 78 | RuntimeException | interno | Arquivo nao foi gerado. |
| `Jobs/Reports/ExportFiveNoteReportJob.php` | 57 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportGeneralSicodeReportJob.php` | 80 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ExportHistoricRejectedListJob.php` | 101 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ExportInformAdsTacitaReportJob.php` | 63 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportInternalReclaimsJob.php` | 67 | RuntimeException | interno | Arquivo nao foi gerado. |
| `Jobs/Reports/ExportPostWorkProcessReportJob.php` | 61 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportProjectReviewGovernanceJob.php` | 61 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportProjectReviewHistoryListJob.php` | 66 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportProjectReviewQueueListJob.php` | 59 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportQualityReportJob.php` | 52 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Reports/ExportReturnWorkReportsJob.php` | 115 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ExportUserListJob.php` | 83 | RuntimeException | interno | Arquivo nao foi gerado. |
| `Jobs/Reports/ExportViabilityReportJob.php` | 58 | RuntimeException | interno | Arquivo nao foi gerado no disco esperado. |
| `Jobs/Reports/ExportWorkreportsJob.php` | 62 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/OvStatusAgingExportJob.php` | 68 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ProductionLegacyLayoutExportJob.php` | 76 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ProductionReportExportJob.php` | 74 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/ProjectDeadlineExportJob.php` | 81 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Reports/TeamPanelExportJob.php` | 88 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Services/ExportCancellationExecutionHistoryJob.php` | 87 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Services/ExportCancellationExecutionOrdersJob.php` | 62 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Services/ExportExternalOrganReleasedWorksJob.php` | 51 | RuntimeException | interno | Nenhum registro informado para exportação. |
| `Jobs/Services/ExportExternalOrganReleasedWorksJob.php` | 61 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Services/ExportLevantamentoProductionListJob.php` | 129 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Services/ExportNoteAccompanyListJob.php` | 110 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/Services/ExportSupervisionProductionListJob.php` | 120 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Jobs/System/ForceScheduledEventJob.php` | 54 | RuntimeException | interno | Execucao manual do schedule falhou com exit code {$exitCode}.  |

### Jurídico

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Legal/Controller/DemandDetail.php` | 870 | InvalidArgumentException | tela | Ação de status não permitida neste contexto. |
| `Models/SicodeSql/Legal/LegalCaseSummary.php` | 22 | LogicException | tela | LegalCaseSummary is read-only. |
| `Models/SicodeSql/Legal/LegalCaseSummary.php` | 27 | LogicException | tela | LegalCaseSummary is read-only. |
| `Services/Legal/LegalDemandFileService.php` | 156 | InvalidArgumentException | tela | Demanda não permite anexar arquivo neste status. |
| `Services/Legal/LegalDemandFileService.php` | 163 | InvalidArgumentException | tela | Visibilidade inválida: {$visibility} |
| `Services/Legal/LegalDemandFileService.php` | 170 | InvalidArgumentException | tela | Arquivo já removido logicamente. |
| `Services/Legal/LegalDemandFileService.php` | 177 | InvalidArgumentException | tela | Sem permissão: {$permission} |
| `Services/Legal/LegalDemandSubdemandWorkflowService.php` | 273 | InvalidArgumentException | tela | A subdemanda já está no status informado. |
| `Services/Legal/LegalDemandSubdemandWorkflowService.php` | 295 | InvalidArgumentException | tela | Transição inválida: %s -> %s |
| `Services/Legal/LegalDemandSubdemandWorkflowService.php` | 299 | InvalidArgumentException | tela | Motivo obrigatório para encerramento pelo controlador. |
| `Services/Legal/LegalDemandWorkflowService.php` | 50 | InvalidArgumentException | tela | Envio exige usuário destino ou equipe destino. |
| `Services/Legal/LegalDemandWorkflowService.php` | 117 | InvalidArgumentException | tela | Resposta exige texto, evidência ou justificativa de impossibilidade. |
| `Services/Legal/LegalDemandWorkflowService.php` | 154 | InvalidArgumentException | tela | Nome do executante externo é obrigatório. |
| `Services/Legal/LegalDemandWorkflowService.php` | 159 | InvalidArgumentException | tela | Resposta exige texto, evidência ou justificativa de impossibilidade. |
| `Services/Legal/LegalDemandWorkflowService.php` | 276 | InvalidArgumentException | tela | Protocolo externo é obrigatório. |
| `Services/Legal/LegalDemandWorkflowService.php` | 315 | InvalidArgumentException | tela | Comentário não pode ser vazio. |
| `Services/Legal/LegalDemandWorkflowService.php` | 334 | InvalidArgumentException | tela | Demanda encerrada/cancelada não permite esta ação. |
| `Services/Legal/LegalDemandWorkflowService.php` | 344 | InvalidArgumentException | tela | Transição bloqueada para {$action} no status {$current}. |
| `Services/Legal/LegalDemandWorkflowService.php` | 351 | InvalidArgumentException | tela | Sem permissão: {$permission} |
| `Services/Legal/LegalDemandWorkflowService.php` | 363 | InvalidArgumentException | tela | Sem permissão:  |
| `Services/Legal/LegalDemandWorkflowService.php` | 449 | InvalidArgumentException | tela | Não é possível fechar a demanda principal: existem subdemandas em aberto. |
| `Services/Legal/LegalImportService.php` | 143 | InvalidArgumentException | tela | Fonte juridica invalida: {$sourceType} |
| `Services/Legal/LegalImportService.php` | 172 | InvalidArgumentException | tela | Fonte juridica invalida: {$sourceType} |
| `Support/Legal/LegalPartyDocument.php` | 40 | InvalidArgumentException | tela | CPF/CNPJ inválido. |

### Infra

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Infrastructure/Holidays/FeriadosApiClient.php` | 17 | RuntimeException | interno | A chave FERIADOS_API_KEY não foi configurada. |
| `Infrastructure/Holidays/FeriadosApiClient.php` | 32 | RuntimeException | interno | UF inválida. |
| `Infrastructure/Holidays/FeriadosApiClient.php` | 36 | RuntimeException | interno | Ano inválido. |
| `Infrastructure/Holidays/FeriadosApiClient.php` | 48 | RuntimeException | interno | Resposta inválida da Feriados API. |
| `Services/Database/MysqlToSqlServerExporter.php` | 149 | InvalidArgumentException | interno | A conexão de origem precisa ser MySQL/MariaDB. Driver atual: {$sourceDriver}. |
| `Services/Database/MysqlToSqlServerExporter.php` | 153 | InvalidArgumentException | interno | A conexão de destino precisa ser SQL Server. Driver atual: {$destinationDriver}. |
| `Services/Database/MysqlToSqlServerExporter.php` | 162 | InvalidArgumentException | interno | Confirme o banco de destino com --confirm-destination={$destinationDatabase}.  |
| `Services/Files/EvidenceFileService.php` | 119 | RuntimeException | interno | Arquivo de evidencia nao encontrado no storage. |
| `Services/Files/FileStorageService.php` | 213 | RuntimeException | interno | Arquivo não encontrado no storage. |
| `Services/Files/FileUploadService.php` | 58 | RuntimeException | interno | Arquivo não encontrado após gravação. |
| `Services/Files/FileUploadService.php` | 109 | RuntimeException | interno | Falha ao renomear arquivo no disco. |
| `Services/Holidays/HolidayImportService.php` | 26 | RuntimeException | interno | Resposta da Feriados API sem a coleção feriados. |
| `Services/Holidays/HolidayImportService.php` | 32 | RuntimeException | interno | A Feriados API retornou mais de uma página. Ajuste a importação antes de confirmar. |
| `Services/Holidays/HolidayImportService.php` | 78 | RuntimeException | interno | UF inválida. |
| `Services/Holidays/NormalizeImportedHoliday.php` | 16 | RuntimeException | interno | O feriado {$rawDate} não pertence ao ano {$year}. |
| `Services/Holidays/NormalizeImportedHoliday.php` | 21 | RuntimeException | interno | Nome de feriado não informado para {$rawDate}. |
| `Services/Holidays/NormalizeImportedHoliday.php` | 53 | RuntimeException | interno | Data de feriado inválida: {$rawDate} |
| `Support/Database/GuardedTableRecreator.php` | 76 | RuntimeException | interno | A tabela `{$table}` não pertence ao módulo Encerramento: recriação recusada. |
| `Support/Database/GuardedTableRecreator.php` | 91 | RuntimeException | interno | A tabela `{$table}` é referenciada por tabelas de fora do módulo ({$names}): recriação abortada, nada foi descartado. |

### Catálogos

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Services/Catalog/CatalogService.php` | 25 | CatalogException | tela | Catálogo desconhecido. |
| `Services/Catalog/CatalogService.php` | 27 | CatalogException | tela | Nível desconhecido. |
| `Services/Catalog/CatalogService.php` | 80 | CatalogException | tela | Cole ao menos um nome (um por linha). |
| `Services/Catalog/CatalogService.php` | 122 | CatalogException | tela | Este cadastro não tem ativar/desativar. |
| `Services/Catalog/CatalogService.php` | 136 | CatalogException | tela | Opção desconhecida. |
| `Services/Catalog/CatalogService.php` | 143 | CatalogException | tela | Deixe ao menos uma opção ligada ( |
| `Services/Catalog/CatalogService.php` | 155 | CatalogException | tela | Este cadastro é ordenado por nome. |
| `Services/Catalog/CatalogService.php` | 183 | CatalogException | tela | Não dá para excluir:  |
| `Services/Catalog/CatalogService.php` | 231 | CatalogException | tela | Registro não encontrado: atualize a página. |
| `Services/Catalog/CatalogService.php` | 237 | CatalogException | tela | Escolha primeiro o item de cima. |
| `Services/Catalog/CatalogService.php` | 269 | CatalogException | tela | Informe o nome. |
| `Services/Catalog/CatalogService.php` | 273 | CatalogException | tela | O nome pode ter até  |
| `Services/Catalog/CatalogService.php` | 300 | CatalogException | tela | Deixe ao menos uma opção ligada ( |
| `Services/Catalog/CatalogService.php` | 308 | CatalogException | tela | O código " |
| `Services/Catalog/CatalogService.php` | 325 | CatalogException | tela | Já existe " |
| `Services/Catalog/CatalogService.php` | 333 | CatalogException | tela | Use ao menos uma letra ou número no nome. |
| `Services/Catalog/CatalogService.php` | 341 | CatalogException | tela | Já existe um item com nome equivalente (" |
| `Services/Catalog/CatalogService.php` | 381 | CatalogException | tela | Não foi possível salvar: o nome já existe ou o item está em uso. |

### D5

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Components/D5/D5details.php` | 109 | InvalidArgumentException | tela | Grupo de evidências inválido. |
| `Http/Livewire/Partner/FiveNote/Actions/FinishD5.php` | 273 | RuntimeException | tela | D5 não encontrada para encerramento. |
| `Http/Livewire/Partner/FiveNote/Actions/FinishD5.php` | 419 | InvalidArgumentException | tela | Grupo de evidências inválido. |
| `Services/D5/D5WorkflowService.php` | 38 | DomainException | tela | D5 sem nota vinculada nao pode gerar evento de criacao. |
| `Services/D5/D5WorkflowService.php` | 82 | DomainException | tela | Transicao invalida: para liberar a empreiteira, D5 deve estar paga e visivel. |
| `Services/D5/D5WorkflowService.php` | 104 | DomainException | tela | Transicao invalida: conclusao da empreiteira exige D5 concluida e sem devolucao pendente. |
| `Services/D5/D5WorkflowService.php` | 141 | DomainException | tela | Transicao invalida: retorno com pendencia exige devolucao aberta, sem conclusao e sem supervisao aprovada. |
| `Services/D5/D5WorkflowService.php` | 163 | DomainException | tela | Transicao invalida: aprovacao da fiscalizacao exige D5 concluida, fiscalizada, ativa e sem devolucao pendente. |
| `Services/D5/D5WorkflowService.php` | 185 | DomainException | tela | Transicao invalida: arquivamento exige retorno concluido, fiscalizado e sem devolucao pendente. |
| `Services/D5/FiveNoteUnlinker.php` | 53 | RuntimeException | tela | A Production #{$production->id} é um Retorno de D5 na Medição e só existe por causa da D5. Exclua a Production em vez de desmarcar. |
| `Services/D5/FiveNoteUnlinker.php` | 106 | RuntimeException | tela | A Production # |
| `Services/Payment/PaymentD5CreationService.php` | 72 | DomainException | tela | O fiscal selecionado não encerrou uma atividade desta Nota. |
| `Services/Payment/PaymentD5CreationService.php` | 121 | DomainException | tela | Esta atividade não pode criar uma D5 (já tem D5, é parcial ou não é de 1º ciclo). |
| `Services/Payment/PaymentD5CreationService.php` | 127 | DomainException | tela | Já existe uma D5 para o informe desta Nota. Use a opção "é sobre a D5" ao abrir a atividade. |
| `Services/Payment/PaymentD5CreationService.php` | 147 | DomainException | tela | Já existe uma D5 com este número ou para este informe. |

### Medição (contexto)

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Models/MeasurementProductionContext.php` | 82 | InvalidArgumentException | tela | O contexto de Medição deve possuir exatamente um Informe Final ou Informe Parcial. |
| `Models/MeasurementProductionContext.php` | 86 | InvalidArgumentException | tela | O ciclo de Medição informado é inválido. |
| `Models/MeasurementProductionContext.php` | 90 | InvalidArgumentException | tela | Medição parcial exige Informe Parcial e não aceita D5. |
| `Models/MeasurementProductionContext.php` | 94 | InvalidArgumentException | tela | Ciclo 1 exige Informe Final. |
| `Models/MeasurementProductionContext.php` | 98 | InvalidArgumentException | tela | Retorno de D5 exige D5 específica. |
| `Models/MeasurementProductionContext.php` | 105 | InvalidArgumentException | tela | Retorno de D5 sem Informe exige D5 passiva e elegível. |
| `Services/Payment/MeasurementProductionContextService.php` | 14 | DomainException | tela | O informe parcial não pertence à Nota/OV da Production. |
| `Services/Payment/MeasurementProductionContextService.php` | 57 | DomainException | tela | Esta Medição já está registrada para o informe # |
| `Services/Payment/MeasurementProductionContextService.php` | 70 | DomainException | tela | O informe # |
| `Services/Payment/MeasurementProductionContextService.php` | 77 | DomainException | tela | O informe # |
| `Services/Payment/MeasurementProductionContextService.php` | 81 | DomainException | tela | O informe # |
| `Services/Payment/MeasurementProductionContextService.php` | 93 | DomainException | tela | Retorno de D5 sem Informe só é permitido para D5 passiva. |
| `Services/Payment/MeasurementProductionContextService.php` | 97 | DomainException | tela | A D5 não está elegível para Retorno de D5. |
| `Services/Payment/MeasurementProductionContextService.php` | 118 | DomainException | tela | O informe não pertence à Nota/OV da Production. |
| `Services/Payment/MeasurementProductionContextService.php` | 125 | DomainException | tela | A D5 não pertence ao Informe informado. |

### Comandos

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Console/Commands/Export/SicodeExport.php` | 122 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 176 | DomainException | interno | Uma ou mais Productions não existem mais. Atualize o diagnóstico antes de tentar novamente. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 183 | DomainException | interno | Production {$production->id} não é de Medição/Pagamento. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 187 | DomainException | interno | Production {$production->id} já não está aberta; histórico não é removido por esta ferramenta. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 244 | DomainException | interno | As Productions não possuem a mesma identidade explícita. Não houve remoção. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 300 | DomainException | interno | A Production {$production->id} possui contexto divergente e não pode ser corrigida automaticamente. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 330 | DomainException | interno | Production {$production->id} possui retorno D5. Ela representa outro ciclo e não será apagada por este saneamento. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 338 | DomainException | interno | Production {$production->id} possui análise(s) # |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 347 | DomainException | interno | A Production mantida {$keep->id} já possui análise; a ferramenta não mescla análises automaticamente. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 358 | DomainException | interno | Production {$production->id} possui atribuição ou evidência de execução; ela exige saneamento manual e não será apagada. |
| `Console/Commands/Tools/DeduplicatePaymentProductions.php` | 380 | DomainException | interno | A Production mantida não possui uma identidade explícita compatível com o ciclo informado. |
| `Console/Commands/Tools/ImportSpecificOperations.php` | 187 | RuntimeException | interno | Arquivo nao legivel: {$path} |
| `Console/Commands/Tools/ManageOperationalTestNote.php` | 392 | InvalidArgumentException | interno | Preset invalido: {$preset} |
| `Console/Commands/Tools/MigrateFiveNotesFromBaseD5.php` | 391 | RuntimeException | interno | Arquivo nao legivel: {$file} |

### Encerramento

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Jobs/Closure/ExportClosureDashboardJob.php` | 55 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Closure/ExportClosureListJob.php` | 108 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Closure/ExportPartnerClosureListJob.php` | 97 | RuntimeException | interno | Arquivo não foi gerado. |
| `Models/Closure/ClosureIssueCategory.php` | 21 | RuntimeException | tela | Informe um nome válido para a categoria de pendência. |
| `Models/Closure/ClosureIssueCategory.php` | 27 | RuntimeException | tela | O identificador da categoria não pode ser alterado. |
| `Models/Closure/ClosureIssueEvent.php` | 27 | LogicException | tela | Eventos de pendência são imutáveis. |
| `Models/Closure/ClosureIssueEvent.php` | 28 | LogicException | tela | Eventos de pendência são imutáveis. |
| `Models/Closure/ClosureIssueSubcategory.php` | 21 | RuntimeException | tela | Informe um nome válido para a subcategoria de pendência. |
| `Models/Closure/ClosureIssueSubcategory.php` | 27 | RuntimeException | tela | O identificador da subcategoria não pode ser alterado. |
| `Models/Closure/ClosureOrderEvent.php` | 36 | LogicException | tela | Eventos de encerramento são imutáveis. |
| `Models/Closure/ClosureOrderEvent.php` | 37 | LogicException | tela | Eventos de encerramento são imutáveis. |
| `Models/Closure/ClosurePauseCategory.php` | 22 | RuntimeException | tela | Informe um nome válido para a causa da pausa. |
| `Models/Closure/ClosurePauseCategory.php` | 28 | RuntimeException | tela | O identificador da causa não pode ser alterado. |

### Administração

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Admin/Company/Bulk.php` | 164 | RuntimeException | tela | O arquivo enviado expirou. Envie a planilha novamente. |
| `Http/Livewire/Admin/Control/D5Edit.php` | 328 | DomainException | tela | A Production nao esta mais vinculada a esta D5. |
| `Services/Admin/Company/CompanyBulkImporter.php` | 58 | RuntimeException | tela | Outra importação em massa está em andamento. Aguarde e tente novamente. |
| `Services/Admin/Company/CompanyBulkImporter.php` | 65 | RuntimeException | tela | A planilha possui erros. Corrija e envie novamente. |
| `Services/Admin/Company/CompanyBulkImporter.php` | 85 | RuntimeException | tela | Não foi possível ler o arquivo. Envie a planilha .xlsx gerada pelo sistema. |
| `Services/Admin/Company/CompanyBulkImporter.php` | 94 | RuntimeException | tela | A aba \"{$title}\" não foi encontrada. Use a planilha gerada pelo sistema, sem renomear ou excluir abas. |
| `Services/Admin/Company/CompanyBulkImporter.php` | 102 | RuntimeException | tela | Os cabeçalhos da aba \"{$title}\" foram alterados. Baixe a planilha novamente e preencha sem mexer na primeira linha. |
| `Services/Admin/Company/CompanyBulkImporter.php` | 120 | RuntimeException | tela | A aba " |
| `Services/HierarchyService.php` | 73 | InvalidArgumentException | tela | Um usuário não pode gerenciar a si mesmo. |
| `Services/HierarchyService.php` | 90 | InvalidArgumentException | tela | Ciclo detectado: o novo gestor está na subárvore do usuário. |

### Reclamações

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Jobs/Protests/ExportClosedProtestJobsJob.php` | 50 | RuntimeException | interno | Arquivo nÇœo foi gerado no disco configurado. |
| `Jobs/Protests/ExportDispatcherMeasuresJob.php` | 50 | RuntimeException | interno | Arquivo nao foi gerado no disco configurado. |
| `Jobs/Protests/ExportMonitoringProtestJobsJob.php` | 50 | RuntimeException | interno | Arquivo não foi gerado no disco configurado. |
| `Jobs/Protests/ExportProtestJobsJob.php` | 51 | RuntimeException | interno | Arquivo não foi gerado no disco configurado. |
| `Jobs/Protests/ProtestExportListJob.php` | 167 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Models/ProtestJob.php` | 274 | DomainException | tela | Transição inválida: {$from->value} → {$to->value} |
| `Models/ProtestJob.php` | 325 | RuntimeException | tela | Status alterado em paralelo. Recarregue e tente novamente. |
| `Models/ProtestJob.php` | 443 | DomainException | tela | É obrigatório informar o resultado da medida (procedente ou improcedente) para confirmar a resolução. |

### Outros

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Closure/Work/All.php` | 185 | RuntimeException | tela | message |
| `Http/Livewire/Components/Transprod/Transprod.php` | 228 | Exception | tela | Usuário não encontrado para transferência |
| `Http/Livewire/Components/Transprod/Transprodlev.php` | 188 | Exception | tela | Usuário não encontrado para transferência |
| `Models/Note.php` | 23 | InvalidArgumentException | tela | Número de nota inválido: vazio ou 0 não pode ser gravado em notes. |
| `Services/Ads/AdsConnectionProbe.php` | 91 | RuntimeException | tela | Servidor não respondeu em  |
| `Services/HiringStatus/HiringStatusBuilder.php` | 60 | RuntimeException | tela | Nenhuma regra se aplicou à nota {$note->id} |

### Importação manual

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Services/ManualRecordImportService.php` | 59 | InvalidArgumentException | tela | Registro {$index} deve ser um objeto JSON. |
| `Services/ManualRecordImportService.php` | 88 | InvalidArgumentException | tela | Registro {$index}: cada operação precisa informar operacao. |
| `Services/ManualRecordImportService.php` | 123 | InvalidArgumentException | tela | Registro {$index}: notaEP é obrigatório e não pode ser vazio ou 0. |
| `Services/ManualRecordImportService.php` | 136 | InvalidArgumentException | tela | Registro {$index}: ordem é obrigatória. |
| `Services/ManualRecordImportService.php` | 151 | InvalidArgumentException | tela | Registro {$index}: operacoes deve ser um objeto ou array de objetos. |
| `Services/ManualRecordImportService.php` | 168 | InvalidArgumentException | tela | : campos não permitidos:  |

### Project Review

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/ProjectReview/HistoryModal.php` | 377 | RuntimeException | tela | Rodada não encontrada para edição. |
| `Http/Livewire/ProjectReview/HistoryModal.php` | 381 | RuntimeException | tela | A rodada aprovada não pode ser alterada. |
| `Services/ProjectReview/ProjectReviewDecisions.php` | 159 | RuntimeException | tela | Esta análise não está mais no histórico. Atualize a lista. |
| `Services/ProjectReview/ProjectReviewDecisions.php` | 170 | RuntimeException | tela | Nenhuma rodada decidida foi encontrada para retornar à análise. |

### Levantamento

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Services/Survey/NotExecutedRules.php` | 49 | NotExecutedException | tela | Informe se o Levantamento foi Não executado (NE). |
| `Services/Survey/NotExecutedRules.php` | 59 | NotExecutedException | tela | Informe o motivo do Não executado. |
| `Services/Survey/NotExecutedRules.php` | 69 | NotExecutedException | tela | Informe a causa do motivo " |
| `Services/Survey/NotExecutedRules.php` | 74 | NotExecutedException | tela | Descreva nas informações adicionais o motivo do Não executado. |

### Contratação

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Construction/Hiring/Actions/Viability.php` | 269 | Exception | tela | Um ou mais registros não possue(m) Ordem(ns) válida(s) para contratação |
| `Http/Livewire/Construction/Hiring/Actions/Waitinghiring.php` | 202 | Exception | tela | Um ou mais registros não foram encontrados |
| `Http/Livewire/Construction/Hiring/Actions/Waitinghiring.php` | 227 | Exception | tela | Um ou mais registros não possue(m) Ordem(ns) válida(s) para contratação |

### Serviços (telas)

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Services/Desenho/Forms/Analise.php` | 1973 | RuntimeException | tela | Não foi possível atualizar a atividade. |
| `Http/Livewire/Services/Payment/Uncancellation/RequestCreate.php` | 247 | RuntimeException | tela | Nenhuma Nota/OV cancelada selecionada. |
| `Http/Livewire/Services/Payment/Uncancellation/RequestCreate.php` | 251 | RuntimeException | tela | Busque uma Nota/OV antes de solicitar. |

### Fiscalização

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Services/Supervision/Forms/Jobform.php` | 1026 | DomainException | tela | D5 do informe/obra não encontrada para esta produção; encerramento cancelado. |
| `Http/Livewire/Services/Supervision/Forms/Jobform.php` | 1034 | DomainException | tela | Não foi possível identificar o Informe fiscalizado para criar a D5. |
| `Http/Livewire/Services/Supervision/Forms/Jobform.php` | 1122 | DomainException | tela | Informe da obra não encontrado para registrar a rejeição. |

### Viabilidade

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Jobs/Viability/ExportViabilityInProgressJob.php` | 67 | RuntimeException | interno | Arquivo não foi gerado. |
| `Jobs/Viability/ExportViabilityReviewListJob.php` | 84 | RuntimeException | interno | Arquivo não foi gerado no disco esperado. |
| `Services/Viability/ViabilityReviewProfile.php` | 52 | InvalidArgumentException | tela | Perfil de avaliação de viabilidade desconhecido: {$key} |

### Validação de projeto

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Services/ProjectValidation/ProjectValidationActions.php` | 40 | RuntimeException | tela | Serviço de Desenho não encontrado. Não é possível prosseguir com a atribuição. |
| `Services/ProjectValidation/ProjectValidationActions.php` | 96 | AuthorizationException | tela | Só a Engenharia remove a atribuição de uma validação. |
| `Services/ProjectValidation/ProjectValidationActions.php` | 119 | AuthorizationException | tela | Você não tem permissão para esta ação da validação de projetos. |

### Configuração

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Http/Livewire/Config/System/ScheduleMonitor.php` | 164 | RuntimeException | tela | Nao foi possivel extrair o comando artisan do evento agendado. |
| `Http/Livewire/Config/System/ScheduleMonitor.php` | 194 | RuntimeException | tela | Sem retorno do processo. |

### Cancelamento

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Models/CancellationCategory.php` | 36 | RuntimeException | tela | Não foi possível gerar slug para a categoria. |
| `Models/CancellationCategory.php` | 43 | RuntimeException | tela | Slug da categoria não pode ser alterado após criação. |

### Produção

| Arquivo | Linha | Classe | Alcance | Mensagem |
|---|---:|---|---|---|
| `Services/Production/CanceledInformeService.php` | 132 | DomainException | tela | Esta atividade não tem informe cancelado para finalizar. |

## 5. Já com código

| Exceção | Lançamentos |
|---|---:|
| CancellationException | 58 |
| QualityWorkflowException | 42 |
| DispatchException | 33 |
| ClosureOrderWorkflowException | 21 |
| ClosureTransferException | 16 |
| UncancellationException | 16 |
| ClosureDispatchException | 14 |
| ClosureIssueWorkflowException | 13 |
| ClosureInternalReturnException | 12 |
| ClosureWorkException | 10 |
| ClosureOrderBatchException | 5 |
| ClosurePriorityException | 5 |
| ClosureSettingsException | 2 |
