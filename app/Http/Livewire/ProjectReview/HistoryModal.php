<?php

namespace App\Http\Livewire\ProjectReview;

use App\Models\{File, Notetimeline, Production, ProjectReviewCategory, ProjectReviewCycle, ProjectReviewFinding, ProjectReviewMessage, ProjectReviewSubcategory};
use App\Services\Files\FileStorageService;
use App\Services\ProjectReview\{ProjectReviewDecisions, ProjectReviewFindingsTree, ProjectReviewHistoryQuery, ProjectReviewOrdersSummary, ProjectReviewScope};
use App\Support\Errors\{ErrorCode, UnexpectedError};
use Illuminate\Support\Facades\{DB, Schema};
use Livewire\Component;

/**
 * Detalhe de uma análise do Histórico (modal em tela cheia, padrão `ops-modal`, estilo em resources/sass/ops/_project-review.scss).
 * Rodadas com laudo e decisão, ordens e valores, arquivos, conversa e os apontamentos da rodada escolhida.
 * Rodada ainda não aprovada pode ter os apontamentos corrigidos (fica registrado na timeline); "Retornar para análise" confirma no rodapé.
 *
 * O estado guarda só ids: produção, rodadas, apontamentos, arquivos e mensagens são lidos por requisição (nada de model inteiro
 * serializado e recarregado com todas as relações a cada clique).
 */
class HistoryModal extends Component
{
    public ?int $productionId = null;

    public ?int $cycleId = null;

    public string $refFilter = '';

    public bool $editing = false;

    public array $editRows = [];

    public ?int $selectedCategoryId = null;

    public ?int $selectedSubcategoryId = null;

    public string $selectedPointLabel = 'P1';

    public string $selectedOrigin = 'PROJETO';

    public string $selectedActionType = 'FALTA';

    public string $newReply = '';

    public bool $confirmingReopen = false;

    protected $listeners = ['openHistory' => 'open'];

    public function open(int $productionId): void
    {
        $this->reset(['refFilter', 'editing', 'editRows', 'newReply', 'confirmingReopen', 'selectedCategoryId', 'selectedSubcategoryId']);
        $this->resetValidation();
        $this->productionId = $productionId;

        if (!$this->production) {
            $this->productionId = null;
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => 'Análise não encontrada', 'timer' => 2600]);

