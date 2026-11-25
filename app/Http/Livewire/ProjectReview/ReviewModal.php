<?php

namespace App\Http\Livewire\ProjectReview;

use App\Models\{File, Notetimeline, Production, ProjectReviewCategory, ProjectReviewCycle, ProjectReviewDraft, ProjectReviewItem, ProjectReviewMessage, ProjectReviewSubcategory, User};
use App\Notifications\SystemNotification;
use App\Services\Files\FileStorageService;
use App\Services\ProjectReview\{ProjectReviewDecisions, ProjectReviewOrdersSummary};
use App\Support\Notifications\UserNotificationData;
use Illuminate\Support\Facades\{DB, Log, Schema};
use Livewire\Component;

/**
 * Modal da Análise de Projeto (uma produção): contexto, conversa, itens da análise e decisão.
 * Fica separado da Lista para Analisar (`Queue`) para que cada interação aqui não refaça a consulta da lista
 * e a lista não carregue a taxonomia nem a análise aberta a cada requisição.
 */
class ReviewModal extends Component
{
    /** Origem do apontamento: rótulo e tom (a barra colorida da linha). */
    public const ORIGINS = [
        'PROJETO'      => ['label' => 'Projeto', 'tone' => 'blue'],
        'LEVANTAMENTO' => ['label' => 'Levantamento', 'tone' => 'amber'],
        'AMBOS'        => ['label' => 'Ambos', 'tone' => 'green'],
    ];

    /** Movimento do item: rótulo e tom do selo. */
    public const ACTIONS = [
        'FALTA'     => ['label' => 'Falta', 'tone' => 'red'],
        'ADICIONAR' => ['label' => 'Adicionar', 'tone' => 'green'],
        'REMOVER'   => ['label' => 'Remover', 'tone' => 'amber'],
        'ALTERAR'   => ['label' => 'Alterar', 'tone' => 'blue'],
    ];

    public ?Production $selectedProduction = null;

    public ?ProjectReviewCycle $selectedCycle = null;

    public string $analystNote = '';

    public string $requiresSapRelease = '';

    public array $findingRows = [];

    public string $newReply = '';

    public ?int $selectedCategoryId = null;

    public ?int $selectedSubcategoryId = null;

    public string $selectedPointLabel = 'P1';

    public string $selectedPointFilter = '';

    public array $pointRenameInputs = [];

    public string $selectedOrigin = 'PROJETO';

    public string $selectedActionType = 'FALTA';

    public string $duplicateMode = '';

    public string $duplicateReference = '';

    public string $duplicatePointLabel = '';

    public array $collapsedGroups = [];

    public array $collapsedCategories = [];

    public array $collapsedSubcategories = [];

    public ?string $draftSavedAt = null;

    /** Confirmação de "Finalizar análise" no rodapé (sem diálogo em JS). */
    public bool $confirmingFinalize = false;

    /** Produção vinda do link da notificação (`?production=`): abre o modal assim que a página carrega. */
    public ?int $openOnLoad = null;

    protected $listeners = [
        'openProjectReview'          => 'openReview',
        'openReviewFromNotification' => 'openReviewFromNotification',
    ];

    public function mount(): void
    {
        $id               = (int) request()->query('production', 0);
        $this->openOnLoad = $id > 0 ? $id : null;
    }

    /** `wire:init`: abre a análise pedida pelo link da notificação. */
    public function openFromUrl(): void
    {
        if ($this->openOnLoad) {
            $id               = $this->openOnLoad;
            $this->openOnLoad = null;
            $this->openReview($id);
        }
    }

    /** Taxonomia ativa, lida uma vez por requisição (não viaja no estado do componente). */
    public function getSubcategoriesProperty()
    {
        return ProjectReviewSubcategory::query()
            ->with([
                'Category:id,name,active',
                'Items' => fn ($q) => $q->select('id', 'subcategory_id', 'name', 'active')->orderBy('name'),
            ])
            ->where('active', true)
            ->orderBy('name')
            ->get();
    }

    public function getCategoriesProperty()
    {
        return ProjectReviewCategory::query()
            ->where('active', true)
            ->orderBy('name')
            ->get();
    }

    /** Cabeçalho e resumo da produção aberta (o que a view mostra no topo do modal). */
    public function getContextProperty(): array
    {
        $production = $this->selectedProduction;
        $cycle      = $this->selectedCycle;

        if (!$production || !$cycle) {
            return [];
        }

        $cycles = collect($production->ProjectReviewCycles);

        return [
            'note'       => (string) ($production->Note->note ?? ''),
            'isOv'       => (int) ($production->Note->type_note ?? 0) === 2,
            'drafter'    => $production->User->name ?? null,
            'company'    => $production->Company->name ?? null,
            'service'    => $production->Service->service ?? null,
            'round'      => (int) $cycle->round_number,
            'isReturn'   => (int) $cycle->round_number > 1 || $cycles->contains(fn ($c) => $c->decision === 'REJECTED'),
            'sentAt'     => $cycle->submitted_at,
            'pending'    => $cycle->decision === 'PENDING',
            'decision'   => $cycle->decision,
            'statusNow'  => $production->Note->nstats ?? null,
            'daysLeft'   => is_numeric($production->Note->days_left ?? null) ? (int) $production->Note->days_left : null,
            'purpose'    => $production->Analise->preresult ?? null,
            'conclusion' => $production->Analise->conclusion ?? null,
            'info'       => $production->Analise->info ?? null,
        ];
    }

    /** Comparativo e histórico de ordens (regra em `ProjectReviewOrdersSummary`). */
    public function getOrdersSummaryProperty(): ?array
    {
        if (!$this->selectedProduction || !$this->selectedCycle) {
            return null;
        }

        return ProjectReviewOrdersSummary::build($this->selectedProduction->ProjectReviewCycles, $this->selectedCycle);
    }

