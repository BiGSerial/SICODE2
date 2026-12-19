<?php

namespace App\Support\Errors;

use App\Support\SicodeRules;

/**
 * Catálogo único de códigos de erro exibidos ao usuário (docs/ERROS.md).
 *
 * O código mostrado é D{região}-NNN: DSP-001 em SP, DES-001 em ES. Assim o
 * suporte sabe de qual deployment veio o erro só pelo print.
 *
 * Faixas: 001–099 despacho · 100–199 Qualidade · 200–299 Encerramento · 300–379 Cancelamento/Descancelamento · 400–499 Retorno Interno · 500–549 Contratação · 550–569 Usuários · 570–589 Empresas · 590–599 Carta de pagamento · 600–619 Componentes da ADS · 620–629 Manutenção programada e avisos do sistema · 900–999 erro não previsto.
 * Número publicado nunca muda de significado: regra nova ganha número novo.
 */
enum ErrorCode: int
{
    // Despacho (DispatchWorkflowService / DdAssignmentService)
    case ContractMustAssign        = 1;
    case CompanyStackDisabled      = 2;
    case NoPartnerStack            = 3;
    case ActivityClosed            = 4;
    case ActivityAlreadyAssigned   = 5;
    case NoPermissionSourceCompany = 6;
    case NoPermissionTargetCompany = 7;
    case UserNotInCompany          = 8;
    case D5NotAvailable            = 9;
    case PartialNotAvailable       = 10;
    case InformeNotAvailable       = 11;
    case PaymentRequiresInforme    = 12;
    case MultipleInformes          = 13;
    case DdRequired                = 14;
    case DdAlreadyUsed             = 15;
    case NoOpenStackActivity       = 16;
    case ActivityInProgress        = 17;
    case OpenActivityExists        = 18;
    case MeasurementRule           = 19;
    case DispatchRule              = 99;

    // Qualidade
    case NoteInQuality                 = 101;
    case QualityManagerOnly            = 102;
    case QualityActivityNotConfigured  = 103;
    case QualityNoN1                   = 104;
    case QualityNoteNotEligible        = 105;
    case QualityUserNotEnabled         = 106;
    case QualityAlreadyWithUser        = 107;
    case QualityOpenActivityExists     = 108;
    case QualityReasonInvalid          = 109;
    case QualityStepUnavailable        = 110;
    case QualityN1Only                 = 111;
    case QualityN2Only                 = 112;
    case QualityOtherAssignee          = 113;
    case QualityCommentRule            = 114;
    case QualityFileNotFromNote        = 115;
    case QualityChecklistPending       = 116;
    case QualitySurveyInformIncomplete = 117;
    case QualityBudgetOrdersInvalid    = 118;
    case QualityRule                   = 199;

    // Encerramento
    case ClosureNoOrderSelected        = 201;
    case ClosureUserNotInCompany       = 202;
    case ClosureNoteCanceled           = 203;
    case ClosureLockedByRi             = 204;
    case ClosureServiceMissing         = 205;
    case ClosureOrderNotFound          = 206;
    case ClosureOrderIneligible        = 207;
    case ClosureOrderAlreadyDispatched = 208;
    case ClosureProductionConflict     = 209;
    case ClosureStatusAlreadyMapped    = 210;
    case ClosureAreaWithoutInbox       = 211;
    case ClosureOrderRule              = 290;
    case ClosureIssueRule              = 291;
    case ClosureTransferRule           = 292;
    case ClosurePriorityRule           = 293;
    case ClosureWorkRule               = 294;
    case ClosureInternalReturnRule     = 295;
    case ClosureBatchRule              = 296;
    case ClosureSettingsRule           = 297;
    case ClosureDispatchRule           = 299;

    // Cancelamento (CancellationRequestService)
    case CancelNoteAlreadyCanceled     = 301;
    case CancelOpenRequestExists       = 302;
    case CancelNothingSelected         = 303;
    case CancelEvidenceMissing         = 304;
    case CancelScopeInvalid            = 305;
    case CancelWrongStatus             = 306;
    case CancelAlreadyClaimed          = 307;
    case CancelNotOwner                = 308;
    case CancelReasonRequired          = 309;
    case CancelEngineerApprovalPending = 310;
    case CancelNotEngineer             = 311;
    case CancelInvalidDecision         = 312;
    case CancelNoWorkForm              = 313;
    case CancellationRule              = 349;