            return;
        }

        $cycles        = $this->cycles;
        $this->cycleId = ($cycles->firstWhere('decision', 'PENDING') ?: $cycles->firstWhere('decision', 'REJECTED') ?: $cycles->first())?->id;

        $this->dispatchBrowserEvent('showModal', ['id' => 'historyProjectReviewModal']);
    }

    public function selectCycle(int $cycleId): void
    {
        if ($this->cycles->contains('id', $cycleId)) {
            $this->cycleId = $cycleId;
            $this->reset(['refFilter', 'editing', 'editRows']);
        }
    }

    // ── Dados (lidos por requisição) ──────────────────────────────────────────

    public function getProductionProperty(): ?Production
    {
        if (!$this->productionId) {
            return null;
        }

        $scope = ProjectReviewScope::companyIds(auth()->user());

        return Production::query()
            ->with(['Note:id,note,type_note,nstats', 'User:id,name', 'Company:id,name', 'Service', 'Analise'])
            ->when($scope !== null, fn ($q) => $q->whereIn('company_id', $scope ?: [0]))
            ->find($this->productionId);
    }

    public function getCyclesProperty()
    {
        if (!$this->productionId) {
            return collect();
        }

        return ProjectReviewCycle::query()
            ->with(['Orders', 'DecidedBy:id,name'])
            ->where('production_id', $this->productionId)
            ->orderByDesc('round_number')
            ->orderByDesc('id')
            ->get();
    }

    public function getCycleProperty(): ?ProjectReviewCycle
    {
        return $this->cycles->firstWhere('id', $this->cycleId);
    }

    public function getFindingsProperty()
    {
        if (!$this->cycleId) {
            return collect();
        }

        return ProjectReviewFinding::query()
            ->with(['Subcategory:id,name,category_id', 'Subcategory.Category:id,name', 'Item:id,name'])
            ->where('cycle_id', $this->cycleId)
            ->orderBy('id')
            ->get();
    }

    public function getProjectFilesProperty()
    {
        $production = $this->production;

        return $production
            ? File::query()->with('Service:uuid,service')->where('note_id', $production->note_id)->orderByDesc('created_at')->orderByDesc('id')->get()
            : collect();
    }

    public function getReviewMessagesProperty()
    {
        return $this->productionId
            ? ProjectReviewMessage::query()->with('User:id,name')->where('production_id', $this->productionId)->orderBy('created_at')->orderBy('id')->get()
            : collect();
    }

    public function getCanEditProperty(): bool
    {
        return $this->cycle
            && !in_array((string) $this->cycle->decision, ['APPROVED', 'APPROVED_WITH_REMARKS', 'FINALIZED'], true)
            && (bool) auth()->user()?->can('analyst');
    }

    /** Conversa segue aberta enquanto a produção não está concluída (status 5). */
    public function getCanReplyProperty(): bool
    {
        return $this->production && (bool) auth()->user()?->can('analyst') && (int) $this->production->status !== 5;
    }

    public function getCategoriesProperty()
    {
        return $this->editing ? ProjectReviewCategory::query()->where('active', true)->orderBy('name')->get(['id', 'name']) : collect();
    }

    public function getAvailableSubcategoriesProperty()
    {
        return $this->editing && $this->selectedCategoryId
            ? ProjectReviewSubcategory::query()->where('active', true)->where('category_id', $this->selectedCategoryId)->orderBy('name')->get(['id', 'name', 'category_id'])
            : collect();
    }

    public function getAvailableItemsProperty()
    {
        if (!$this->editing || !$this->selectedSubcategoryId) {
            return collect();
        }

        return \App\Models\ProjectReviewItem::query()
            ->where('subcategory_id', $this->selectedSubcategoryId)
            ->where('active', true)
            ->orderBy('name')
            ->get(['id', 'name', 'subcategory_id']);
    }

    // ── Conversa, arquivos ────────────────────────────────────────────────────

    public function addReply(): void
    {
        $message = trim($this->newReply);

        if (!$this->canReply || !$this->cycleId || $message === '') {
            return;
        }

        ProjectReviewMessage::create([
            'production_id' => $this->productionId,
            'cycle_id'      => $this->cycleId,
            'user_id'       => auth()->id(),
            'message'       => $message,
        ]);

        $this->newReply = '';
    }

    public function downloadFile(int $fileId)
    {
        $production = $this->production;
        $file       = $production ? File::query()->whereKey($fileId)->where('note_id', $production->note_id)->first() : null;
        $storage    = app(FileStorageService::class);

        if (!$file || !$storage->exists($file)) {
            $this->dispatchBrowserEvent('swal', [
                'position' => 'center', 'icon' => 'warning', 'title' => 'Arquivo indisponível',
                'html'     => 'O arquivo não está disponível para esta nota. Atualize e tente novamente.', 'timer' => 3000,
            ]);

            return null;
        }

        try {
            return $storage->download($file);
        } catch (\Throwable $e) {
            $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'error', 'title' => 'Erro ao baixar arquivo' . UnexpectedError::suffix($e, ErrorCode::GeneralUnexpected, ['component' => static::class]), 'timer' => 3000]);

            return null;
        }
    }

    // ── Correção dos apontamentos de uma rodada não aprovada ─────────────────

    public function startEdit(): void
    {
        if (!$this->canEdit) {
            return;
        }

        // A correção é das pendências; os itens conferidos como conformes ficam gravados como estão.
        $this->editRows = $this->findings->reject(fn ($f) => (bool) $f->is_conform)->map(fn ($f) => [
            'point_label'      => ProjectReviewFindingsTree::ref($f->point_label),
            'subcategory_id'   => (int) $f->subcategory_id,
            'subcategory_name' => (string) ($f->Subcategory->name ?? 'Sem subcategoria'),
            'item_id'          => $f->item_id ? (int) $f->item_id : null,
            'item_name'        => (string) ($f->Item->name ?? ''),
            'origin'           => (string) ($f->origin ?: 'PROJETO'),
            'action_type'      => (string) ($f->action_type ?: 'FALTA'),
            'quantity'         => $f->quantity === null ? null : (int) $f->quantity,
            'note'             => (string) ($f->note ?? ''),
        ])->values()->all();

        $this->selectedPointLabel = $this->editRows[0]['point_label'] ?? 'P1';
        $this->editing            = true;
    }

    public function cancelEdit(): void
    {
        $this->reset(['editing', 'editRows', 'selectedCategoryId', 'selectedSubcategoryId', 'selectedPointLabel', 'selectedOrigin', 'selectedActionType']);
        $this->resetValidation();
    }

    public function updatedSelectedCategoryId(): void
    {
        $this->selectedSubcategoryId = null;
    }

    public function addEmptySubcategory(): void
    {
        $subcategory = $this->editing && $this->canEdit ? ProjectReviewSubcategory::find($this->selectedSubcategoryId) : null;

        if (!$subcategory) {
            return;
        }

        $this->editRows[] = $this->newRow($subcategory->id, $subcategory->name, null, '', null);
    }

    public function addItem(int $itemId): void
    {
        $item = $this->editing && $this->canEdit ? $this->availableItems->firstWhere('id', $itemId) : null;

        if (!$item) {
            return;
        }

        $ref    = ProjectReviewFindingsTree::ref($this->selectedPointLabel);
        $exists = collect($this->editRows)->contains(fn ($row) => (int) $row['subcategory_id'] === (int) $this->selectedSubcategoryId
            && (int) ($row['item_id'] ?? 0) === $itemId
            && $row['origin'] === $this->selectedOrigin
            && $row['action_type'] === $this->selectedActionType
            && ProjectReviewFindingsTree::ref($row['point_label']) === $ref);

        if (!$exists) {
            $subName          = (string) (ProjectReviewSubcategory::whereKey($this->selectedSubcategoryId)->value('name') ?? 'Sem subcategoria');
            $this->editRows[] = $this->newRow((int) $this->selectedSubcategoryId, $subName, $itemId, (string) $item->name, 1);
        }
    }

    public function removeRow(int $index): void
    {
        unset($this->editRows[$index]);
        $this->editRows = array_values($this->editRows);
    }

    private function newRow(int $subcategoryId, string $subcategoryName, ?int $itemId, string $itemName, ?int $quantity): array
    {
        return [
            'point_label'      => ProjectReviewFindingsTree::ref($this->selectedPointLabel),
            'subcategory_id'   => $subcategoryId,
            'subcategory_name' => $subcategoryName,
            'item_id'          => $itemId,
            'item_name'        => $itemName,
            'origin'           => $this->selectedOrigin,
            'action_type'      => $this->selectedActionType,
            'quantity'         => $quantity,
            'note'             => '',
        ];
    }

    public function saveEdit(): void
    {
        $production = $this->production;

        if (!$production || !$this->canEdit) {
            return;
        }

        $rows = collect($this->editRows)->map(fn ($row) => [
            'point_label'    => ProjectReviewFindingsTree::ref($row['point_label'] ?? ''),
            'subcategory_id' => (int) ($row['subcategory_id'] ?? 0),
            'item_id'        => empty($row['item_id']) ? null : (int) $row['item_id'],
            'origin'         => (string) ($row['origin'] ?? 'PROJETO'),
            'action_type'    => (string) ($row['action_type'] ?? 'FALTA'),
            'quantity'       => empty($row['quantity']) ? null : (int) $row['quantity'],
            'note'           => trim((string) ($row['note'] ?? '')) ?: null,
        ])->values();

        if ($rows->isEmpty()) {
            $this->warn('Sem apontamentos', 'Adicione ao menos um apontamento para salvar.');

            return;
        }

        foreach ($rows as $i => $row) {
            if ($row['subcategory_id'] <= 0) {
                $this->addError("editRows.{$i}.subcategory_id", 'Subcategoria inválida.');
            }

            if (!array_key_exists($row['origin'], ReviewModal::ORIGINS)) {
                $this->addError("editRows.{$i}.origin", 'Origem inválida.');
            }

            if (!array_key_exists($row['action_type'], ReviewModal::ACTIONS)) {
                $this->addError("editRows.{$i}.action_type", 'Movimento inválido.');
            }

            if ($row['quantity'] !== null && $row['quantity'] < 1) {
                $this->addError("editRows.{$i}.quantity", 'Quantidade inválida.');
            }
        }

        // O índice único vale também para os conformes gravados: o mesmo item não pode voltar como pendência na mesma ref.
        $withRef     = $this->hasPointLabelColumn();
        $key         = fn ($row) => implode(':', [$row['subcategory_id'], $row['item_id'] ?? 'null', $row['origin'], $row['action_type'], $withRef ? ProjectReviewFindingsTree::ref($row['point_label'] ?? '') : '']);
        $conformKeys = $this->findings->filter(fn ($f) => (bool) $f->is_conform && $f->item_id)->map(fn ($f) => $key([
            'subcategory_id' => (int) $f->subcategory_id, 'item_id' => (int) $f->item_id, 'origin' => (string) ($f->origin ?: 'PROJETO'),
            'action_type'    => (string) $f->action_type, 'point_label' => $f->point_label,
        ]))->flip();

        foreach ($rows as $i => $row) {
            if ($row['item_id'] && $conformKeys->has($key($row))) {
                $this->addError("editRows.{$i}.item_id", 'Este item já está gravado como conforme nesta rodada (mesma ação, origem e ref).');
            }
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            $this->warn('Não foi possível salvar', (string) collect($this->getErrorBag()->all())->first());

            return;
        }

        try {
            DB::transaction(function () use ($rows, $production, $withRef) {
                $cycle = ProjectReviewCycle::query()->whereKey($this->cycleId)->lockForUpdate()->first();

                if (!$cycle) {
                    throw new \RuntimeException('Rodada não encontrada para edição.');
                }

                if (in_array((string) $cycle->decision, ['APPROVED', 'APPROVED_WITH_REMARKS', 'FINALIZED'], true)) {
                    throw new \RuntimeException('A rodada aprovada não pode ser alterada.');
                }

                // Só as pendências são substituídas; os conformes gravados na decisão permanecem.
                $cycle->Findings()->delete();

                foreach ($rows as $row) {
                    $payload = collect($row)->except($withRef ? [] : ['point_label'])->all();
                    $cycle->Findings()->create($payload);
                }

                $movements = $rows->pluck('action_type')->filter()->unique()->implode(', ');

                Notetimeline::create([
                    'note_id'       => $production->note_id,
                    'service_id'    => $production->service_id,
                    'production_id' => $production->id,
                    'user_id'       => auth()->id(),
                    'info'          => 'Estrutura da Análise de Projeto alterada na rodada ' . $cycle->round_number . '. Movimentos: ' . ($movements !== '' ? $movements : 'SEM MOVIMENTO'),
                    'status'        => $production->status,
                ]);
            });
        } catch (\Throwable $e) {
            $this->warn('Não foi possível salvar', UnexpectedError::message($e, ErrorCode::GeneralUnexpected, ['component' => static::class]));

            return;
        }

        $this->cancelEdit();
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Apontamentos atualizados.', 'timer' => 2200]);
    }

    // ── Retornar para análise ─────────────────────────────────────────────────

    public function askReopen(): void
    {
        $this->confirmingReopen = true;
    }

    public function cancelReopen(): void
    {
        $this->confirmingReopen = false;
    }

    public function confirmReopen(): void
    {
        $this->confirmingReopen = false;

        if (!$this->productionId || !auth()->user()?->can('analyst')) {
            return;
        }

        try {
            app(ProjectReviewDecisions::class)->reopen($this->productionId, ProjectReviewScope::companyIds(auth()->user()));
        } catch (\Throwable $e) {
            $this->warn('Não foi possível retornar para a análise', UnexpectedError::message($e, ErrorCode::GeneralUnexpected, ['component' => static::class]));

            return;
        }

        $this->productionId = null;
        $this->cycleId      = null;
        $this->emitTo('project-review.history', 'refresh_history');
        $this->dispatchBrowserEvent('hideModal');
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'success', 'title' => 'Retornado para a fila de análise com sucesso.', 'timer' => 2500]);
    }

    private function warn(string $title, string $html = ''): void
    {
        $this->dispatchBrowserEvent('swal', ['position' => 'center', 'icon' => 'warning', 'title' => $title, 'html' => $html ?: null, 'timer' => 3500]);
    }

    private function hasPointLabelColumn(): bool
    {
        static $has = null;

        return $has ??= Schema::hasColumn('project_review_findings', 'point_label');
    }

    public function render()
    {
        $production = $this->production;
        $cycle      = $this->cycle;
        $findings   = $production && $cycle ? $this->findings : collect();

        return view('livewire.project-review.history-modal', [
            'production' => $production,
            'cycle'      => $cycle,
            'cycles'     => $production ? $this->cycles : collect(),
            'orders'     => $production && $cycle ? ProjectReviewOrdersSummary::build($this->cycles, $cycle) : null,
            'refs'       => ProjectReviewFindingsTree::refs($findings),
            'tree'       => ProjectReviewFindingsTree::build($findings, $this->refFilter),
            'decisionOf' => fn (?string $d) => ProjectReviewHistoryQuery::decision($d),
        ]);
    }
}
