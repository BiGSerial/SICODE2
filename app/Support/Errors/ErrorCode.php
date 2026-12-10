<?php

namespace App\Support\Errors;

use App\Support\SicodeRules;

/**
 * Catálogo único de códigos de erro exibidos ao usuário (docs/ERROS.md).
 *
 * O código mostrado é D{região}-NNN: DSP-001 em SP, DES-001 em ES. Assim o
 * suporte sabe de qual deployment veio o erro só pelo print.
 *
 * Faixas: 001–099 despacho · 100–199 Qualidade · 900–999 erro não previsto.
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
    case NoteInQuality = 101;
    case QualityRule   = 199;

    // Não previstos (sempre acompanhados de referência no log)
    case DispatchUnexpected = 900;

    public function code(): string
    {
        return sprintf('D%s-%03d', self::regionTag(), $this->value);
    }

    public function title(): string
    {
        return match ($this) {
            self::ContractMustAssign        => 'Usuário com contrato deve atribuir, não enviar para pilha.',
            self::CompanyStackDisabled      => 'Pilha da empresa não habilitada neste ambiente.',
            self::NoPartnerStack            => 'Atividade não usa pilha própria do parceiro.',
            self::ActivityClosed            => 'Atividade já encerrada.',
            self::ActivityAlreadyAssigned   => 'Atividade já possui usuário atribuído.',
            self::NoPermissionSourceCompany => 'Sem permissão sobre a empresa atual da atividade.',
            self::NoPermissionTargetCompany => 'Sem permissão para a empresa de destino.',
            self::UserNotInCompany          => 'Usuário destino não pertence à empresa selecionada.',
            self::D5NotAvailable            => 'D5 selecionada indisponível para o serviço.',
            self::PartialNotAvailable       => 'Informe parcial indisponível para o serviço.',
            self::InformeNotAvailable       => 'Informe não pertence à Nota/OV ou está cancelado.',
            self::PaymentRequiresInforme    => 'Medição exige Informe Final ou Parcial explícito.',
            self::MultipleInformes          => 'Escopos de informes diferentes no mesmo despacho.',
            self::DdRequired                => 'Nota DD obrigatória.',
            self::DdAlreadyUsed             => 'DD já associada a outra Nota/OV.',
            self::NoOpenStackActivity       => 'Não há atividade aberta na pilha da empresa.',
            self::ActivityInProgress        => 'Atividade em andamento bloqueia o despacho.',
            self::OpenActivityExists        => 'Já existe atividade aberta no serviço.',
            self::MeasurementRule           => 'Regra da Medição impede o despacho.',
            self::DispatchRule              => 'Regra de despacho (sem código específico).',
            self::NoteInQuality             => 'Nota em processo de Qualidade.',
            self::QualityRule               => 'Regra da Qualidade (sem código específico).',
            self::DispatchUnexpected        => 'Erro não previsto no despacho.',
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
