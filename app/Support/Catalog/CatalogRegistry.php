<?php

namespace App\Support\Catalog;

use App\Models\{ActivityConclusion, CancellationCategory, Category, ConclusionList, ProjectReviewCategory, ProjectReviewItem, ProjectReviewSubcategory, QualityRejectionCategory, Subcategory, SurveyNeCause, SurveyNeReason, User, WorkScheduleRestrictionReason, WorkScheduleServiceType};
use App\Models\Closure\{ClosureIssueCategory, ClosureIssueSubcategory, ClosurePauseCategory};
use App\Support\Conclusions\ConclusionDefaults;
use Illuminate\Support\Facades\Gate;

/**
 * Registro único dos catálogos "categoria → subcategoria → item" cadastráveis pelo admin (docs/admin/CATALOGOS.md).
 *
 * Cada catálogo descreve as tabelas do cadastro: o motor `CatalogService` e a tela
 * `Admin\Catalog\Manager` leem só daqui. Catálogo novo = uma entrada aqui, sem tela nova.
 *
 * Catálogo: `label`, `group` (área/atividade que usa), `icon`, `hint`, `consumers` (telas que leem o cadastro), `can` (quem edita),
 *   `levels` (1 a 3 níveis) e `settings` (configuração solta da área, opcional).
 * Nível: `label`/`plural`, `model`, `parent` (coluna FK do pai; no 1º nível, `self` = auto-relação), `order` (coluna de ordem ou null),
 *   `links` (relação N:N escolhida por marcação: `relação => [label, hint, empty, options]`), `uniqueAcross` (nome único no nível
 *   inteiro, não só dentro do pai; valor = relação do pai para a mensagem), `active` (tem coluna `active`), `description`, `code`, `uppercase`, `flags` (booleans), `numbers`, `usage` (relações que
 *   bloqueiam a exclusão: `relação => rótulo no plural`), `atLeastOne` (flags em que ao menos uma precisa estar ligada).
 *   `fixed` (nível só de leitura: as linhas nascem com o código), `guard` (fn(?Model, ação, ?pai): ?string — motivo da recusa de
 *   `create`/`deactivate`/`delete`) e `badges` (fn(Model): lista de [label, hint, tone] mostrada na linha).
 */
