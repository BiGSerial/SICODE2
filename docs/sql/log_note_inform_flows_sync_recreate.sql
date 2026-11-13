-- Recria dbo.log_note_inform_flows_sync (conexao sqlsrv2) com as colunas em ordem de leitura:
-- identificacao -> situacao -> informe/ciclo -> publicacao -> ADS -> execucao (0020) -> Fiscalizacao -> Medicao -> D5 -> controle.
--
-- Regra da planilha da gerencia: coluna nova pode entrar, nenhuma coluna antiga sai nem muda de nome.
-- Colunas novas nesta versao: note_type, final_scope, final_scope_orders, measurement_assigned_at.
--
-- A tabela e so um espelho de note_inform_flows (MySQL): o DROP nao perde dado, o --rebase republica tudo.
-- Ordem de execucao:
--   1. deploy (com a migration 2026_11_13_180000 em note_inform_flows)
--   2. este script no SQL Server
--   3. php artisan sicode:sync-note-inform-flows --all          (upsert por flow_key: mantem id_local)
--   4. php artisan sicode:sync-log-note-inform-flows --rebase

IF OBJECT_ID('dbo.log_note_inform_flows_sync', 'U') IS NOT NULL
    DROP TABLE dbo.log_note_inform_flows_sync;

CREATE TABLE dbo.log_note_inform_flows_sync (
    -- Identificacao
    id_local                          INT            NOT NULL,
    flow_key                          NVARCHAR(120)  NOT NULL,
    flow_type                         NVARCHAR(20)   NULL,      -- partial | final
    inform_type                       NVARCHAR(20)   NULL,
    note_number                       NVARCHAR(80)   NULL,
    ovi                               NVARCHAR(255)  NULL,
    note_type                         NVARCHAR(10)   NULL,      -- Nota | OV
    final_scope                       NVARCHAR(20)   NULL,      -- Geral | Rede | Ligação
    order_number                      NVARCHAR(80)   NULL,
    final_scope_orders                NVARCHAR(500)  NULL,      -- ordens do escopo, separadas por virgula
    company_informe_name              NVARCHAR(255)  NULL,

    -- Situacao
    current_stage                     NVARCHAR(100)  NULL,
    blocking_reason                   NVARCHAR(500)  NULL,
    regulatory_deadline_applies       BIT            NOT NULL CONSTRAINT DF_lnifs_regulatory_deadline_applies DEFAULT 1,

    -- Informe e ciclo
    informed_at                       DATETIME2(0)   NULL,
    final_cycle_started_at            DATETIME2(0)   NULL,
    final_cycle_ended_at              DATETIME2(0)   NULL,

    -- Publicacao
    is_validated_by_publication       BIT            NOT NULL CONSTRAINT DF_lnifs_is_validated_by_publication DEFAULT 0,
    publication_validated_at          DATETIME2(0)   NULL,

    -- ADS (na Parcial: aprovacao do engenheiro)
    has_ads                           BIT            NOT NULL CONSTRAINT DF_lnifs_has_ads DEFAULT 0,
    ads_type                          NVARCHAR(40)   NULL,
    ads_is_tacit                      BIT            NOT NULL CONSTRAINT DF_lnifs_ads_is_tacit DEFAULT 0,
    ads_sent_at                       DATETIME2(0)   NULL,
    ads_amount                        DECIMAL(14, 2) NULL,

    -- Execucao (SAP 0020)
    op20_order_number                 NVARCHAR(80)   NULL,
    op20_finished_at                  DATETIME2(0)   NULL,

    -- Fiscalizacao
    fiscalization_type                NVARCHAR(20)   NULL,
    fiscalization_entered_at          DATETIME2(0)   NULL,      -- despacho
    fiscal_assigned_at                DATETIME2(0)   NULL,      -- atribuicao
    fiscal_user_name                  NVARCHAR(255)  NULL,
    fiscal_user_company_name          NVARCHAR(255)  NULL,
    fiscalization_completed_at        DATETIME2(0)   NULL,
    fiscalization_closed_in_sicode    BIT            NOT NULL CONSTRAINT DF_lnifs_fiscalization_closed_in_sicode DEFAULT 0,
    fiscalization_closed_in_sicode_at DATETIME2(0)   NULL,
    fiscalization_closed_in_sap       BIT            NOT NULL CONSTRAINT DF_lnifs_fiscalization_closed_in_sap DEFAULT 0,
    fiscalization_closed_in_sap_at    DATETIME2(0)   NULL,
    baixa_fiscal_status               NVARCHAR(40)   NULL,

    -- Medicao
    measurement_type                  NVARCHAR(20)   NULL,
    measurement_entered_at            DATETIME2(0)   NULL,      -- despacho
    measurement_assigned_at           DATETIME2(0)   NULL,      -- atribuicao
    payment_user_name                 NVARCHAR(255)  NULL,
    payment_user_company_name         NVARCHAR(255)  NULL,
    measurement_completed_at          DATETIME2(0)   NULL,
    measurement_exited_at             DATETIME2(0)   NULL,
    measurement_closed_in_sap         BIT            NOT NULL CONSTRAINT DF_lnifs_measurement_closed_in_sap DEFAULT 0,
    measurement_closed_in_sap_at      DATETIME2(0)   NULL,
    baixa_measurement_status          NVARCHAR(40)   NULL,

    -- D5 (fora do log por regra: o informe termina na Medicao do 1o ciclo; colunas mantidas)
    has_d5                            BIT            NOT NULL CONSTRAINT DF_lnifs_has_d5 DEFAULT 0,
    five_note_number                  NVARCHAR(80)   NULL,
    five_note_created_at              DATETIME2(0)   NULL,
    d5_fiscal_user_name               NVARCHAR(255)  NULL,
    d5_fiscalization_entered_at       DATETIME2(0)   NULL,
    d5_fiscalization_completed_at     DATETIME2(0)   NULL,
    d5_payment_user_name              NVARCHAR(255)  NULL,
    d5_measurement_entered_at         DATETIME2(0)   NULL,
    d5_measurement_completed_at       DATETIME2(0)   NULL,
    d5_measurement_exited_at          DATETIME2(0)   NULL,

    -- Controle
    active                            BIT            NOT NULL CONSTRAINT DF_lnifs_active DEFAULT 1,
    source_created_at                 DATETIME2(0)   NULL,
    source_updated_at                 DATETIME2(0)   NULL,
    calculated_at                     DATETIME2(0)   NULL,
    synced_at                         DATETIME2(0)   NULL,
    resolver_payload                  NVARCHAR(MAX)  NULL,

    CONSTRAINT PK_log_note_inform_flows_sync PRIMARY KEY CLUSTERED (id_local)
);

CREATE UNIQUE INDEX UX_lnifs_flow_key ON dbo.log_note_inform_flows_sync (flow_key);
CREATE INDEX IX_lnifs_note_number ON dbo.log_note_inform_flows_sync (note_number);
CREATE INDEX IX_lnifs_current_stage ON dbo.log_note_inform_flows_sync (current_stage);
CREATE INDEX IX_lnifs_informed_at ON dbo.log_note_inform_flows_sync (informed_at);