    // Descancelamento (UncancellationRequestService)
    case UncancelAlreadyClaimed    = 351;
    case UncancelWrongStatus       = 352;
    case UncancelNotOwner          = 353;
    case UncancelReasonRequired    = 354;
    case UncancelNothingCanceled   = 355;
    case UncancelNothingSelected   = 356;
    case UncancelScopeInvalid      = 357;
    case UncancelOpenRequestExists = 358;
    case UncancellationRule        = 379;

    // Retorno Interno (App\Services\InternalReturn)
    case RiInvalidData            = 401;
    case RiActionNotAllowed       = 402;
    case RiUnknownOrigin          = 403;
    case RiDuplicateActive        = 404;
    case RiOriginDisabled         = 405;
    case RiRouteNotAllowed        = 406;
    case RiRequestTypeInvalid     = 407;
    case RiNotRequester           = 408;
    case RiNotExecutor            = 409;
    case RiExecutorInactive       = 410;
    case RiNotFound               = 411;
    case RiFileRequired           = 412;
    case RiNotDispatcher          = 413;
    case RiSettingsRule           = 414;
    case RiCategoryNotForActivity = 415;
    case InternalReturnRule       = 499;

    // Contratação de obras (App\Services\Hiring\*; telas construction.*). 500–509 retorno interno · 510–519 lista de contratação
    // e envio à viabilidade · 520–529 à contratar · 530–539 obras contratadas · 540–548 consulta e responsável
    case HiringReturnServiceInvalid  = 500;
    case HiringReturnNotInList       = 501;
    case HiringReturnStillOpen       = 502;
    case HiringReturnClosed          = 503;
    case HiringReturnNoOpenOrder     = 508;
    case HiringReturnNothingSelected = 509;
    // 510–519 lista de contratação e envio à viabilidade (Construction\Hiring\Main e Actions\Viability)
    case HiringListOutOfList        = 510;
    case HiringViabilityNoOpenOrder = 511;
    // 520–529 à contratar (lista, contratação em lote e modal de edição/recontratação)
    case HiringContractNothingSelected  = 520;
    case HiringContractOutOfList        = 521;
    case HiringContractNotApproved      = 522;
    case HiringNoAccess                 = 523;
    case HiringEditNotFound             = 524;
    case HiringEditCompletedNeedsRehire = 525;
    case HiringEditNothingSelected      = 526;
    // 530–539 obras contratadas (Histhiring)
    case HiringHiredOutOfList     = 530;
    case HiringHiredDeleteExpired = 531;
    case HiringRule               = 549;

    // Usuários (Administração → Cadastros → Usuários; App\Services\Users\*). 550–569
    case UserDuplicateUnconfirmed = 550;
    case UserNotVisible           = 551;
    case UserProtected            = 552;
    case UserEmailTaken           = 553;
    case UserReactivateOutOfScope = 554;
    case UserAdminRule            = 569;

    // Empresas e contratos (Administração → Cadastros → Empresas; App\Services\Admin\Company\*). 570–589
    case CompanyHasUsers     = 570;
    case CompanyHasUnits     = 571;
    case ContractHasUsers    = 572;
    case ContractNumberTaken = 573;
    case CompanyItemNotFound = 574;
    case CompanyUnitInvalid  = 575;
    case CompanyAdminRule    = 589;

    // Carta de pagamento (Medição/Pagamento e portal da parceira; App\Services\Payment\Letters\*). 590–599
    case PaymentLetterRequired       = 590;
    case PaymentLetterReasonTooShort = 591;
    case PaymentLetterFileInvalid    = 592;
    case PaymentLetterNotAvailable   = 593;
    case PaymentLetterNameRequired   = 594;
    case PaymentLetterNotAccepted    = 595;
    case PaymentLetterIntegrity      = 596;
    case PaymentLetterNotSigned      = 597;
    case PaymentLetterRule           = 599;

    // Componentes da ADS (leitura da aba "ADS", parceira × fiscal; App\Services\Ads\*). 600–619
    case AdsNotAdsWorkbook     = 600;
    case AdsNoteMismatch       = 601;
    case AdsOrderMismatch      = 602;
    case AdsNoItems            = 603;
    case AdsKeepReasonTooShort = 604;
    case AdsNotAvailable       = 605;
    case AdsFileMissing        = 606;
    case AdsRule               = 619;