    /** Arquivos da nota (mais recentes primeiro), com o serviço de cada um: uma consulta por requisição. */
    public function getProjectFilesProperty()
    {
        if (!$this->selectedProduction) {
            return collect();
        }

        return File::query()
            ->with('Service:uuid,service')
            ->where('note_id', $this->selectedProduction->note_id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function getReviewMessagesProperty()
    {
        if (!$this->selectedProduction) {
            return collect();
        }

        return ProjectReviewMessage::query()
            ->with('User:id,name')
            ->where('production_id', $this->selectedProduction->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();
    }

    /** @return array{total: int, conform: int, pending: int} */
    public function getFindingStatsProperty(): array
    {
        $total   = count($this->findingRows);
        $conform = collect($this->findingRows)->filter(fn ($row) => !empty($row['is_conform']))->count();

        return ['total' => $total, 'conform' => $conform, 'pending' => $total - $conform];
    }

    /** Itens já apontados com a ref, subcategoria, origem e movimento escolhidos (o botão do item fica "adicionado"). */
    public function getAddedItemIdsProperty(): array
    {
        $ref = $this->normalizePointLabel($this->selectedPointLabel);

        return collect($this->findingRows)
            ->filter(fn ($row) => (int) ($row['subcategory_id'] ?? 0) === (int) $this->selectedSubcategoryId
                && (string) ($row['origin'] ?? 'PROJETO') === $this->selectedOrigin
                && (string) ($row['action_type'] ?? '') === $this->selectedActionType
                && $this->normalizePointLabel($row['point_label'] ?? '') === $ref)
            ->pluck('item_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function askFinalize(): void
    {
        $this->confirmingFinalize = true;
    }

    public function cancelFinalize(): void
    {
        $this->confirmingFinalize = false;
    }

    public function getAvailablePointLabelsProperty()
    {
        return collect($this->findingRows)
            ->map(fn ($row) => $this->normalizePointLabel($row['point_label'] ?? ''))
            ->filter(fn ($label) => $label !== '')
            ->unique()
            ->sort()
            ->values();
    }

    public function updatedSelectedPointFilter(): void
    {
        $this->selectedPointFilter = $this->normalizePointFilter($this->selectedPointFilter);
    }

    public function updatedSelectedPointLabel(): void
    {
        $this->selectedPointLabel = $this->normalizePointLabel($this->selectedPointLabel);
    }

    public function getAvailableSubcategoriesProperty()
    {
        if (!$this->selectedCategoryId) {
            return collect();
        }

        return $this->subcategories
            ->where('category_id', (int) $this->selectedCategoryId)
            ->sortBy('name')
            ->values();
    }

    public function getAvailableItemsProperty()
    {
        if (!$this->selectedSubcategoryId) {
            return collect();
        }

        $subcategory = $this->subcategories->firstWhere('id', (int) $this->selectedSubcategoryId);

        if (!$subcategory) {
            return collect();
        }

        $items = data_get($subcategory, 'Items', data_get($subcategory, 'items', []));

        return collect($items)
            ->filter(fn ($item) => (bool) data_get($item, 'active', false))
            ->sortBy(fn ($item) => (string) data_get($item, 'name', ''))
            ->values();
    }

    public function getFindingsTreeProperty()
    {
        $subcategories = $this->subcategories->keyBy('id');
        $originSort    = ['LEVANTAMENTO' => 1, 'PROJETO' => 2, 'AMBOS' => 3];

        $flat = collect($this->findingRows)
            ->filter(function ($row) {
                if ($this->selectedPointFilter === '') {
                    return true;
                }

                return $this->normalizePointLabel($row['point_label'] ?? '') === $this->selectedPointFilter;
            })
            ->map(function ($row, $index) use ($subcategories) {
                $subcategory  = $subcategories->get((int) ($row['subcategory_id'] ?? 0));
                $items        = data_get($subcategory, 'Items', data_get($subcategory, 'items', []));
                $selectedItem = collect($items)
                    ->firstWhere('id', (int) ($row['item_id'] ?? 0));
                $categoryName = data_get($subcategory, 'Category.name', data_get($subcategory, 'category.name', 'Sem categoria'));
                $origin       = (string) ($row['origin'] ?? 'PROJETO');

                if (!in_array($origin, ['LEVANTAMENTO', 'PROJETO', 'AMBOS'], true)) {
                    $origin = 'PROJETO';
                }
                $pointLabel = $this->normalizePointLabel($row['point_label'] ?? '');

                return [
                    'index'            => $index,
                    'point_label'      => $pointLabel,
                    'point_key'        => 'point_' . md5($pointLabel),
                    'subcategory_id'   => (int) ($row['subcategory_id'] ?? 0),
                    'subcategory_name' => data_get($subcategory, 'name', 'Subcategoria não encontrada'),
                    'category_name'    => $categoryName,
                    'item_id'          => $row['item_id'] ?? null,
                    'item_name'        => $row['item_name'] ?? data_get($selectedItem, 'name'),
                    'origin'           => $origin,
                    'action_type'      => $row['action_type'] ?? null,
                    'quantity'         => $row['quantity'] ?? null,
                    'note'             => $row['note'] ?? null,
                    'category_key'     => 'cat_' . md5((string) ($categoryName ?: 'sem-categoria')),
                    'subcategory_key'  => 'sub_' . md5($pointLabel . '|' . (int) ($row['subcategory_id'] ?? 0)),
                ];
            })
            ->values();

        $grouped = $flat
            ->groupBy('point_label')
            ->map(function ($pointRows, $pointLabel) use ($originSort) {
                return [
                    'point_label' => $pointLabel,
                    'point_key'   => 'point_' . md5((string) $pointLabel),
                    'categories'  => $pointRows
                        ->groupBy('category_name')
                        ->map(function ($categoryRows, $categoryName) use ($originSort, $pointLabel) {
                            return [
                                'category_name' => $categoryName,
                                'category_key'  => 'cat_' . md5((string) $pointLabel . '|' . (string) $categoryName),
                                'subcategories' => $categoryRows
                                    ->groupBy('subcategory_key')
                                    ->map(function ($subRows) use ($originSort) {
                                        $first = $subRows->first();

                                        return [
                                            'subcategory_name' => $first['subcategory_name'],
                                            'subcategory_key'  => $first['subcategory_key'],
                                            'origins'          => collect($subRows)
                                                ->groupBy('origin')
                                                ->sortBy(fn ($rows, $origin) => $originSort[$origin] ?? 99)
                                                ->map(function ($rows, $origin) {
                                                    return [
                                                        'origin' => $origin,
                                                        'rows'   => $rows->values()->all(),
                                                    ];
                                                })
                                                ->values()
                                                ->all(),
                                        ];
                                    })
                                    ->values()
                                    ->all(),
                            ];
                        })
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy(fn ($group) => $group['point_label'] ?? '')
            ->values()
            ->all();

        $activeRenameKeys = [];

        foreach ($grouped as $group) {
            $label              = (string) ($group['point_label'] ?? '');
            $key                = 'rename_' . md5($label);
            $activeRenameKeys[] = $key;

            if (!array_key_exists($key, $this->pointRenameInputs) || trim((string) $this->pointRenameInputs[$key]) === '') {
                $this->pointRenameInputs[$key] = $label;
            }
        }
        $this->pointRenameInputs = collect($this->pointRenameInputs)
            ->only($activeRenameKeys)
            ->all();

        return $grouped;
    }

    public function updatedSelectedCategoryId(): void
    {
        $this->selectedSubcategoryId = null;
    }

    public function openReview(int $productionId): void
    {
        $this->resetReviewForm();
        Log::info('project_review.openReview.start', ['production_id' => $productionId, 'user_id' => auth()->id()]);

        try {
            $this->selectedProduction = Production::with([
                'Note:id,note,type_note,nstats,days_left',
                'User:id,name',
                'Company:id,name',
                'Service',
                'Analise',
                'ProjectReviewCycles' => fn ($q) => $q->with('Orders')->latest('round_number'),
            ])->findOrFail($productionId);

            $this->selectedCycle = ProjectReviewCycle::query()
                ->with(['AllFindings.Item'])
                ->where('production_id', $this->selectedProduction->id)
                ->orderByRaw("CASE WHEN decision = 'PENDING' THEN 0 ELSE 1 END")
                ->orderByDesc('round_number')
                ->orderByDesc('id')
                ->first();

            if (!$this->selectedCycle) {
                Log::warning('project_review.openReview.no_cycle', ['production_id' => $productionId]);
                $this->dispatchBrowserEvent('swal', [
                    'position' => 'center',
                    'icon'     => 'warning',
                    'title'    => 'Rodada não encontrada',
                    'html'     => 'Não encontramos rodadas de Análise de Projeto para esta produção.',
                    'timer'    => 3500,
                ]);

                return;
            }

            if ($this->selectedCycle) {
                $this->findingRows = $this->selectedCycle->AllFindings->map(fn ($f) => $this->findingRowFromModel($f))->values()->all();

                if (
                    $this->selectedCycle->decision === 'PENDING'
                    && empty($this->findingRows)
                ) {
                    $previousRejectedCycle = $this->selectedProduction->ProjectReviewCycles
                        ->where('round_number', '<', $this->selectedCycle->round_number)
                        ->where('decision', 'REJECTED')
                        ->sortByDesc('round_number')
                        ->first();

                    if ($previousRejectedCycle) {
                        $previousRejectedCycle = ProjectReviewCycle::query()
                            ->with([
                                'AllFindings.Item',
                            ])
                            ->find($previousRejectedCycle->id);
                    }

                    if ($previousRejectedCycle) {
                        // A nova rodada parte da anterior inteira: pendências e itens já conferidos como conformes.
                        $this->findingRows = $previousRejectedCycle->AllFindings->map(fn ($f) => $this->findingRowFromModel($f))->values()->all();
                    }
                }
            }

            $this->restoreDraft();

            // Os apontamentos já foram copiados para `findingRows`: sem relações, o Livewire não as recarrega a cada clique.
            $this->selectedCycle->unsetRelations();

            if ($this->selectedPointLabel === '') {
                $this->selectedPointLabel = $this->normalizePointLabel($this->availablePointLabels->first() ?? '');
            }

            Log::info('project_review.openReview.success', [
                'production_id' => $this->selectedProduction->id ?? null,
                'cycle_id'      => $this->selectedCycle->id ?? null,
                'round'         => $this->selectedCycle->round_number ?? null,
            ]);
            $this->dispatchBrowserEvent('showModal', ['id' => 'projectReviewModal']);
        } catch (\Throwable $e) {
            report($e);
            Log::error('project_review.openReview.error', [
                'production_id' => $productionId,
                'message'       => $e->getMessage(),
            ]);
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Não foi possível abrir a análise',
                'html'     => 'A solicitação falhou ao carregar os dados da produção. Atualize a tela e tente novamente.',
                'timer'    => 4200,
            ]);
        }
    }

    public function openReviewFromNotification($productionId): void
    {
        $id = (int) $productionId;

        if ($id <= 0) {
            return;
        }

        $this->openReview($id);
    }

    public function saveDraftManually(): void
    {
        $saved = $this->persistDraft();

        if (!$saved) {
            return;
        }

        $this->dispatchBrowserEvent('hideModal');
        $this->resetReviewForm();

        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => 'Rascunho salvo',
            'timer'    => 1600,
        ]);
    }

    public function saveDraftSilently(): void
    {
        $this->persistDraft();
    }

    public function addEmptySubcategory(): void
    {
        if (!$this->selectedSubcategoryId) {
            return;
        }

        $pointLabel = $this->normalizePointLabel($this->selectedPointLabel);

        $this->findingRows[] = [
            'point_label'    => $pointLabel,
            'subcategory_id' => (int) $this->selectedSubcategoryId,
            'item_id'        => null,
            'item_name'      => null,
            'origin'         => $this->selectedOrigin,
            'action_type'    => null,
            'quantity'       => null,
            'note'           => '',
            'is_conform'     => false,
        ];
    }

    public function addItemToFindings(int $itemId): void
    {
        if (!$this->selectedSubcategoryId) {
            return;
        }

        $pointLabel = $this->normalizePointLabel($this->selectedPointLabel);

        $item = $this->availableItems->firstWhere('id', $itemId);

        if (!$item) {
            return;
        }

        $alreadyExists = collect($this->findingRows)->contains(function ($row) use ($itemId, $pointLabel) {
            return (int) ($row['subcategory_id'] ?? 0) === (int) $this->selectedSubcategoryId
                && (int) ($row['item_id'] ?? 0) === $itemId
                && (string) ($row['origin'] ?? 'PROJETO') === $this->selectedOrigin
                && (string) ($row['action_type'] ?? '') === $this->selectedActionType
                && $this->normalizePointLabel($row['point_label'] ?? '') === $pointLabel;
        });

        if ($alreadyExists) {
            return;
        }

        $this->findingRows[] = [
            'point_label'    => $pointLabel,
            'subcategory_id' => (int) $this->selectedSubcategoryId,
            'item_id'        => $itemId,
            'item_name'      => data_get($item, 'name'),
            'origin'         => $this->selectedOrigin,
            'action_type'    => $this->selectedActionType,
            'quantity'       => 1,
            'note'           => '',
            'is_conform'     => false,
        ];
    }

    public function toggleCategoryGroup(string $categoryKey): void
    {
        $this->collapsedCategories[$categoryKey] = !($this->collapsedCategories[$categoryKey] ?? false);
    }

    public function toggleSubcategoryGroup(string $subcategoryKey): void
    {
        $this->collapsedSubcategories[$subcategoryKey] = !($this->collapsedSubcategories[$subcategoryKey] ?? false);
    }

    public function toggleGroup(string $groupKey): void
    {
        $this->collapsedGroups[$groupKey] = !($this->collapsedGroups[$groupKey] ?? false);
    }

    public function removeFindingRow(int $index): void
    {
        if (isset($this->findingRows[$index])) {
            unset($this->findingRows[$index]);
            $this->findingRows = array_values($this->findingRows);
        }
    }

    public function requestDuplicateFindingRow(int $index): void
    {
        if (!isset($this->findingRows[$index])) {
            return;
        }

        $this->duplicateMode       = 'row';
        $this->duplicateReference  = (string) $index;
        $this->duplicatePointLabel = $this->normalizePointLabel($this->findingRows[$index]['point_label'] ?? '');
    }

    public function requestDuplicateSubcategoryGroup(string $subcategoryKey): void
    {
        $firstRow = collect($this->findingRows)->first(function ($row) use ($subcategoryKey) {
            $pointLabel = $this->normalizePointLabel($row['point_label'] ?? '');

            return 'sub_' . md5($pointLabel . '|' . (int) ($row['subcategory_id'] ?? 0)) === $subcategoryKey;
        });

        if (!$firstRow) {
            return;
        }

        $this->duplicateMode       = 'subcategory';
        $this->duplicateReference  = $subcategoryKey;
        $this->duplicatePointLabel = $this->normalizePointLabel($firstRow['point_label'] ?? '');
    }

    public function requestDuplicatePointGroup(string $pointLabel): void
    {
        $normalizedPointLabel = $this->normalizePointLabel($pointLabel);
        $hasRows              = collect($this->findingRows)->contains(function ($row) use ($normalizedPointLabel) {
            return $this->normalizePointLabel($row['point_label'] ?? '') === $normalizedPointLabel;
        });

        if (!$hasRows) {
            return;
        }

        $this->duplicateMode       = 'point';
        $this->duplicateReference  = $normalizedPointLabel;
        $this->duplicatePointLabel = $normalizedPointLabel;
    }

    public function renamePointGroup(string $sourcePointLabel, string $inputKey): void
    {
        $sourceNormalized = $this->normalizePointLabel($sourcePointLabel);
        $targetRaw        = (string) ($this->pointRenameInputs[$inputKey] ?? '');
        $targetNormalized = $this->normalizePointLabel($targetRaw);

        if ($targetNormalized === '') {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Informe a ref:',
                'timer'    => 2200,
            ]);

            return;
        }

        $this->findingRows = collect($this->findingRows)
            ->map(function ($row) use ($sourceNormalized, $targetNormalized) {
                if ($this->normalizePointLabel($row['point_label'] ?? '') === $sourceNormalized) {
                    $row['point_label'] = $targetNormalized;
                }

                return $row;
            })
            ->values()
            ->all();

        $this->selectedPointLabel  = $targetNormalized;
        $this->selectedPointFilter = '';
        $this->pointRenameInputs   = [];
    }

    public function cancelDuplicate(): void
    {
        $this->duplicateMode       = '';
        $this->duplicateReference  = '';
        $this->duplicatePointLabel = '';
    }

    public function confirmDuplicate(): void
    {
        $targetPointLabel = $this->normalizePointLabel($this->duplicatePointLabel);

        if ($targetPointLabel === '') {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Informe o nome da ref:',
                'timer'    => 2200,
            ]);

            return;
        }

        if ($this->duplicateMode === 'row') {
            if (!is_numeric($this->duplicateReference)) {
                return;
            }
            $this->duplicateFindingRow((int) $this->duplicateReference, $targetPointLabel);
        } elseif ($this->duplicateMode === 'subcategory') {
            if ($this->duplicateReference === '') {
                return;
            }
            $this->duplicateSubcategoryGroup($this->duplicateReference, $targetPointLabel);
        } elseif ($this->duplicateMode === 'point') {
            if ($this->duplicateReference === '') {
                return;
            }
            $this->duplicatePointGroup($this->duplicateReference, $targetPointLabel);
        } else {
            return;
        }

        $this->selectedPointLabel  = $targetPointLabel;
        $this->selectedPointFilter = '';
        $this->cancelDuplicate();
    }

