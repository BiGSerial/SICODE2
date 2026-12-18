-- Cria dbo.log_ads_itens (SQL Server, conexao sqlsrv2): uma linha por linha lida da ADS (ads_items do MySQL), ja com o informe,
-- a origem (Parceira | Fiscal), a versao da leitura e a operacao/material por extenso. Componentes da ADS: docs/ads/COMPONENTES_ADS.md.
--
-- Espelho de ads_items + ads_extractions + ads_operations + ads_materials: o DROP nao perde dado (um sync republica tudo).
-- Todas as versoes ficam no log (nada e apagado no SICODE); para a leitura vigente de cada origem, filtrar is_current = 1.
-- Ordem de execucao: 1. este script no SQL Server; 2. php artisan sicode:sync-log-ads-itens --all
-- Agenda (app/Console/Kernel.php): incremental de hora em hora (:22, --hours=2 --if-empty) e completo as 01:22 (--all, remove orfaos).
-- total_material NULL = "Valor" veio com erro na planilha e sem preco unitario para calcular (sem_valor = 1); nunca e zero.

IF OBJECT_ID('dbo.log_ads_itens', 'U') IS NOT NULL
    DROP TABLE dbo.log_ads_itens;

CREATE TABLE dbo.log_ads_itens (
    -- Identificacao
    id_local                     BIGINT         NOT NULL,                 -- ads_items.id
    inform_id                    BIGINT         NOT NULL,                 -- work_reports.id (informe final)
    note_number                  NVARCHAR(80)   NULL,                     -- Nota/OV
    origem                       NVARCHAR(10)   NOT NULL,                 -- Parceira | Fiscal: de quem é o arquivo, onde quer que tenha sido processado
    canal                        NVARCHAR(20)   NULL,                     -- so onde foi processado: Fila (auto) | Entrega do fiscal (delivery) | Medicao (manual)

    -- Leitura (versao da ADS)
    extraction_id                BIGINT         NOT NULL,                 -- ads_extractions.id
    versao                       INT            NOT NULL,
    is_current                   BIT            NOT NULL CONSTRAINT DF_lai_is_current DEFAULT 1,
    arquivo                      NVARCHAR(255)  NULL,                     -- nome do arquivo lido
    sha256                       CHAR(64)       NULL,
    ordens_checklist             NVARCHAR(500)  NULL,                     -- Ordem/Diagrama do Check-list (G11), separadas por virgula
    total_ads                    DECIMAL(14, 2) NULL,                     -- soma da "Valor" das linhas com valor
    itens_ads                    INT            NULL,                     -- linhas lidas nesta versao
    fiscal_contra_extraction_id  BIGINT         NULL,                     -- Fiscal: leitura da parceira com que foi comparada
    processado_por               NVARCHAR(255)  NULL,
    processado_em                DATETIME2(0)   NULL,
    substituida_em               DATETIME2(0)   NULL,
    substituida_por              BIGINT         NULL,

    -- Linha da planilha
    linha_planilha               INT            NOT NULL,
    order_number                 NVARCHAR(20)   NULL,
    operacao                     NVARCHAR(20)   NOT NULL,
    operacao_descricao           NVARCHAR(255)  NULL,
    material                     NVARCHAR(30)   NOT NULL,
    material_descricao           NVARCHAR(255)  NULL,
    unidade                      NVARCHAR(20)   NULL,
    planejado                    DECIMAL(14, 3) NOT NULL CONSTRAINT DF_lai_planejado DEFAULT 0,
    aplicado                     DECIMAL(14, 3) NOT NULL CONSTRAINT DF_lai_aplicado DEFAULT 0,
    adicionado                   DECIMAL(14, 3) NOT NULL CONSTRAINT DF_lai_adicionado DEFAULT 0,
    removido                     DECIMAL(14, 3) NOT NULL CONSTRAINT DF_lai_removido DEFAULT 0,
    total_material               DECIMAL(14, 2) NULL,                     -- "Valor" da linha; NULL = sem valor
    custo_unitario               DECIMAL(16, 6) NULL,                     -- total / (planejado + adicionado - removido)
    sem_valor                    BIT            NOT NULL CONSTRAINT DF_lai_sem_valor DEFAULT 0,

    -- Controle
    source_created_at            DATETIME2(0)   NULL,
    source_updated_at            DATETIME2(0)   NULL,
    synced_at                    DATETIME2(0)   NULL,

    CONSTRAINT PK_log_ads_itens PRIMARY KEY CLUSTERED (id_local)
);

CREATE INDEX IX_lai_inform_origem ON dbo.log_ads_itens (inform_id, origem, is_current);
CREATE INDEX IX_lai_note_number ON dbo.log_ads_itens (note_number);
CREATE INDEX IX_lai_extraction ON dbo.log_ads_itens (extraction_id);
CREATE INDEX IX_lai_material ON dbo.log_ads_itens (material);
CREATE INDEX IX_lai_operacao ON dbo.log_ads_itens (operacao);
