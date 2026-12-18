<?php

namespace App\Support;

use App\Models\{Company, Note, Production, SystemSetting, User};
use App\Services\Dispatch\PartnerStackQuery;
use App\Support\Conclusions\Conclusions;
use Illuminate\Support\Collection;
use Throwable;

class SicodeRules
{
    public static function ruleset(): string
    {
        return (string) config('sicode.ruleset', 'es');
    }

    public static function displayName(string $fallback = 'sicode'): string
    {
        return (string) config('sicode.display_name', $fallback);
    }

    public static function requiresDdForSurveyDispatch(): bool
    {
        return self::boolRule('dispatch.survey.requires_dd', true);
    }

    public static function requiresDdForSupervisionDispatch(): bool
    {
        return self::boolRule('dispatch.supervision.requires_dd', true);
    }

    public static function allowsCompanyStackDispatch(): bool
    {
        return self::boolRule('dispatch.allows_company_stack', true);
    }

    public static function partnerCanClaimCompanyStack(): bool
    {
        return self::boolRule('dispatch.partner_can_claim_company_stack', true);
    }

    public static function paymentIgnoresOperation40AfterOperation30Confirmed(): bool
    {
        return self::boolRule('dispatch.payment.ignores_operation_40_after_operation_30_confirmed', false);
    }

    /** Módulo Programação (docs/programacao/README.md): nasce desligado. Desligado, o menu, as telas e as permissões dele não existem para ninguém. */
    public static function workScheduleEnabled(): bool
    {
        return self::boolRule('work_schedule.enabled', false);
    }

    /**
     * Dias depois da data programada para a programação sem execução confirmada virar "sem retorno" (RN10, prazo a validar).
     * Padrão 0: no dia seguinte ao programado.
     */
    public static function workScheduleNoReturnDays(): int
    {
        $value = self::databaseRule('work_schedule.no_return_days') ?? config('sicode.rules.' . self::ruleset() . '.work_schedule.no_return_days');

        return is_numeric($value) && (int) $value >= 0 ? (int) $value : 0;
    }

    public static function workReportFieldEnabled(string $field): bool
    {
        return self::boolRule("work_report.fields.{$field}", true);
    }

    public static function workReportDdMode(): string
    {
        $mode = (string) config('sicode.rules.' . self::ruleset() . '.work_report.dd_mode', 'required');

        return in_array($mode, ['required', 'optional', 'hidden'], true) ? $mode : 'required';
    }

    public static function workReportRequiresFiles(): bool
    {
        return self::boolRule('work_report.requires_files', true);
    }

    /**
     * Etapa de Validação de Projetos (viability_approvals): fila do Responsável/Engenharia, aprovação tácita e RI automático
     * (sicode:tacitToApproval e sicode:tacitInApproval) e o filtro da Contratação que exige a aprovação. Desligada, nada disso
     * acontece e a obra vai direto para a Contratação. Ligada por padrão; SP desliga em config/sicode.php.
     */
    public static function projectValidationEnabled(): bool
    {
        return self::boolRule('project_validation.enabled', true);
    }

    public static function workReportBlocksByNoteStatus(): bool
    {
        return self::boolRule('work_report.blocks_by_note_status', false);
    }

    /** Bloqueia o informe (parcial e final) quando algum PEP das ordens abertas está sem saldo (disponível <= 0). Hoje só no ES; cada ruleset liga explicitamente. */
    public static function workReportBlocksWithoutBudget(): bool
    {
        return self::boolRule('work_report.blocks_without_budget', false);
    }

    /** Informe sem saldo no PEP (ou ADS acima do saldo) entra na lista de observação da Engenharia, sem bloquear o parceiro. Hoje só no ES. */
    public static function workReportMonitorsBudget(): bool
    {
        return self::boolRule('work_report.monitors_budget', false);
    }

    public static function workReportSplitsBtzeroEpFinalFlows(): bool
    {
        return self::boolRule('work_report.split_btzero_ep_final_flows', false);
    }