    public function duplicateFindingRow(int $index, ?string $targetPointLabel = null): void
    {
        if (!isset($this->findingRows[$index])) {
            return;
        }

        $sourceRow = $this->findingRows[$index];
        $cloneRow  = [
            'point_label'    => $this->normalizePointLabel($targetPointLabel ?? ($sourceRow['point_label'] ?? '')),
            'subcategory_id' => (int) ($sourceRow['subcategory_id'] ?? 0),
            'item_id'        => empty($sourceRow['item_id']) ? null : (int) $sourceRow['item_id'],
            'item_name'      => $sourceRow['item_name'] ?? null,
            'origin'         => (string) ($sourceRow['origin'] ?? 'PROJETO'),
            'action_type'    => $sourceRow['action_type'] ?? null,
            'quantity'       => empty($sourceRow['quantity']) ? null : (int) $sourceRow['quantity'],
            'note'           => (string) ($sourceRow['note'] ?? ''),
            'is_conform'     => false,
        ];

        array_splice($this->findingRows, $index + 1, 0, [$cloneRow]);
        $this->findingRows = array_values($this->findingRows);
    }

    public function removeSubcategoryGroup(string $subcategoryKey): void
    {
        $this->findingRows = collect($this->findingRows)
            ->reject(function ($row) use ($subcategoryKey) {
                $pointLabel = $this->normalizePointLabel($row['point_label'] ?? '');

                return 'sub_' . md5($pointLabel . '|' . (int) ($row['subcategory_id'] ?? 0)) === $subcategoryKey;
            })
            ->values()
            ->all();
    }

