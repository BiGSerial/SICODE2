<?php

namespace App\Http\Livewire\Dispatchs\Payment\Concerns;

use App\Http\Livewire\Concerns\WithNoteListFilters;
use App\Models\Note;
use App\Services\Payment\BlockEvaluator;
use App\Support\Ops\{RowState, SapPending};
use App\Support\SicodeRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Peças compartilhadas pelas listas de pagamento do despacho (`Main` e `PartnerMain`) no padrão de listas operacionais
 * (docs/PADRAO_LISTAS_OPERACIONAIS.md): a avaliação de bloqueio por linha em memo e o índice de situação de TODAS as linhas do recorte,
 * de onde saem o contador e o atalho "SAP pendente" e o atalho "Não atribuídos" (as mesmas linhas que a tela pinta).
 * Usa `rowSelectionKey()`, `baseQuery()`, `loadPaymentRows()` e as propriedades públicas do componente que a inclui.
 */
trait HasPaymentListFilters
{
    use WithNoteListFilters;

    /** @var array<string, array> Memo de `rowDispatchState()` (zerado a cada render). */
    private array $dispatchStateMemo = [];

    public function needBlock(Note $note): array
    {
        return $this->rowDispatchState($note)['eval'];
    }

    /**
     * Avaliação de bloqueio + pilha da empresa de uma linha, feita UMA vez por requisição.
     * A tela, o "selecionar todos" e a verificação do mestre liam isso 3x por linha (várias queries cada).
     *
     * @return array{eval: array, stack: ?\App\Models\Production, canDispatch: bool}
     */
    public function rowDispatchState(Note $note): array
    {
        $key = $this->rowSelectionKey($note);

        return $this->dispatchStateMemo[$key] ??= (function () use ($note) {
            $eval  = app(BlockEvaluator::class)->evaluate($note, $this->service);
            $stack = SicodeRules::openCompanyStackProductionFor($note, Auth()->User(), $this->service->uuid);

            return [
                'eval'        => $eval,
                'stack'       => $stack,
                'canDispatch' => !$eval['block'] || (bool) ($eval['command'] ?? false) || (bool) $stack,
            ];
        })();
    }

    private function canDispatchNote(Note $note): bool
    {
        return $this->rowDispatchState($note)['canDispatch'];
    }

    /** @var array<string, array<string, array{note: int, state: string, reason: ?string}>> memo do índice por recorte nesta requisição */
    private array $rowStateIndexMemo = [];

    /** Carrega as relações da linha e expande a nota nas linhas da lista (informe, D5, Parcial): a mesma montagem da página. */
    abstract protected function loadPaymentRows(Collection $notes): Collection;

    /**
     * Situação de cada linha do recorte atual (busca, tipo, filtros, D5, sem os atalhos de prazo, SAP pendente e não atribuídos),
     * pelo MESMO avaliador que pinta a linha (`rowDispatchState` → `RowState`). Chave = `rowSelectionKey()`.
     * Cache de 60 s por recorte e usuário (a pilha da empresa depende de quem olha).
     *
     * @return array<string, array{note: int, state: string, reason: ?string}>
     */
    protected function rowStateIndex(): array
    {
        $recorte = $this->baseQuery(false, false);
        $key     = 'payment-row-states:v1:' . static::class . ':' . auth()->id() . ':' . md5($recorte->toSql() . json_encode($recorte->getBindings()));

        return $this->rowStateIndexMemo[$key] ??= Cache::remember($key, 60, function () use ($recorte) {
            $ids   = (clone $recorte)->reorder()->pluck('notes.id')->unique()->values();
            $index = [];

            foreach ($ids->chunk(100) as $chunk) {
                $notes = Note::query()->whereIn('id', $chunk->all())->get();

                foreach ($this->loadPaymentRows($notes) as $row) {
                    $state = $this->rowDispatchState($row);

                    $index[$this->rowSelectionKey($row)] = [
                        'note'   => (int) $row->id,
                        'state'  => self::rowStateOf($state),
                        'reason' => $state['eval']['reason'] ?? null,
                    ];
                }
            }

            return $index;
        });
    }

    /** Cor da linha como o apresentador pinta: pilha da empresa disponível para quem olha = livre; senão, o bloco do avaliador. */
    protected static function rowStateOf(array $state): string
    {
        return $state['stack'] ? RowState::FREE : RowState::fromBlock((int) $state['eval']['block']);
    }

    /** Linha "SAP pendente": concluída há mais que a espera e o informe continua qualificado no SAP (vermelha pelo avaliador). */
    protected static function isSapPendingRow(array $entry): bool
    {
        return ($entry['reason'] ?? null) === SapPending::PAYMENT_REASON;
    }

    /** Linha "não atribuída": livre (branca), sem atividade aberta com ninguém; pode ser atribuída. */
    protected static function isFreeRow(array $entry): bool
    {
        return ($entry['state'] ?? null) === RowState::FREE;
    }

    /** @return array{sap: int, free: int} contadores dos atalhos, em linhas (informe/Parcial), no recorte sem eles */
    protected function rowStateCounts(): array
    {
        $index = collect($this->rowStateIndex());

        return [
            'sap'  => $index->filter(fn ($e) => self::isSapPendingRow($e))->count(),
            'free' => $index->filter(fn ($e) => self::isFreeRow($e))->count(),
        ];
    }

    /** Atalhos ligados ("SAP pendente", "Não atribuídos"): só as notas que têm ao menos uma linha na situação (antes de paginar). */
    protected function applyRowStateShortcuts(Builder $query): Builder
    {
        if (!$this->sapPending && !$this->not_assigned) {
            return $query;
        }

        $ids = collect($this->rowStateIndex())
            ->filter(fn ($e) => (!$this->sapPending || self::isSapPendingRow($e)) && (!$this->not_assigned || self::isFreeRow($e)))
            ->pluck('note')
            ->unique()
            ->values()
            ->all();

        return $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn('notes.id', $ids);
    }

    /** @return array<int, string>|null chaves das linhas dos atalhos ligados (para o Excel); null sem atalho */
    protected function shortcutRowKeys(): ?array
    {
        if (!$this->sapPending && !$this->not_assigned) {
            return null;
        }

        return collect($this->rowStateIndex())
            ->filter(fn ($e) => (!$this->sapPending || self::isSapPendingRow($e)) && (!$this->not_assigned || self::isFreeRow($e)))
            ->keys()
            ->map(fn ($key) => (string) $key)
            ->values()
            ->all();
    }

    /** Na página, cada linha da nota (informe/Parcial) só fica se bater com os atalhos ligados, pela mesma avaliação. */
    protected function filterRowsByShortcuts(Collection $rows): Collection
    {
        if (!$this->sapPending && !$this->not_assigned) {
            return $rows;
        }

        return $rows->filter(function (Note $row) {
            $state = $this->rowDispatchState($row);
            $entry = ['state' => self::rowStateOf($state), 'reason' => $state['eval']['reason'] ?? null];

            return (!$this->sapPending || self::isSapPendingRow($entry)) && (!$this->not_assigned || self::isFreeRow($entry));
        })->values();
    }
}