    public static function workReportFinalScopeOrderPrefixes(string $scope): array
    {
        $prefixes = config('sicode.rules.' . self::ruleset() . ".work_report.final_scope_order_prefixes.{$scope}", []);

        if (!is_array($prefixes)) {
            return [];
        }

        return collect($prefixes)
            ->map(fn ($prefix) => preg_replace('/\D+/', '', (string) $prefix))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Prazos (em dias úteis ou corridos, ver postWorkProcessBusinessDays) do relatório "Processo de Medição – Pós Obra".
     * Etapas: fiscal_dispatch, fiscalization, measurement, total.
     * Regra por região: sicode.rules.{ruleset}.post_work_process.limits.{etapa}.
     */
    public static function postWorkProcessLimit(string $stage): int
    {
        $default = ['fiscal_dispatch' => 2, 'fiscalization' => 3, 'measurement' => 3, 'total' => 8][$stage] ?? 0;

        $value = self::databaseRule("post_work_process.limits.{$stage}")
            ?? config('sicode.rules.' . self::ruleset() . ".post_work_process.limits.{$stage}");

        return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
    }

    public const POST_WORK_PROCESS_START_INFORM = 'inform';

    public const POST_WORK_PROCESS_START_ADS = 'ads_delivery';

    /**
     * Início da contagem do Processo de Medição Pós Obra: data do informe (padrão) ou data de
     * entrega da ADS (tácita ou não, ou seja, a data em que a ADS foi entregue).
     */
    public static function postWorkProcessStartBasis(): string
    {
        $value = self::databaseRule('post_work_process.start_basis')
            ?? config('sicode.rules.' . self::ruleset() . '.post_work_process.start_basis');

        return $value === self::POST_WORK_PROCESS_START_ADS ? self::POST_WORK_PROCESS_START_ADS : self::POST_WORK_PROCESS_START_INFORM;
    }

    /**
     * Unidade dos prazos do Processo de Medição Pós Obra: dias úteis (padrão; sem fim de semana e feriado do estado) ou corridos.
     * Vale para o relatório (etapas, Gantt, matriz, Excel) e para o vencimento da Lista para Fiscalização.
     */
    public static function postWorkProcessBusinessDays(): bool
    {
        return self::boolRule('post_work_process.business_days', true);
    }

    /** "dias úteis" ou "dias corridos", conforme a unidade dos prazos do Pós Obra. */
    public static function postWorkProcessDayUnit(): string
    {
        return self::postWorkProcessBusinessDays() ? 'dias úteis' : 'dias corridos';
    }

    /** Chave em system_settings que sobrescreve uma regra da região atual (ver databaseRule). */
    public static function databaseRuleKey(string $key): string
    {
        return 'sicode.rules.' . self::ruleset() . '.' . $key;
    }

    /** Nome da última etapa: "Medição/Pagamento" (padrão) ou o termo usado pela região. */
    public static function postWorkProcessMeasurementLabel(): string
    {
        $value = self::databaseRule('post_work_process.measurement_label')
            ?? config('sicode.rules.' . self::ruleset() . '.post_work_process.measurement_label');

        return filled($value) ? (string) $value : 'Medição/Pagamento';
    }

    /**
     * Prazo exibido no Controle de Medição. SP usa dias úteis; ES, dias corridos.
     * Ambos os valores podem ser sobrescritos em system_settings.
     */
    public static function paymentMeasurementDeadlineDays(): int
    {
        $default = self::ruleset() === 'sp' ? 8 : 15;
        $value   = self::databaseRule('payment.measurement_deadline.days')
            ?? config('sicode.rules.' . self::ruleset() . '.payment.measurement_deadline.days');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
    }

    /**
     * Fases 27/28 da OV (ov_phase_durations): o término é o evento seguinte. Por padrão, o de menor id_num acima do id_num do status;
     * com esta regra ligada, os eventos são ordenados pela data e vale o imediatamente acima. Hoje só no SP, onde a numeração
     * (idNum) da origem saiu fora de sequência.
     */
    public static function ovPhasesOrderByDate(): bool
    {
        return self::boolRule('ov_phases.order_by_date', self::ruleset() === 'sp');
    }

    /**
     * Prazo do Acompanhamento de Pagamento por tipo de informe (`partial` ou `final`): dias e se são úteis. Por região em
     * config/sicode.php (`payment.accompany_deadline`) e sobrescrevível em system_settings (`payment.accompany_deadline.{tipo}.days|business_days`).
     *
     * @return array{days: int, business_days: bool}
     */
    public static function paymentAccompanyDeadline(string $kind): array
    {
        $kind = $kind === 'partial' ? 'partial' : 'final';
        $base = 'payment.accompany_deadline.' . $kind;
        $days = self::databaseRule($base . '.days') ?? config('sicode.rules.' . self::ruleset() . '.' . $base . '.days');

        return [
            'days'          => is_numeric($days) && (int) $days > 0 ? (int) $days : 8,
            'business_days' => self::boolRule($base . '.business_days', true),
        ];
    }

    public static function paymentMeasurementDeadlineUsesBusinessDays(): bool
    {
        return self::boolRule('payment.measurement_deadline.business_days', self::ruleset() === 'sp');
    }

    /** Prazo para publicar após a entrega do INFORME (padrão: 2 dias). */
    public static function publicationDeadlineDays(): int
    {
        $value = self::databaseRule('publication.deadline.days')
            ?? config('sicode.rules.' . self::ruleset() . '.publication.deadline.days');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 2;
    }

    public static function publicationDeadlineUsesBusinessDays(): bool
    {
        return self::boolRule('publication.deadline.business_days', false);
    }

    /**
     * Tempo da OV no status SAP atual (Relatórios → Status das OVs). Dias corridos desde `notes.dt_status`.
     *  - fast_statuses: status que devem andar em ~2 dias (Pré-análise 2, Análise 21): âmbar a partir de `fast.warn`, vermelho a partir de `fast.danger`;
     *  - os demais: âmbar a partir de `default.warn`, vermelho a partir de `default.danger`;
     *  - excluded_statuses: fora do panorama (98 e 99: OV encerrada);
     *  - unregulated_rubrics: rubricas em que normalmente não contamos prazo regulatório (saem com o filtro "Só prazo regulatório").
     * Sobrescrevível em system_settings (`ov_status_aging.*`) ou em config/sicode.php por região.
     *
     * @return array{fast_statuses: array<int,string>, fast: array{warn:int,danger:int}, default: array{warn:int,danger:int}, excluded_statuses: array<int,string>, unregulated_rubrics: array<int,string>}
     */
    public static function ovStatusAging(): array
    {
        $read = function (string $key, $default) {
            $value = self::databaseRule('ov_status_aging.' . $key) ?? config('sicode.rules.' . self::ruleset() . '.ov_status_aging.' . $key);

            return $value ?? $default;
        };
        $list = fn (string $key, array $default) => array_values(array_filter(array_map(fn ($v) => trim((string) $v), (array) $read($key, $default)), fn ($v) => $v !== ''));
        $days = function (string $key, int $default) use ($read) {
            $value = $read($key, $default);

            return is_numeric($value) && (int) $value > 0 ? (int) $value : $default;
        };

        $fastWarn    = $days('fast.warn', 2);
        $defaultWarn = $days('default.warn', 10);

        return [
            'fast_statuses'       => $list('fast_statuses', ['2', '21']),
            'fast'                => ['warn' => $fastWarn, 'danger' => max($fastWarn + 1, $days('fast.danger', 5))],
            'default'             => ['warn' => $defaultWarn, 'danger' => max($defaultWarn + 1, $days('default.danger', 20))],
            'excluded_statuses'   => $list('excluded_statuses', ['98', '99']),
            'unregulated_rubrics' => $list('unregulated_rubrics', ['Acompanhamento', 'Mercado/Não Regulado', 'Desconsiderar', 'Incoporação']),
        ];
    }

    /**
     * Prazo de entrega da ADS após a conclusão informada. Por padrão 3 dias úteis; a região pode
     * trocar para dias corridos (ads.delivery_deadline.business_days) ou mudar a quantidade.
     */
    public static function adsDeliveryDeadlineDays(): int
    {
        $value = self::databaseRule('ads.delivery_deadline.days')
            ?? config('sicode.rules.' . self::ruleset() . '.ads.delivery_deadline.days');

        return is_numeric($value) && (int) $value > 0 ? (int) $value : 3;
    }

    public static function adsDeliveryDeadlineUsesBusinessDays(): bool
    {
        return self::boolRule('ads.delivery_deadline.business_days', true);
    }

    /** Texto do prazo para telas e mensagens: "3 dias úteis" ou "3 dias corridos". */
    public static function adsDeliveryDeadlineLabel(): string
    {
        $days = self::adsDeliveryDeadlineDays();

        return $days . ' ' . ($days === 1 ? 'dia' : 'dias') . ' ' . (self::adsDeliveryDeadlineUsesBusinessDays() ? 'úteis' : 'corridos');
    }

    public static function analysisEnvironmentWithoutReason(): bool
    {
        return self::boolRule('analysis.environment_without_reason', false);
    }

    /** Opções em uso (cadastro Categorias e motivos → Conclusões). */
    public static function analysisConclusionOptions(): array
    {
        return Conclusions::options('analises');
    }

    /** Lista de fábrica da região (config + system_settings): semente e reserva do cadastro. */
    public static function analysisConclusionDefaults(): array
    {
        return self::stringOptionsRule('analysis.conclusions', [
            'ISR - LIBERADO'           => 'ISR - LIBERADO',
            'ENVIADO A CAMPO'          => 'ENVIADO A CAMPO',
            'ENVIADO AO DESENHO'       => 'ENVIADO AO DESENHO',
            'ENVIADO CARTA AO CLIENTE' => 'ENVIADO CARTA AO CLIENTE',
            'ENVIADO RESPOSTA EMPRESA' => 'ENVIADO RESPOSTA EMPRESA',
            'ENVIADO PARA O STATUS 21' => 'ENVIADO PARA O STATUS 21',
        ]);
    }

    /** Opções em uso (cadastro Categorias e motivos → Conclusões). */
    public static function preAnalysisConclusionOptions(): array
    {
        return Conclusions::options('analises_pre');
    }

    /** Lista de fábrica da região (config + system_settings): semente e reserva do cadastro. */
    public static function preAnalysisConclusionDefaults(): array
    {
        return self::stringOptionsRule('analysis.pre_analysis_conclusions', [
            'ISR - LIBERADO'               => 'ISR - LIBERADO',
            'ENVIADO A CAMPO'              => 'ENVIADO A CAMPO',
            'ENVIADO AO DESENHO/ORÇAMENTO' => 'ENVIADO AO DESENHO/ORÇAMENTO',
            'ENVIADO CARTA AO CLIENTE'     => 'ENVIADO CARTA AO CLIENTE',
            'ENVIADO RESPOSTA EMPRESA'     => 'ENVIADO RESPOSTA EMPRESA',
            'ENVIADO PARA CONSTRUÇÃO'      => 'ENVIADO PARA CONSTRUÇÃO',
            'ARQUIVADO'                    => 'ARQUIVADO',
        ]);
    }

    public static function isValidAnalysisConclusion(?string $conclusion): bool
    {
        return self::hasStringOption(self::analysisConclusionOptions(), $conclusion);
    }

    public static function isValidPreAnalysisConclusion(?string $conclusion): bool
    {
        return self::hasStringOption(self::preAnalysisConclusionOptions(), $conclusion);
    }

    public static function visibleCompanyIdsFor(User $user): array
    {
        return self::visibleCompanyIdsCollectionFor($user)->all();
    }

    public static function userCanAccessCompany(User $user, ?string $companyId): bool
    {
        if (!$companyId) {
            return false;
        }

        if (!$user->usesContractDispatch()) {
            return true;
        }

        return self::visibleCompanyIdsCollectionFor($user)->contains($companyId);
    }

    public static function primaryCompanyNameFor(User $user): ?string
    {
        if (!$user->usesContractDispatch()) {
            return null;
        }

        $companyId = $user->company_id
            ?: self::visibleCompanyIdsCollectionFor($user)->first();

        if (!$companyId) {
            return null;
        }

        return Company::where('id', $companyId)->value('name');
    }

    public static function applyContractDispatchListVisibility($query, User $user, string $serviceId)
    {
        if (!$user->usesContractDispatch()) {
            return $query;
        }

        $companyIds = self::visibleCompanyIdsFor($user);

        if (!count($companyIds)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->whereHas('Productions', function ($q) use ($companyIds, $serviceId) {
            $q->where('service_id', $serviceId)
                ->whereIn('company_id', $companyIds)
                ->where('completed', false);
        });
    }

    public static function hasCompanyDispatchProductionFor(Note $note, User $user, string $serviceId): bool
    {
        if (!$user->usesContractDispatch()) {
            return true;
        }

        $companyIds = self::visibleCompanyIdsFor($user);

        if (!count($companyIds)) {
            return false;
        }

        if ($note->relationLoaded('Productions')) {
            return $note->Productions
                ->where('service_id', $serviceId)
                ->whereIn('company_id', $companyIds)
                ->where('completed', false)
                ->isNotEmpty();
        }

        return $note->Productions()
            ->where('service_id', $serviceId)
            ->whereIn('company_id', $companyIds)
            ->where('completed', false)
            ->exists();
    }

    public static function applyContractDispatchMainVisibility(
        $query,
        User $user,
        string $serviceId,
        callable $applyStatusRules,
        bool $includeCompletedCompanyActivity = false
    ) {
        if (!$user->usesContractDispatch()) {
            $applyStatusRules($query);

            return $query;
        }

        $companyIds = self::visibleCompanyIdsFor($user);

        if (!count($companyIds)) {
            return $query->whereRaw('0 = 1');
        }

        return $query->where(function ($visibility) use ($applyStatusRules, $companyIds, $serviceId) {
            $visibility->where(function ($statusRules) use ($applyStatusRules) {
                $applyStatusRules($statusRules);
            })->orWhereHas('Productions', function ($production) use ($companyIds, $serviceId) {
                $production->where('service_id', $serviceId)
                    ->whereIn('company_id', $companyIds)
                    ->where('completed', false);
            });
        })->whereHas('Productions', function ($production) use ($companyIds, $serviceId, $includeCompletedCompanyActivity) {
            $production->where('service_id', $serviceId)
                ->whereIn('company_id', $companyIds)
                ->when(!$includeCompletedCompanyActivity, fn ($production) => $production->where('completed', false));
        });
    }

    public static function openCompanyStackProductionFor(Note $note, User $user, string $serviceId): ?Production
    {
        return app(PartnerStackQuery::class)->openFor($note, $serviceId, $user);
    }

    public static function dispatchDdFor(Note $note, string $serviceId, ?Production $production = null): ?string
    {
        $wpas = $note->relationLoaded('Wpas')
            ? $note->Wpas
            : $note->Wpas()->get();

        $wpas = $wpas->filter(fn ($wpa) => filled($wpa->dd));

        if ($production) {
            $dd = $wpas
                ->where('production_id', $production->id)
                ->sortByDesc('id')
                ->first()?->dd;

            if ($dd) {
                return $dd;
            }
        }

        $openProductionIds = $note->relationLoaded('Productions')
            ? $note->Productions
                ->where('service_id', $serviceId)
                ->where('completed', false)
                ->where('confirmed', false)
                ->pluck('id')
                ->all()
            : $note->Productions()
                ->where('service_id', $serviceId)
                ->where('completed', false)
                ->where('confirmed', false)
                ->pluck('id')
                ->all();

        if (count($openProductionIds)) {
            $dd = $wpas
                ->filter(fn ($wpa) => (string) $wpa->service_id === (string) $serviceId || is_null($wpa->service_id))
                ->whereIn('production_id', $openProductionIds)
                ->sortByDesc('id')
                ->first()?->dd;

            if ($dd) {
                return $dd;
            }
        }

        $dd = $wpas
            ->filter(fn ($wpa) => (string) $wpa->service_id === (string) $serviceId || is_null($wpa->service_id))
            ->whereNull('production_id')
            ->sortByDesc('id')
            ->first()?->dd;

        if ($dd) {
            return $dd;
        }

        return $wpas->filter(fn ($wpa) => is_null($wpa->service_id))->sortByDesc('id')->first()?->dd;
    }

    private static function visibleCompanyIdsCollectionFor(User $user): Collection
    {
        // O escopo empresarial vem do cadastro do usuário. O contrato pode ser
        // inexistente e não deve ser necessário para descobrir a empresa.
        $ids = collect([$user->company_id]);

        if ($user->relationLoaded('Companies')) {
            $ids = $ids->merge($user->Companies->pluck('id'));
        } else {
            $ids = $ids->merge($user->Companies()->pluck('companies.id'));
        }

        $ids = $ids
            ->filter()
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();

        if ($ids->isEmpty()) {
            return $ids;
        }

        // Usuário cadastrado na MATRIZ enxerga a própria empresa e suas filiais.
        $rootIds = Company::query()
            ->whereIn('id', $ids->all())
            ->get(['id', 'parent_id'])
            ->map(fn (Company $company) => (string) ($company->parent_id ?: $company->id))
            ->unique()
            ->values();

        return Company::query()
            ->whereIn('id', $rootIds->all())
            ->orWhereIn('parent_id', $rootIds->all())
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();
    }

    private static function boolRule(string $key, bool $default = false): bool
    {
        $override = self::databaseRule($key);

        if ($override !== null) {
            return filter_var($override, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? $default;
        }

        return (bool) config('sicode.rules.' . self::ruleset() . '.' . $key, $default);
    }

    private static function stringOptionsRule(string $key, array $default = []): array
    {
        $options = self::databaseRule($key);

        if ($options === null) {
            $options = config('sicode.rules.' . self::ruleset() . '.' . $key, $default);
        }

        if (!is_array($options)) {
            return $default;
        }

        return collect($options)
            ->mapWithKeys(fn ($label, $value) => [(string) $value => (string) $label])
            ->filter(fn ($label, $value) => filled($value) && filled($label))
            ->all();
    }

    private static function databaseRule(string $key)
    {
        try {
            $value = SystemSetting::getValue('sicode.rules.' . self::ruleset() . '.' . $key);
        } catch (Throwable $exception) {
            return null;
        }

        if ($value === null || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        if (json_last_error() === JSON_ERROR_NONE) {
            return $decoded;
        }

        return $value;
    }

    private static function hasStringOption(array $options, ?string $value): bool
    {
        if (!filled($value) || $value === '0') {
            return false;
        }

        return array_key_exists($value, $options);
    }
}