    public function duplicateSubcategoryGroup(string $subcategoryKey, ?string $targetPointLabel = null): void
    {
        $rowsToDuplicate = collect($this->findingRows)
            ->filter(function ($row) use ($subcategoryKey) {
                $pointLabel = $this->normalizePointLabel($row['point_label'] ?? '');

                return 'sub_' . md5($pointLabel . '|' . (int) ($row['subcategory_id'] ?? 0)) === $subcategoryKey;
            })
            ->map(function ($row) use ($targetPointLabel) {
                return [
                    'point_label'    => $this->normalizePointLabel($targetPointLabel ?? ($row['point_label'] ?? '')),
                    'subcategory_id' => (int) ($row['subcategory_id'] ?? 0),
                    'item_id'        => empty($row['item_id']) ? null : (int) $row['item_id'],
                    'item_name'      => $row['item_name'] ?? null,
                    'origin'         => (string) ($row['origin'] ?? 'PROJETO'),
                    'action_type'    => $row['action_type'] ?? null,
                    'quantity'       => empty($row['quantity']) ? null : (int) $row['quantity'],
                    'note'           => (string) ($row['note'] ?? ''),
                    'is_conform'     => false,
                ];
            })
            ->values()
            ->all();

        if (empty($rowsToDuplicate)) {
            return;
        }

        $this->findingRows = array_values(array_merge($this->findingRows, $rowsToDuplicate));
    }