    // Manutenção programada (aviso com contagem regressiva e down automático; App\Services\Maintenance\*). 620–629
    case MaintenanceTooSoon  = 620;
    case MaintenanceOverlap  = 621;
    case MaintenanceInvalid  = 622;
    case MaintenanceNotState = 623;
    case NoticeInvalid       = 624;
    case NoticeNotState      = 625;
    case MaintenanceRule     = 629;

    // Não previstos (sempre acompanhados de referência no log)
    case DispatchUnexpected       = 900;
    case ClosureUnexpected        = 901;
    case QualityUnexpected        = 902;
    case PaymentUnexpected        = 903;
    case ProtestUnexpected        = 904;
    case ServiceUnexpected        = 905;
    case PartnerUnexpected        = 906;
    case HiringUnexpected         = 907;
    case FileUnexpected           = 908;
    case EngineeringUnexpected    = 909;
    case AdminUnexpected          = 910;
    case InternalReturnUnexpected = 911;
    case StorageUnavailable       = 912;
    case GeneralUnexpected        = 999;

    public function code(): string
    {
        return sprintf('D%s-%03d', self::regionTag(), $this->value);
    }

    public function title(): string
    {
        return match ($this) {
            self::ContractMustAssign             => 'Usuário com contrato deve atribuir, não enviar para pilha.',
            self::CompanyStackDisabled           => 'Pilha da empresa não habilitada neste ambiente.',
            self::NoPartnerStack                 => 'Atividade não usa pilha própria do parceiro.',
            self::ActivityClosed                 => 'Atividade já encerrada.',
            self::ActivityAlreadyAssigned        => 'Atividade já possui usuário atribuído.',
            self::NoPermissionSourceCompany      => 'Sem permissão sobre a empresa atual da atividade.',
            self::NoPermissionTargetCompany      => 'Sem permissão para a empresa de destino.',
            self::UserNotInCompany               => 'Usuário destino não pertence à empresa selecionada.',
            self::D5NotAvailable                 => 'D5 selecionada indisponível para o serviço.',
            self::PartialNotAvailable            => 'Informe parcial indisponível para o serviço.',
            self::InformeNotAvailable            => 'Informe não pertence à Nota/OV ou está cancelado.',
            self::PaymentRequiresInforme         => 'Medição exige Informe Final ou Parcial explícito.',
            self::MultipleInformes               => 'Escopos de informes diferentes no mesmo despacho.',
            self::DdRequired                     => 'Nota DD obrigatória.',
            self::DdAlreadyUsed                  => 'DD já associada a outra Nota/OV.',
            self::NoOpenStackActivity            => 'Não há atividade aberta na pilha da empresa.',
            self::ActivityInProgress             => 'Atividade em andamento bloqueia o despacho.',
            self::OpenActivityExists             => 'Já existe atividade aberta no serviço.',
            self::MeasurementRule                => 'Regra da Medição impede o despacho.',
            self::DispatchRule                   => 'Regra de despacho (sem código específico).',
            self::NoteInQuality                  => 'Nota em processo de Qualidade.',
            self::QualityManagerOnly             => 'Somente a gestão da Qualidade despacha ao N1.',
            self::QualityActivityNotConfigured   => 'Atividade do ciclo não configurada na Qualidade.',
            self::QualityNoN1                    => 'Empresa sem N1 cadastrado na Qualidade.',
            self::QualityNoteNotEligible         => 'Nota não elegível para a Qualidade.',
            self::QualityUserNotEnabled          => 'Usuário não habilitado na atividade do ciclo.',
            self::QualityAlreadyWithUser         => 'A atividade já está com este usuário.',
            self::QualityOpenActivityExists      => 'A Nota já possui atividade aberta no serviço.',
            self::QualityReasonInvalid           => 'Motivo de rejeição/devolução ausente ou inválido.',
            self::QualityStepUnavailable         => 'Ação indisponível na etapa atual do processo.',
            self::QualityN1Only                  => 'Somente o N1 da empresa do processo.',
            self::QualityN2Only                  => 'Somente o N2.',
            self::QualityOtherAssignee           => 'Atividade despachada a outro usuário.',
            self::QualityCommentRule             => 'Comentário do processo não aceito.',
            self::QualityFileNotFromNote         => 'Arquivo não pertence à Nota.',
            self::QualityChecklistPending        => 'Checklist com apontamento pendente ou inválido.',
            self::QualitySurveyInformIncomplete  => 'Informe do Levantamento incompleto.',
            self::QualityBudgetOrdersInvalid     => 'Ordens de orçamento inválidas.',
            self::QualityRule                    => 'Regra da Qualidade (sem código específico).',
            self::ClosureNoOrderSelected         => 'Nenhuma Ordem selecionada.',
            self::ClosureUserNotInCompany        => 'Usuário não pertence à empresa de destino.',
            self::ClosureNoteCanceled            => 'Nota/OV cancelada.',
            self::ClosureLockedByRi              => 'Obra travada por RI em aberto.',
            self::ClosureServiceMissing          => 'Serviço de Encerramento não provisionado.',
            self::ClosureOrderNotFound           => 'Ordem inexistente.',
            self::ClosureOrderIneligible         => 'Ordem não elegível para o Encerramento.',
            self::ClosureOrderAlreadyDispatched  => 'Ordem já despachada.',
            self::ClosureProductionConflict      => 'Conflito com Produção de Encerramento aberta.',
            self::ClosureStatusAlreadyMapped     => 'Status usuário já mapeado para outra área.',
            self::ClosureAreaWithoutInbox        => 'Serviço sem caixa de acompanhamento.',
            self::ClosureSettingsRule            => 'Regra da configuração do Encerramento.',
            self::ClosureOrderRule               => 'Regra da Ordem de Encerramento.',
            self::ClosureIssueRule               => 'Regra de pendência do Encerramento.',
            self::ClosureTransferRule            => 'Regra de transferência do Encerramento.',
            self::ClosurePriorityRule            => 'Regra de prioridade do Encerramento.',
            self::ClosureWorkRule                => 'Regra da obra de Encerramento.',
            self::ClosureInternalReturnRule      => 'Regra do RI (Retorno Interno).',
            self::ClosureBatchRule               => 'Regra da ação em massa do Encerramento.',
            self::ClosureDispatchRule            => 'Regra de despacho do Encerramento.',
            self::CancelNoteAlreadyCanceled      => 'Nota já cancelada.',
            self::CancelOpenRequestExists        => 'Já existe solicitação de cancelamento em aberto.',
            self::CancelNothingSelected          => 'Nenhuma ordem ou informe selecionado.',
            self::CancelEvidenceMissing          => 'Evidências mínimas não atendidas.',
            self::CancelScopeInvalid             => 'Ordem/informe já cancelado ou de outra nota.',
            self::CancelWrongStatus              => 'Solicitação não está na situação exigida pela ação.',
            self::CancelAlreadyClaimed           => 'Solicitação já assumida por outro usuário.',
            self::CancelNotOwner                 => 'Ação só do responsável/executante/engenheiro designado.',
            self::CancelReasonRequired           => 'Motivo obrigatório.',
            self::CancelEngineerApprovalPending  => 'Cancelamento depende da aprovação do engenheiro.',
            self::CancelNotEngineer              => 'Usuário não é engenheiro.',
            self::CancelInvalidDecision          => 'Decisão de aprovação inválida.',
            self::CancelNoWorkForm               => 'Nota sem WorkForm para cancelar.',
            self::CancellationRule               => 'Regra do cancelamento (sem código específico).',
            self::UncancelAlreadyClaimed         => 'Solicitação já assumida por outro usuário.',
            self::UncancelWrongStatus            => 'Solicitação não está na situação exigida pela ação.',
            self::UncancelNotOwner               => 'Ação só do responsável ou supervisor.',
            self::UncancelReasonRequired         => 'Motivo obrigatório.',
            self::UncancelNothingCanceled        => 'Nada cancelado ou em cancelamento para descancelar.',
            self::UncancelNothingSelected        => 'Nenhuma ordem ou informe selecionado.',
            self::UncancelScopeInvalid           => 'Informe de outra nota.',
            self::UncancelOpenRequestExists      => 'Já existe descancelamento em aberto para o escopo.',
            self::UncancellationRule             => 'Regra do descancelamento (sem código específico).',
            self::RiInvalidData                  => 'Dados do RI incompletos ou inválidos.',
            self::RiActionNotAllowed             => 'Ação não permitida na situação atual do RI.',
            self::RiUnknownOrigin                => 'Origem de RI não registrada.',
            self::RiDuplicateActive              => 'Já existe RI ativo do solicitante para o serviço.',
            self::RiOriginDisabled               => 'Atividade não habilitada para abrir RI.',
            self::RiRouteNotAllowed              => 'Destino não permitido para a origem do RI.',
            self::RiRequestTypeInvalid           => 'Tipo de solicitação inválido para o destino.',
            self::RiNotRequester                 => 'Ação só do solicitante do RI.',
            self::RiNotExecutor                  => 'Ação só do executor do RI.',
            self::RiExecutorInactive             => 'Executor excluído ou inativo na atividade.',
            self::RiNotFound                     => 'RI inexistente.',
            self::RiFileRequired                 => 'Tipo de solicitação exige anexo.',
            self::RiNotDispatcher                => 'Ação só do despachante.',
            self::RiSettingsRule                 => 'Regra da configuração do RI.',
            self::RiCategoryNotForActivity       => 'Categoria do RI não vale para a atividade.',
            self::InternalReturnRule             => 'Regra do RI (sem código específico).',
            self::HiringReturnServiceInvalid     => 'Serviço de destino inválido para retorno interno.',
            self::HiringReturnNotInList          => 'Retorno interno fora da lista da Contratação.',
            self::HiringReturnStillOpen          => 'Retorno interno ainda em resolução.',
            self::HiringReturnClosed             => 'Retorno interno já entregue ou encerrado para a ação pedida.',
            self::HiringReturnNoOpenOrder        => 'Obra sem ordem aberta para a viabilidade.',
            self::HiringReturnNothingSelected    => 'Nenhuma obra ou retorno interno selecionado.',
            self::HiringListOutOfList            => 'Obra fora da Lista de Contratação (já em viabilidade, em retorno interno ou fora das regras).',
            self::HiringViabilityNoOpenOrder     => 'Obra sem ordem aberta para enviar à viabilidade.',
            self::HiringContractNothingSelected  => 'Nenhuma obra marcada para contratar.',
            self::HiringContractOutOfList        => 'Obra fora da lista À contratar (já contratada, concluída ou inexistente).',
            self::HiringContractNotApproved      => 'Viabilidade não aprovada ou rejeitada: não pode ser contratada.',
            self::HiringNoAccess                 => 'Usuário sem acesso de serviço à Contratação.',
            self::HiringEditNotFound             => 'Viabilidade fora das listas da Contratação (inexistente ou não editável).',
            self::HiringEditCompletedNeedsRehire => 'Viabilidade concluída: trocar o destino só por Recontratação.',
            self::HiringEditNothingSelected      => 'Nenhuma viabilidade selecionada para a alteração em massa.',
            self::HiringHiredOutOfList           => 'Obra fora da lista Obras contratadas (inexistente, excluída ou não contratada).',
            self::HiringHiredDeleteExpired       => 'Exclusão de obra contratada só nas 24 h após a criação (exceto superadm).',
            self::HiringRule                     => 'Regra da Contratação (sem código específico).',
            self::UserDuplicateUnconfirmed       => 'Cadastro parecido não conferido antes de criar o usuário.',
            self::UserNotVisible                 => 'Usuário fora do alcance de quem está agindo.',
            self::UserProtected                  => 'Ação não permitida sobre si mesmo ou o administrador principal.',
            self::UserEmailTaken                 => 'E-mail já usado por outro cadastro (ativo ou removido).',
            self::UserReactivateOutOfScope       => 'Reativação de cadastro de empresa fora do alcance.',
            self::UserAdminRule                  => 'Regra do cadastro de usuários (sem código específico).',
            self::CompanyHasUsers                => 'Empresa com usuários ativos: não pode ser desativada.',
            self::CompanyHasUnits                => 'Empresa com unidades ativas: não pode ser desativada.',
            self::ContractHasUsers               => 'Contrato ligado a usuários: não pode ser removido.',
            self::ContractNumberTaken            => 'Número de contrato repetido na mesma empresa.',
            self::CompanyItemNotFound            => 'Empresa, contrato, endereço ou vínculo inexistente ou de outra empresa.',
            self::CompanyUnitInvalid             => 'Associação de unidade não permitida.',
            self::CompanyAdminRule               => 'Regra do cadastro de empresas (sem código específico).',
            self::PaymentLetterRequired          => 'Medição encerrada sem anexar a carta de pagamento e sem informar o motivo.',
            self::PaymentLetterReasonTooShort    => 'Motivo de não haver carta de pagamento curto demais.',
            self::PaymentLetterFileInvalid       => 'Arquivo da carta de pagamento em formato ou tamanho não aceito.',
            self::PaymentLetterNotAvailable      => 'Carta de pagamento não liberada ou de outra empresa.',
            self::PaymentLetterNameRequired      => 'Recebimento da carta sem o nome completo de quem recebe.',
            self::PaymentLetterNotAccepted       => 'Recebimento da carta sem aceitar a declaração.',
            self::PaymentLetterIntegrity         => 'Arquivo da carta difere do que foi assinado no anexo (integridade).',
            self::PaymentLetterNotSigned         => 'Engenharia: carta retida, sem arquivo ou ainda sem o aceite da parceira.',
            self::PaymentLetterRule              => 'Regra da carta de pagamento (sem código específico).',
            self::AdsNotAdsWorkbook              => 'Arquivo sem a aba "ADS" com o cabeçalho esperado.',
            self::AdsNoteMismatch                => 'ADS sem nenhuma ordem nem Nota/OV do informe.',
            self::AdsOrderMismatch               => 'ADS com ordem que não pertence ao informe.',
            self::AdsNoItems                     => 'ADS sem nenhuma linha de material preenchida.',
            self::AdsKeepReasonTooShort          => '"Vale a mesma" do fiscal sem justificativa suficiente.',
            self::AdsNotAvailable                => 'Informe cancelado, rejeitado ou sem a ADS necessária.',
            self::AdsFileMissing                 => 'Arquivo da ADS não encontrado no armazenamento.',
            self::AdsRule                        => 'Regra dos componentes da ADS (sem código específico).',
            self::MaintenanceTooSoon             => 'Manutenção agendada com menos de 30 minutos de antecedência.',
            self::MaintenanceOverlap             => 'Já existe manutenção agendada ou em andamento nesta região.',
            self::MaintenanceInvalid             => 'Manutenção com mensagem ou duração fora dos limites.',
            self::MaintenanceNotState            => 'A manutenção não está na situação que a ação exige (ex.: cancelar a que já começou).',
            self::NoticeInvalid                  => 'Aviso do sistema com título, mensagem, link ou período fora das regras.',
            self::NoticeNotState                 => 'Aviso do sistema já encerrado ou cancelado.',
            self::MaintenanceRule                => 'Regra da manutenção programada (sem código específico).',
            self::DispatchUnexpected             => 'Erro não previsto no despacho.',
            self::ClosureUnexpected              => 'Erro não previsto no Encerramento.',
            self::QualityUnexpected              => 'Erro não previsto na Qualidade.',
            self::PaymentUnexpected              => 'Erro não previsto na Medição/Cancelamento/D5.',
            self::ProtestUnexpected              => 'Erro não previsto nas Reclamações.',
            self::ServiceUnexpected              => 'Erro não previsto nas telas de serviço.',
            self::PartnerUnexpected              => 'Erro não previsto no portal do parceiro.',
            self::HiringUnexpected               => 'Erro não previsto na Contratação.',
            self::FileUnexpected                 => 'Erro não previsto em arquivos.',
            self::EngineeringUnexpected          => 'Erro não previsto na Engenharia/Responsável.',
            self::AdminUnexpected                => 'Erro não previsto na Administração/Configuração.',
            self::InternalReturnUnexpected       => 'Erro não previsto no RI (Retorno Interno).',
            self::StorageUnavailable             => 'Armazenamento de arquivos indisponível.',
            self::GeneralUnexpected              => 'Erro não previsto (outras telas).',
        };
    }

    public function isUnexpected(): bool
    {
        return $this->value >= 900;
    }

    public static function regionTag(): string
    {
        return strtoupper(SicodeRules::ruleset() ?: 'XX');
    }
}