final class CatalogRegistry
{
    /** Áreas na ordem do fluxo (mesma ideia do menu superior). */
    public const GROUPS = [
        'engenharia'   => ['label' => 'Engenharia', 'icon' => 'ri-compasses-2-line'],
        'levantamento' => ['label' => 'Levantamento', 'icon' => 'ri-map-pin-line'],
        'responsavel'  => ['label' => 'Responsável e retorno interno', 'icon' => 'ri-reply-line'],
        'programacao'  => ['label' => 'Programação de obras', 'icon' => 'ri-calendar-event-line'],
        'pagamento'    => ['label' => 'Pagamento e despacho', 'icon' => 'ri-bank-card-line'],
        'qualidade'    => ['label' => 'Qualidade', 'icon' => 'ri-shield-check-line'],
        'encerramento' => ['label' => 'Encerramento', 'icon' => 'ri-lock-2-line'],
        'atividades'   => ['label' => 'Todas as atividades', 'icon' => 'ri-stack-line'],
    ];

    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'analise-projetos' => [
                'label'     => 'Análise de projetos',
                'group'     => 'engenharia',
                'icon'      => 'ri-draft-line',
                'hint'      => 'Categoria, subcategoria e item usados nos apontamentos da análise (a fila lista em ordem alfabética).',
                'consumers' => ['Análise de projetos (fila e histórico)', 'Painel de governança', 'Exportação de governança'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('admin') || Gate::forUser($user)->allows('analyst'),
                'settings'  => 'survey_service',
                'levels'    => [
                    [
                        'label'  => 'Categoria', 'plural' => 'Categorias', 'model' => ProjectReviewCategory::class,
                        'active' => true,
                        'usage'  => ['Subcategories' => 'subcategorias'],
                    ],
                    [
                        'label'  => 'Subcategoria', 'plural' => 'Subcategorias', 'model' => ProjectReviewSubcategory::class, 'parent' => 'category_id',
                        'active' => true,
                        'usage'  => ['Items' => 'itens', 'Findings' => 'apontamentos'],
                    ],
                    [
                        'label'  => 'Item', 'plural' => 'Itens', 'model' => ProjectReviewItem::class, 'parent' => 'subcategory_id',
                        'active' => true,
                        'usage'  => ['Findings' => 'apontamentos'],
                    ],
                ],
            ],

            'levantamento-ne' => [
                'label'     => 'Não executado (NE) do Levantamento',
                'group'     => 'levantamento',
                'icon'      => 'ri-forbid-line',
                'hint'      => 'Motivo (macro) e causa (opcional) escolhidos quando o Levantamento é encerrado como Não executado. Motivo com causas ativas obriga a escolher a causa.',
                'consumers' => ['Levantamento: encerramento (normal e da Qualidade)', 'Relatórios de produção (colunas Motivo e Causa do NE)'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('admin'),
                'levels'    => [
                    [
                        'label' => 'Motivo', 'plural' => 'Motivos', 'model' => SurveyNeReason::class,
                        'order' => 'display_order', 'active' => true, 'description' => true, 'uppercase' => true,
                        'usage' => ['Causes' => 'causas', 'Analises' => 'levantamentos'],
                    ],
                    [
                        'label' => 'Causa', 'plural' => 'Causas', 'model' => SurveyNeCause::class, 'parent' => 'survey_ne_reason_id',
                        'order' => 'display_order', 'active' => true, 'description' => true, 'uppercase' => true,
                        'usage' => ['Analises' => 'levantamentos'],
                    ],
                ],
            ],

            'retorno-interno' => [
                'label'     => 'Retorno interno',
                'group'     => 'responsavel',
                'icon'      => 'ri-arrow-go-back-line',
                'hint'      => 'Motivo do RI: categoria e subcategoria escolhidas ao devolver. Em cada categoria, marque as atividades que a recebem; o mesmo motivo serve a várias sem repetir cadastro.',
                'consumers' => ['Todo pedido de RI', 'Estatística: Painel do RI e exportações'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('admin'),
                'levels'    => [
                    [
                        'label'     => 'Categoria', 'plural' => 'Categorias', 'model' => Category::class,
                        'uppercase' => true, 'description' => true,
                        'links'     => ['Services' => [
                            'label'   => 'Vale para',
                            'hint'    => 'Atividades que recebem o RI com esta categoria. Nenhuma marcada = todas.',
                            'empty'   => 'Todas as atividades',
                            'options' => fn () => app(\App\Services\InternalReturn\Support\InternalReturnSettings::class)->resolvers()->pluck('service', 'uuid')->all(),
                        ]],
                        'usage' => ['Subcategories' => 'subcategorias'],
                    ],
                    [
                        'label'     => 'Subcategoria', 'plural' => 'Subcategorias', 'model' => Subcategory::class, 'parent' => 'category_id',
                        'uppercase' => true, 'description' => true, 'uniqueAcross' => 'Category',
                        'flags'     => ['needFile' => ['label' => 'Exige arquivo', 'hint' => 'Quem usar esta subcategoria precisa anexar um arquivo.', 'icon' => 'ri-attachment-2', 'default' => false]],
                        'usage'     => ['Reclaims' => 'retornos'],
                    ],
                ],
            ],

            'programacao-servicos' => [
                'label'     => 'Tipos de serviço',
                'group'     => 'programacao',
                'icon'      => 'ri-tools-line',
                'hint'      => 'Tipo de serviço de cada programação da obra (a tela da obra lista nesta ordem).',
                'consumers' => ['Programação: tela da obra'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('work_schedule.manage'),
                'levels'    => [
                    [
                        'label' => 'Tipo de serviço', 'plural' => 'Tipos de serviço', 'model' => WorkScheduleServiceType::class,
                        'order' => 'display_order', 'active' => true,
                        'usage' => ['Schedules' => 'programações'],
                    ],
                ],
            ],

            'programacao-restricoes' => [
                'label'     => 'Motivos de restrição',
                'group'     => 'programacao',
                'icon'      => 'ri-error-warning-line',
                'hint'      => 'Por que a programação não foi executada como planejado (reprogramação e execução parcial).',
                'consumers' => ['Programação: reprogramar e confirmar execução'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('work_schedule.manage'),
                'levels'    => [
                    [
                        'label' => 'Motivo', 'plural' => 'Motivos', 'model' => WorkScheduleRestrictionReason::class,
                        'order' => 'display_order', 'active' => true,
                        'usage' => ['Schedules' => 'programações'],
                    ],
                ],
            ],

            'cancelamento' => [
                'label'     => 'Cancelamento de pagamento',
                'group'     => 'pagamento',
                'icon'      => 'ri-close-circle-line',
                'hint'      => 'Motivos do pedido de cancelamento e a regra de evidência de cada um.',
                'consumers' => ['Serviços: pedido de cancelamento', 'Despacho: fila e análise de cancelamentos', 'Relatórios de cancelamento'],
                'can'       => fn (User $user) => $user->can('manage', \App\Models\CancellationCategory::class),
                'levels'    => [
                    [
                        'label'   => 'Motivo', 'plural' => 'Motivos', 'model' => CancellationCategory::class,
                        'order'   => 'display_order', 'active' => true, 'description' => true, 'slug' => true,
                        'flags'   => ['require_evidence' => ['label' => 'Exige evidência', 'hint' => 'O pedido só segue com arquivo(s) de evidência.', 'icon' => 'ri-attachment-2', 'default' => true]],
                        'numbers' => ['min_evidence_files' => ['label' => 'Mínimo de evidências', 'min' => 0, 'default' => 1, 'when' => 'require_evidence']],
                        'usage'   => ['requests' => 'pedidos'],
                    ],
                ],
            ],

            'qualidade-rejeicao' => [
                'label'     => 'Rejeição da Qualidade',
                'group'     => 'qualidade',
                'icon'      => 'ri-error-warning-line',
                'hint'      => 'Motivos que o N1 e o N2 escolhem ao devolver uma obra. Ligue o 1º e/ou o 2º ciclo em que cada um aparece.',
                'consumers' => ['Qualidade: rejeição de processos'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('quality.manage') || Gate::forUser($user)->allows('admin'),
                'levels'    => [
                    [
                        'label'      => 'Motivo', 'plural' => 'Motivos', 'model' => QualityRejectionCategory::class, 'parent' => 'self',
                        'order'      => 'sort_order', 'active' => true, 'description' => true, 'code' => true,
                        'flags'      => self::qualityFlags(),
                        'atLeastOne' => ['applies_project', 'applies_budget'],
                        'usage'      => ['Children' => 'subcategorias', 'Items' => 'rejeições'],
                    ],
                    [
                        'label'      => 'Subcategoria', 'plural' => 'Subcategorias', 'model' => QualityRejectionCategory::class, 'parent' => 'parent_id',
                        'order'      => 'sort_order', 'active' => true, 'description' => true, 'code' => true,
                        'flags'      => self::qualityFlags(),
                        'atLeastOne' => ['applies_project', 'applies_budget'],
                        'usage'      => ['SubItems' => 'rejeições'],
                    ],
                ],
            ],

            'encerramento-pendencias' => [
                'label'     => 'Pendências do Encerramento',
                'group'     => 'encerramento',
                'icon'      => 'ri-alert-line',
                'hint'      => 'Categoria e subcategoria das pendências abertas entre áreas durante o encerramento.',
                'consumers' => ['Encerramento: obras e pendências', 'Portal da parceira: pendências do encerramento'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('closure.manage') || Gate::forUser($user)->allows('admin'),
                'levels'    => [
                    [
                        'label' => 'Categoria', 'plural' => 'Categorias', 'model' => ClosureIssueCategory::class,
                        'order' => 'display_order', 'active' => true, 'description' => true, 'slug' => true,
                        'usage' => ['Subcategories' => 'subcategorias', 'Issues' => 'pendências'],
                    ],
                    [
                        'label' => 'Subcategoria', 'plural' => 'Subcategorias', 'model' => ClosureIssueSubcategory::class, 'parent' => 'closure_issue_category_id',
                        'order' => 'display_order', 'active' => true, 'description' => true, 'slug' => true,
                        'flags' => ['requires_description' => ['label' => 'Exige descrição', 'hint' => 'Quem abrir a pendência precisa descrever o problema.', 'icon' => 'ri-text', 'default' => false]],
                        'usage' => ['Issues' => 'pendências'],
                    ],
                ],
            ],

            'encerramento-pausas' => [
                'label'     => 'Causas de pausa do Encerramento',
                'group'     => 'encerramento',
                'icon'      => 'ri-pause-circle-line',
                'hint'      => 'Causa escolhida ao pausar uma Ordem; o Painel analítico soma o tempo parado por causa.',
                'consumers' => ['Encerramento: pausa (Minha atividade, controle e Gestão da Obra)', 'Painel analítico gerencial'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('closure.manage') || Gate::forUser($user)->allows('admin'),
                'levels'    => [
                    [
                        'label' => 'Causa', 'plural' => 'Causas', 'model' => ClosurePauseCategory::class,
                        'order' => 'display_order', 'active' => true, 'description' => true, 'slug' => true,
                        'usage' => ['Periods' => 'períodos de pausa'],
                    ],
                ],
            ],

            'conclusoes' => [
                'label'     => 'Conclusões',
                'group'     => 'atividades',
                'icon'      => 'ri-checkbox-circle-line',
                'hint'      => 'Opções do campo Conclusão no encerramento de cada atividade. Mude o texto, a ordem ou desative à vontade: o valor gravado não muda, e o histórico continua igual.',
                'consumers' => ['Formulário de encerramento de cada atividade', 'Encerramento em massa'],
                'can'       => fn (User $user) => Gate::forUser($user)->allows('admin'),
                'levels'    => [
                    [
                        'label' => 'Atividade', 'plural' => 'Atividades', 'model' => ConclusionList::class,
                        'order' => 'display_order', 'fixed' => true, 'usage' => ['Conclusions' => 'conclusões'],
                    ],
                    [
                        'label'  => 'Conclusão', 'plural' => 'Conclusões', 'model' => ActivityConclusion::class, 'parent' => 'conclusion_list_id',
                        'order'  => 'display_order', 'active' => true,
                        'guard'  => fn (?ActivityConclusion $row, string $action, ?int $parentId) => self::conclusionGuard($row, $action, $parentId),
                        'badges' => fn (ActivityConclusion $row) => array_values(array_filter([
                            mb_strtoupper($row->name) !== $row->value ? ['label' => 'Grava: ' . $row->value, 'hint' => 'Valor gravado na obra e usado nos relatórios. Não muda.', 'tone' => 'muted'] : null,
                            ($rule = $row->rule()) ? ['label' => 'Regra do sistema', 'hint' => $rule, 'tone' => 'blue'] : null,
                        ])),
                    ],
                ],
            ],
        ];
    }

    /** Catálogos que o usuário pode editar (as chaves seguem a ordem do registro). */
    public static function allowedFor(User $user): array
    {
        return array_filter(self::all(), fn (array $catalog) => (bool) $catalog['can']($user));
    }

    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    private static function conclusionGuard(?ActivityConclusion $row, string $action, ?int $parentId): ?string
    {
        if ($action === 'create') {
            return ConclusionDefaults::isClosed((string) ConclusionList::query()->whereKey($parentId)->value('slug'))
                ? 'Esta lista é uma decisão de duas saídas do fluxo: dá para mudar só o texto e a ordem.' : null;
        }

        $list = $row->ConclusionList->slug;

        if ($action === 'deactivate') {
            if (ConclusionDefaults::isRequired($list, $row->value)) {
                return 'O fluxo depende desta conclusão: dá para mudar só o texto e a ordem.';
            }

            $others = ActivityConclusion::query()->where('conclusion_list_id', $row->conclusion_list_id)->where('active', true)->whereKeyNot($row->id)->exists();

            return $others ? null : 'Deixe ao menos uma conclusão ativa: sem ela ninguém encerra a atividade.';
        }

        return match (true) {
            $row->rule() !== null => 'Não dá para excluir: o sistema tem uma regra ligada a esta conclusão.',
            $row->isUsed()        => 'Não dá para excluir: já há obras encerradas com esta conclusão. Desative para tirar da lista sem perder o histórico.',
            default               => ($row->active ? self::conclusionGuard($row, 'deactivate', $parentId) : null),
        };
    }

    private static function qualityFlags(): array
    {
        return [
            'applies_project' => ['label' => '1º ciclo', 'hint' => 'Aparece para o N1 e o N2 no 1º ciclo (projeto).', 'icon' => 'ri-draft-line', 'default' => true],
            'applies_budget'  => ['label' => '2º ciclo', 'hint' => 'Aparece para o N1 e o N2 no 2º ciclo (orçamento).', 'icon' => 'ri-money-dollar-circle-line', 'default' => true],
        ];
    }
}