    public function duplicatePointGroup(string $sourcePointLabel, ?string $targetPointLabel = null): void
    {
        $sourceNormalized = $this->normalizePointLabel($sourcePointLabel);
        $targetNormalized = $this->normalizePointLabel($targetPointLabel ?? $sourcePointLabel);

        $rowsToDuplicate = collect($this->findingRows)
            ->filter(function ($row) use ($sourceNormalized) {
                return $this->normalizePointLabel($row['point_label'] ?? '') === $sourceNormalized;
            })
            ->map(function ($row) use ($targetNormalized) {
                return [
                    'point_label'    => $targetNormalized,
                    'subcategory_id' => (int) ($row['subcategory_id'] ?? 0),
                    'item_id'        => empty($row['item_id']) ? null : (int) $row['item_id'],
                    'item_name'      => $row['item_name'] ?? null,
                    'origin'         => (string) ($row['origin'] ?? 'PROJETO'),
                    'action_type'    => $row['action_type'] ?? null,
                    'quantity'       => empty($row['quantity']) ? null : (int) $row['quantity'],
                    'note'           => (string) ($row['note'] ?? ''),
                    'is_conform'     => false,
                ];
            })
            ->values()
            ->all();

        if (empty($rowsToDuplicate)) {
            return;
        }

        $this->findingRows = array_values(array_merge($this->findingRows, $rowsToDuplicate));
    }

    public function removeCategoryGroup(string $categoryKey): void
    {
        $subcategoriesById = $this->subcategories->keyBy('id');

        $this->findingRows = collect($this->findingRows)
            ->reject(function ($row) use ($categoryKey, $subcategoriesById) {
                $subcategory     = $subcategoriesById->get((int) ($row['subcategory_id'] ?? 0));
                $rowCategoryName = data_get($subcategory, 'Category.name', data_get($subcategory, 'category.name', 'sem-categoria'));
                $pointLabel      = $this->normalizePointLabel($row['point_label'] ?? '');
                $rowCategoryKey  = 'cat_' . md5((string) $pointLabel . '|' . (string) $rowCategoryName);

                return $rowCategoryKey === $categoryKey;
            })
            ->values()
            ->all();
    }

    public function approve(): void
    {
        $this->resolveCycle('APPROVED');
    }

    public function approveWithRemarks(): void
    {
        $this->resolveCycle('APPROVED_WITH_REMARKS');
    }

    public function reject(): void
    {
        if (!$this->selectedCycle || !$this->selectedProduction) {
            return;
        }

        // Evita bloquear a reprovação por erros antigos (ex.: requiresSapRelease).
        $this->resetValidation();

        $this->findingRows = $this->normalizeFindingRows($this->findingRows, true);

        $pendingRows = collect($this->findingRows)
            ->reject(fn ($row) => (bool) ($row['is_conform'] ?? false));

        if ($pendingRows->isEmpty()) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Nenhuma pendência para reprovar',
                'html'     => 'Todos os itens foram marcados como conformes. Para reprovar, deixe ao menos um item pendente.',
                'timer'    => 2800,
            ]);

            return;
        }

        $this->validate([
            'analystNote' => 'nullable|string|max:5000',
        ]);

        $subcategoriesById         = $this->subcategories->keyBy(fn ($subcategory) => (int) data_get($subcategory, 'id'));
        $validItemIdsBySubcategory = $subcategoriesById->map(function ($subcategory) {
            $items = data_get($subcategory, 'Items', data_get($subcategory, 'items', []));

            return collect($items)->pluck('id')->map(fn ($id) => (int) $id)->flip();
        });

        $pendingSubcategoryIds = $pendingRows
            ->pluck('subcategory_id')
            ->filter(fn ($id) => !empty($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $dbSubcategoryIds = ProjectReviewSubcategory::query()
            ->whereIn('id', $pendingSubcategoryIds->all())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $pendingItemIds = $pendingRows
            ->pluck('item_id')
            ->filter(fn ($id) => !empty($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $dbItemsById = ProjectReviewItem::query()
            ->whereIn('id', $pendingItemIds->all())
            ->get(['id', 'subcategory_id'])
            ->keyBy('id');

        $uniqueByPointLabel = $this->hasPointLabelColumn();
        $seen               = [];

        // Conformes também são gravados (e entram no índice único): o mesmo item não pode ser pendência e conforme na mesma ref.
        foreach ($this->findingRows as $index => $row) {
            if (!($row['is_conform'] ?? false) || empty($row['item_id']) || empty($row['subcategory_id'])) {
                continue;
            }

            $key = $this->findingKey($row, $uniqueByPointLabel);

            if (isset($seen[$key])) {
                $this->addError("findingRows.{$index}.item_id", 'Item duplicado entre os conformes desta análise.');
            }
            $seen[$key] = 'conform';
        }

        foreach ($pendingRows as $index => $row) {
            $rowIndex   = (int) $index;
            $pointLabel = $this->normalizePointLabel($row['point_label'] ?? '');

            if ($pointLabel === '') {
                $this->addError("findingRows.{$rowIndex}.point_label", 'Informe a ref: (agrupador).');
            }

            if (empty($row['subcategory_id'])) {
                $this->addError("findingRows.{$rowIndex}.subcategory_id", 'Subcategoria inválida.');

                continue;
            }

            $subcategoryId     = (int) $row['subcategory_id'];
            $subcategoryExists = $subcategoriesById->has($subcategoryId) || $dbSubcategoryIds->has($subcategoryId);

            if (!$subcategoryExists) {
                $this->addError("findingRows.{$rowIndex}.subcategory_id", 'Subcategoria não encontrada.');
            }

            if (!empty($row['item_id'])) {
                $itemId                        = (int) $row['item_id'];
                $allowedItems                  = $validItemIdsBySubcategory->get($subcategoryId);
                $itemIsAllowedByActiveTaxonomy = $allowedItems && $allowedItems->has($itemId);
                $dbItem                        = $dbItemsById->get($itemId);
                $itemIsValidByDatabase         = $dbItem && (int) $dbItem->subcategory_id === $subcategoryId;

                if (!$itemIsAllowedByActiveTaxonomy && !$itemIsValidByDatabase) {
                    $this->addError("findingRows.{$rowIndex}.item_id", 'Item não encontrado para a subcategoria selecionada.');
                }
            }

            if (!in_array((string) ($row['origin'] ?? ''), ['LEVANTAMENTO', 'PROJETO', 'AMBOS'], true)) {
                $this->addError("findingRows.{$rowIndex}.origin", 'Origem inválida.');
            }

            if (!empty($row['action_type']) && !in_array((string) $row['action_type'], ['FALTA', 'ADICIONAR', 'REMOVER', 'ALTERAR'], true)) {
                $this->addError("findingRows.{$rowIndex}.action_type", 'Movimento inválido.');
            }

            if (!is_null($row['quantity']) && ((int) $row['quantity'] < 1)) {
                $this->addError("findingRows.{$rowIndex}.quantity", 'Quantidade inválida.');
            }

            if (!empty($row['item_id']) && empty($row['action_type'])) {
                $this->addError("findingRows.{$rowIndex}.action_type", 'Selecione FALTA/ADICIONAR/REMOVER/ALTERAR antes de adicionar item.');
            }

            if (!empty($row['item_id']) && empty($row['quantity'])) {
                $this->addError("findingRows.{$rowIndex}.quantity", 'Informe a quantidade.');
            }

            $key = $this->findingKey($row, $uniqueByPointLabel);

            if (isset($seen[$key]) && !empty($row['item_id'])) {
                $this->addError(
                    "findingRows.{$rowIndex}.item_id",
                    match (true) {
                        $seen[$key] === 'conform' => 'O mesmo item está como pendência e como conforme nesta análise (mesma ação, origem e ref).',
                        $uniqueByPointLabel       => 'Item duplicado: mesma subcategoria, origem, ação e ref nesta análise.',
                        default                   => 'Item duplicado: mesma subcategoria, origem e ação nesta análise.',
                    }
                );
            }
            $seen[$key] = 'pending';
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            $firstError = (string) collect($this->getErrorBag()->all())->first();
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Não foi possível reprovar',
                'html'     => $firstError !== '' ? $firstError : 'Existem inconsistências na análise. Revise os itens e tente novamente.',
                'timer'    => 4200,
            ]);

            return;
        }

        DB::transaction(function () {
            // Grava tudo o que o analista apontou: as pendências e os itens conferidos como conformes (antes descartados na
            // reprovação, o que fazia a análise parecer menor do que foi). O desenhista e a governança leem só as pendências.
            $this->selectedCycle->AllFindings()->delete();

            $rowsToPersist = collect($this->normalizeFindingRows($this->findingRows, true))->values();

            foreach ($rowsToPersist as $row) {
                $payload = [
                    'subcategory_id' => (int) $row['subcategory_id'],
                    'item_id'        => empty($row['item_id']) ? null : (int) $row['item_id'],
                    'origin'         => (string) $row['origin'],
                    'action_type'    => $row['action_type'] ?? null,
                    'quantity'       => empty($row['quantity']) ? null : (int) $row['quantity'],
                    'note'           => trim((string) ($row['note'] ?? '')) ?: null,
                    'is_conform'     => (bool) ($row['is_conform'] ?? false),
                ];

                if ($this->hasPointLabelColumn()) {
                    $payload['point_label'] = $this->normalizePointLabel($row['point_label'] ?? '');
                }

                $this->selectedCycle->AllFindings()->create($payload);
            }

            $this->selectedCycle->update([
                'decision'     => 'REJECTED',
                'decided_by'   => auth()->id(),
                'decided_at'   => now(),
                'analyst_note' => trim($this->analystNote) ?: null,
            ]);

            $this->selectedProduction->update([
                'status' => Production::STATUS_REJECTED_PROJECT_REVIEW,
            ]);

            Notetimeline::create([
                'note_id'       => $this->selectedProduction->note_id,
                'service_id'    => $this->selectedProduction->service_id,
                'production_id' => $this->selectedProduction->id,
                'user_id'       => auth()->id(),
                'info'          => 'Projeto reprovado na Análise de Projeto.',
                'status'        => Production::STATUS_REJECTED_PROJECT_REVIEW,
            ]);

            if ($this->selectedProduction->User) {
                $this->selectedProduction->User->notify(new SystemNotification(new UserNotificationData(
                    title: 'Projeto Reprovado na Análise',
                    message: 'A nota <strong>' . $this->selectedProduction->Note->note . '</strong> foi reprovada. Clique para abrir a conversa da análise.',
                    link: $this->buildProjectReviewLinkForRecipient($this->selectedProduction->User, $this->selectedProduction),
                    status: 4,
                )));
            }

            $this->clearDraft();
        });

        $this->closeModalSuccess('Projeto reprovado com sucesso.');
    }

    public function addReply(): void
    {
        if (!$this->selectedProduction || !$this->selectedCycle) {
            return;
        }

        $message = trim($this->newReply);

        if ($message === '') {
            return;
        }

        ProjectReviewMessage::create([
            'production_id' => $this->selectedProduction->id,
            'cycle_id'      => $this->selectedCycle->id,
            'user_id'       => auth()->id(),
            'message'       => $message,
        ]);

        if ($this->selectedProduction->User && $this->selectedProduction->User->id !== auth()->id()) {
            $this->selectedProduction->User->notify(new SystemNotification(new UserNotificationData(
                title: 'Novo comentário na Análise de Projeto',
                message: 'O analista comentou na nota <strong>' . ($this->selectedProduction->Note->note ?? '-') . '</strong>. Clique para abrir o chat.',
                link: $this->buildProjectReviewLinkForRecipient($this->selectedProduction->User, $this->selectedProduction),
                status: 2,
            )));
        }

        $this->newReply = '';
    }

    private function resolveCycle(string $decision): void
    {
        if (!$this->selectedCycle || !$this->selectedProduction) {
            return;
        }

        $this->resetValidation();

        $rules = [
            'analystNote' => 'nullable|string|max:5000',
        ];

        if ($decision === 'APPROVED_WITH_REMARKS') {
            $rules['analystNote'] = 'required|string|min:5|max:5000';
        }

        if (in_array($decision, ['APPROVED', 'APPROVED_WITH_REMARKS'], true)) {
            $rules['requiresSapRelease'] = 'required|in:SIM,NAO';
        }

        $this->validate($rules);
        $requiresSapRelease = $this->requiresSapRelease === 'SIM';

        DB::transaction(function () use ($decision, $requiresSapRelease) {
            $this->selectedCycle->update([
                'decision'     => $decision,
                'decided_by'   => auth()->id(),
                'decided_at'   => now(),
                'analyst_note' => trim($this->analystNote) ?: null,
            ]);

            $productionUpdate = [
                'status' => $requiresSapRelease ? Production::STATUS_RELEASED_TO_FINISH : 5,
            ];

            if (!$requiresSapRelease) {
                $productionUpdate['completed']    = true;
                $productionUpdate['completed_at'] = $this->selectedProduction->completed_at ?? now();
            }

            $this->selectedProduction->update($productionUpdate);

            Notetimeline::create([
                'note_id'       => $this->selectedProduction->note_id,
                'service_id'    => $this->selectedProduction->service_id,
                'production_id' => $this->selectedProduction->id,
                'user_id'       => auth()->id(),
                'info'          => $requiresSapRelease
                    ? 'Projeto aprovado na Análise de Projeto e liberado para finalização no SAP.'
                    : ($decision === 'APPROVED_WITH_REMARKS'
                        ? 'Projeto aprovado com ressalvas na Análise de Projeto.'
                        : 'Projeto aprovado na Análise de Projeto.'),
                'status' => $requiresSapRelease ? Production::STATUS_RELEASED_TO_FINISH : 5,
            ]);

            if ($this->selectedProduction->User) {
                $this->selectedProduction->User->notify(new SystemNotification(new UserNotificationData(
                    title: $requiresSapRelease ? 'Projeto Liberado para Finalização no SAP' : 'Projeto Aprovado na Análise',
                    message: $requiresSapRelease
                        ? 'A nota <strong>' . $this->selectedProduction->Note->note . '</strong> foi liberada para finalização no SAP.'
                        : 'A nota <strong>' . $this->selectedProduction->Note->note . '</strong> foi aprovada na análise de projeto.',
                    link: $this->buildProjectReviewLinkForRecipient($this->selectedProduction->User, $this->selectedProduction),
                    status: 1,
                )));
            }

            $this->clearDraft();
        });

        $this->closeModalSuccess(
            $requiresSapRelease
                ? 'Projeto liberado para finalização no SAP com sucesso.'
                : 'Projeto aprovado com sucesso.'
        );
    }

    /**
     * Conclui a análise sem aprovar nem reprovar: a produção segue como finalizada (sem liberação no SAP),
     * igual ao fim do fluxo normal da atividade.
     */
    public function finalizeReview(): void
    {
        $this->confirmingFinalize = false;

        if (!$this->selectedCycle || !$this->selectedProduction) {
            return;
        }

        $this->resetValidation();
        $this->validate(['analystNote' => 'nullable|string|max:5000']);

        $finalized = app(ProjectReviewDecisions::class)->finalize(
            $this->selectedProduction->id,
            $this->selectedCycle->id,
            trim($this->analystNote) ?: null
        );

        if (!$finalized) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Esta análise não está mais pendente',
                'html'     => 'Ela já foi decidida ou saiu da fila. Atualize a lista.',
                'timer'    => 3500,
            ]);

            return;
        }

        $this->closeModalSuccess('Análise finalizada com sucesso.');
    }

    private function closeModalSuccess(string $message): void
    {
        $this->emitTo('project-review.queue', 'refresh_list');
        $this->dispatchBrowserEvent('hideModal');
        $this->dispatchBrowserEvent('swal', [
            'position' => 'center',
            'icon'     => 'success',
            'title'    => $message,
            'timer'    => 2500,
        ]);

        $this->resetReviewForm();
    }

    private function resetReviewForm(): void
    {
        $this->selectedProduction     = null;
        $this->selectedCycle          = null;
        $this->analystNote            = '';
        $this->requiresSapRelease     = '';
        $this->findingRows            = [];
        $this->newReply               = '';
        $this->selectedCategoryId     = null;
        $this->selectedSubcategoryId  = null;
        $this->selectedPointLabel     = 'P1';
        $this->selectedPointFilter    = '';
        $this->pointRenameInputs      = [];
        $this->duplicateMode          = '';
        $this->duplicateReference     = '';
        $this->duplicatePointLabel    = '';
        $this->selectedOrigin         = 'PROJETO';
        $this->selectedActionType     = 'FALTA';
        $this->collapsedGroups        = [];
        $this->collapsedCategories    = [];
        $this->collapsedSubcategories = [];
        $this->draftSavedAt           = null;
        $this->confirmingFinalize     = false;
        $this->resetValidation();
    }

    public function downloadProductionFile(int $fileId)
    {
        if (!$this->selectedProduction) {
            return null;
        }

        $file = File::query()
            ->where('id', $fileId)
            ->where('note_id', $this->selectedProduction->note_id)
            ->first();

        if (!$file) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Arquivo não encontrado',
                'html'     => 'O arquivo selecionado não está disponível para esta nota.',
                'timer'    => 2600,
            ]);

            return null;
        }

        $storage = app(FileStorageService::class);

        if (!$storage->exists($file)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'warning',
                'title'    => 'Arquivo indisponível',
                'html'     => 'Não foi possível localizar o arquivo no storage. Atualize a lista e tente novamente.',
                'timer'    => 3200,
            ]);

            return null;
        }

        $downloadName = $file->original_name ?: ($file->file_name . ($file->ext ? '.' . $file->ext : ''));

        try {
            return $storage->download($file, $downloadName);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'error',
                'title'    => 'Erro ao baixar arquivo',
                'html'     => 'O arquivo não pôde ser lido no storage.',
                'timer'    => 3200,
            ]);

            return null;
        }
    }

    public function downloadFile(int $fileId)
    {
        return $this->downloadProductionFile($fileId);
    }

    private function restoreDraft(): void
    {
        if (!$this->selectedProduction || !$this->selectedCycle || !auth()->id()) {
            return;
        }

        $draft = ProjectReviewDraft::query()
            ->where('production_id', $this->selectedProduction->id)
            ->where('cycle_id', $this->selectedCycle->id)
            ->where('user_id', auth()->id())
            ->first();

        if (!$draft) {
            // Fallback: quando o ciclo mudou, reaproveita o rascunho mais recente da produção do mesmo usuário.
            $draft = ProjectReviewDraft::query()
                ->where('production_id', $this->selectedProduction->id)
                ->where('user_id', auth()->id())
                ->latest('updated_at')
                ->first();
        }

        if (!$draft) {
            return;
        }

        $payload = (array) ($draft->payload ?? []);

        $this->findingRows = $this->normalizeFindingRows(
            is_array($payload['findingRows'] ?? null) ? $payload['findingRows'] : $this->findingRows,
            true
        );
        $this->analystNote            = (string) ($payload['analystNote'] ?? $this->analystNote);
        $this->collapsedGroups        = is_array($payload['collapsedGroups'] ?? null) ? $payload['collapsedGroups'] : $this->collapsedGroups;
        $this->collapsedCategories    = is_array($payload['collapsedCategories'] ?? null) ? $payload['collapsedCategories'] : $this->collapsedCategories;
        $this->collapsedSubcategories = is_array($payload['collapsedSubcategories'] ?? null) ? $payload['collapsedSubcategories'] : $this->collapsedSubcategories;
        $this->selectedCategoryId     = isset($payload['selectedCategoryId']) ? (int) $payload['selectedCategoryId'] : $this->selectedCategoryId;
        $this->selectedSubcategoryId  = isset($payload['selectedSubcategoryId']) ? (int) $payload['selectedSubcategoryId'] : $this->selectedSubcategoryId;
        $this->selectedPointLabel     = $this->normalizePointLabel((string) ($payload['selectedPointLabel'] ?? $this->selectedPointLabel));
        $this->selectedPointFilter    = $this->normalizePointFilter((string) ($payload['selectedPointFilter'] ?? $this->selectedPointFilter));

        if (
            $this->selectedPointFilter === 'SEM PONTO'
            && !collect($this->findingRows)->contains(fn ($row) => $this->normalizePointLabel($row['point_label'] ?? '') === 'SEM PONTO')
        ) {
            $this->selectedPointFilter = '';
        }
        $this->selectedOrigin     = (string) ($payload['selectedOrigin'] ?? $this->selectedOrigin);
        $this->selectedActionType = (string) ($payload['selectedActionType'] ?? $this->selectedActionType);
        $this->draftSavedAt       = optional($draft->updated_at)->format('d/m/Y H:i:s');
    }

    private function persistDraft(): bool
    {
        if (!$this->selectedProduction || !$this->selectedCycle || !auth()->id()) {
            return false;
        }

        if ($this->selectedCycle->decision !== 'PENDING') {
            return false;
        }

        $payload = [
            'findingRows'            => $this->normalizeFindingRows($this->findingRows, true),
            'analystNote'            => $this->analystNote,
            'collapsedGroups'        => $this->collapsedGroups,
            'collapsedCategories'    => $this->collapsedCategories,
            'collapsedSubcategories' => $this->collapsedSubcategories,
            'selectedCategoryId'     => $this->selectedCategoryId,
            'selectedSubcategoryId'  => $this->selectedSubcategoryId,
            'selectedPointLabel'     => $this->normalizePointLabel($this->selectedPointLabel),
            'selectedPointFilter'    => $this->normalizePointFilter($this->selectedPointFilter),
            'selectedOrigin'         => $this->selectedOrigin,
            'selectedActionType'     => $this->selectedActionType,
        ];

        ProjectReviewDraft::query()->updateOrCreate(
            [
                'production_id' => $this->selectedProduction->id,
                'cycle_id'      => $this->selectedCycle->id,
                'user_id'       => auth()->id(),
            ],
            [
                'payload' => $payload,
            ]
        );

        $this->draftSavedAt = now()->format('d/m/Y H:i:s');

        return true;
    }

    private function clearDraft(): void
    {
        if (!$this->selectedProduction || !$this->selectedCycle || !auth()->id()) {
            return;
        }

        ProjectReviewDraft::query()
            ->where('production_id', $this->selectedProduction->id)
            ->where('cycle_id', $this->selectedCycle->id)
            ->where('user_id', auth()->id())
            ->delete();
    }

    /** Linha editável a partir de um apontamento gravado (a marca de conforme vem do banco). */
    private function findingRowFromModel($finding): array
    {
        return [
            'point_label'    => $this->normalizePointLabel($finding->point_label ?? ''),
            'subcategory_id' => (int) $finding->subcategory_id,
            'item_id'        => $finding->item_id ? (int) $finding->item_id : null,
            'item_name'      => optional($finding->Item)->name,
            'origin'         => (string) ($finding->origin ?: 'PROJETO'),
            'action_type'    => $finding->action_type,
            'quantity'       => $finding->quantity,
            'note'           => $finding->note,
            'is_conform'     => (bool) ($finding->is_conform ?? false),
        ];
    }

    /** Chave do índice único dos apontamentos (subcategoria, item, origem, ação e, com ref habilitada, a ref). */
    private function findingKey(array $row, bool $withPointLabel): string
    {
        $key = (string) $row['subcategory_id']
            . ':' . (string) ($row['item_id'] ?? 'null')
            . ':' . (string) ($row['origin'] ?? 'PROJETO')
            . ':' . (string) ($row['action_type'] ?? '');

        return $withPointLabel ? $key . ':' . $this->normalizePointLabel($row['point_label'] ?? '') : $key;
    }

    private function normalizeFindingRows(array $rows, bool $dropRowsWithoutSubcategory = false): array
    {
        return collect($rows)
            ->filter(fn ($row) => is_array($row))
            ->map(function (array $row) {
                $row['point_label']    = $this->normalizePointLabel($row['point_label'] ?? '');
                $row['subcategory_id'] = empty($row['subcategory_id']) ? null : (int) $row['subcategory_id'];
                $row['item_id']        = empty($row['item_id']) ? null : (int) $row['item_id'];
                $row['item_name']      = $row['item_name'] ?? null;
                $row['origin']         = in_array((string) ($row['origin'] ?? ''), ['LEVANTAMENTO', 'PROJETO', 'AMBOS'], true)
                    ? (string) $row['origin']
                    : 'PROJETO';
                $row['action_type'] = empty($row['action_type']) ? null : (string) $row['action_type'];
                $row['quantity']    = empty($row['quantity']) ? null : (int) $row['quantity'];
                $row['note']        = (string) ($row['note'] ?? '');
                $row['is_conform']  = (bool) ($row['is_conform'] ?? false);

                return $row;
            })
            ->when($dropRowsWithoutSubcategory, function ($rows) {
                return $rows->filter(fn ($row) => !empty($row['subcategory_id']));
            })
            ->values()
            ->all();
    }

    private function normalizePointLabel(?string $value): string
    {
        $label = trim((string) $value);

        if ($label === '') {
            return 'SEM PONTO';
        }

        return mb_substr(mb_strtoupper($label, 'UTF-8'), 0, 120);
    }

    private function normalizePointFilter(?string $value): string
    {
        $filter = trim((string) $value);

        if ($filter === '') {
            return '';
        }

        return $this->normalizePointLabel($filter);
    }

    private function hasPointLabelColumn(): bool
    {
        static $hasColumn = null;

        if (!is_null($hasColumn)) {
            return $hasColumn;
        }

        try {
            $hasColumn = Schema::hasTable('project_review_findings')
                && Schema::hasColumn('project_review_findings', 'point_label');
        } catch (\Throwable $e) {
            report($e);
            $hasColumn = false;
        }

        return $hasColumn;
    }

    private function buildProjectReviewLinkForRecipient(User $recipient, Production $production): string
    {
        return app(ProjectReviewDecisions::class)->recipientLink($recipient, $production);
    }

    public function render()
    {
        return view('livewire.project-review.review-modal', [
            'categories'             => $this->categories,
            'subcategories'          => $this->subcategories,
            'availableSubcategories' => $this->availableSubcategories,
            'availableItems'         => $this->availableItems,
            'findingsTree'           => $this->findingsTree,
        ]);
    }
}
