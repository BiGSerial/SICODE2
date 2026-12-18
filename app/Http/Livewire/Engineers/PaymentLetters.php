<?php

namespace App\Http\Livewire\Engineers;

use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters};
use App\Models\Company;
use App\Models\Payment\PaymentLetter;
use App\Services\Payment\Letters\PaymentLetterService;
use App\Support\Errors\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Livewire\{Component, WithPagination};

/**
 * Engenharia → Cartas de pagamento (docs/pagamento/CARTA_DE_PAGAMENTO.md): as cartas de todas as parceiras, final e parcial.
 * Retida (D5 aberta), liberada sem aceite e "sem carta" aparecem com a situação, sem download. Depois que a parceira assina o
 * recebimento, a carta baixa quantas vezes for preciso, uma a uma ou em ZIP (fila), e o termo assinado fica visível.
 */
class PaymentLetters extends Component
{
    use ShowsErrorAlert;
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    /** Situação da carta para a Engenharia. Fonte única do filtro, dos cartões e do selo da linha. */
    private const SITUATION_SQL = "CASE
        WHEN payment_letters.status = 'retained' THEN 'retained'
        WHEN payment_letters.status = 'missing' THEN 'missing'
        WHEN payment_letters.first_received_at IS NULL THEN 'awaiting'
        ELSE 'signed'
    END";

    /** Chave => [rótulo, tom, ícone]. */
    public const SITUATIONS = [
        'retained' => ['Retida: aguardando D5', 'amber', 'ri-lock-line'],
        'awaiting' => ['Aguardando aceite da parceira', 'blue', 'ri-time-line'],
        'signed'   => ['Assinada pela parceira', 'green', 'ri-checkbox-circle-line'],
        'missing'  => ['Sem carta', 'muted', 'ri-forbid-line'],
    ];

    public $search = '';

    public $perPage = 50;

    /** Cartas marcadas para o ZIP (só as assinadas podem ser marcadas). */
    public array $selected = [];

    /** Carta com o termo de recebimento aberto. */
    public ?int $termId = null;

    protected $queryString = [
        'search'  => ['except' => ''],
        'page'    => ['except' => 1, 'as' => 'p'],
        'perPage' => ['as' => 'pp'],
        'filters' => ['except' => [], 'as' => 'f'],
    ];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('engineer'), 403);

        $this->perPage = in_array((int) $this->perPage, [25, 50, 100, 250, 500], true) ? (int) $this->perPage : 50;
        $this->filters = $this->normalizeFilters($this->filters);
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'kind'      => ['label' => 'Tipo'],
            'situation' => ['label' => 'Situação'],
            'company'   => ['label' => 'Empreiteira'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'kind' => [
                ['v' => PaymentLetter::KIND_FINAL, 'l' => 'Informe final'],
                ['v' => PaymentLetter::KIND_PARTIAL, 'l' => 'Informe parcial'],
            ],
            'situation' => collect(self::SITUATIONS)->map(fn ($meta, $key) => ['v' => $key, 'l' => $meta[0]])->values()->all(),
            'company'   => $this->rememberFilterOptions('company', fn () => Company::withTrashed()
                ->whereIn('id', PaymentLetter::query()->whereNotNull('company_id')->distinct()->pluck('company_id'))
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(fn ($c) => ['v' => (string) $c->id, 'l' => (string) $c->name])
                ->all()),
        ];
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatedPerPage(): void
    {
        $this->perPage = in_array((int) $this->perPage, [25, 50, 100, 250, 500], true) ? (int) $this->perPage : 50;
        $this->resetPage();
    }

    public function quickSituation(string $situation): void
    {
        $current = $this->filterValues('situation');

        $this->applyListFilters(array_merge($this->filters, ['situation' => $current === [$situation] ? [] : [$situation]]));
    }

    public function clearAllCriteria(): void
    {
        $this->search = '';
        $this->clearListFilters();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    public function download(int $letterId)
    {
        try {
            $letter = PaymentLetter::query()->with('Note:id,note')->findOrFail($letterId);

            return app(PaymentLetterService::class)->downloadForEngineer($letter, auth()->user());
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível baixar a carta', ErrorCode::EngineeringUnexpected, ['payment_letter_id' => $letterId]);
        }
    }

    /** ZIP das cartas marcadas. */
    public function zipSelected(): void
    {
        $this->queueZip(array_values($this->selected));
    }

    /** ZIP de todas as cartas assinadas do filtro atual. */
    public function zipFiltered(): void
    {
        $this->queueZip($this->filteredQuery()->whereNotNull('first_received_at')->where('status', PaymentLetter::STATUS_RELEASED)->pluck('id')->all());
    }

    private function queueZip(array $ids): void
    {
        try {
            $count          = app(PaymentLetterService::class)->queueZip($ids, auth()->user());
            $this->selected = [];

            $this->dispatchBrowserEvent('swal', [
                'position' => 'center',
                'icon'     => 'info',
                'title'    => 'ZIP em preparação',
                'html'     => e("{$count} carta(s) assinada(s) vão para o ZIP. O link chega na Central de Notificações quando estiver pronto."),
            ]);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível montar o ZIP', ErrorCode::EngineeringUnexpected);
        }
    }

    public function openTerm(int $letterId): void
    {
        $this->termId = $letterId;
    }

    public function closeTerm(): void
    {
        $this->termId = null;
    }

    /** Busca e filtros, sem o de situação (base dos cartões). */
    private function baseQuery(): Builder
    {
        // Associada em lote e ainda não encerrada (ou descartada) não existe para a Engenharia.
        $query = PaymentLetter::query()->whereIn('status', PaymentLetter::PUBLISHED_STATUSES);

        if ($kind = $this->filterValues('kind')) {
            $query->whereIn('kind', $kind);
        }

        if ($company = $this->filterValues('company')) {
            $query->whereIn('company_id', $company);
        }

        if (trim((string) $this->search) !== '') {
            $search = trim((string) $this->search);

            $query->where(function ($q) use ($search) {
                $q->whereHas('Note', fn ($n) => $n->where('note', 'like', "%{$search}%"))
                    ->orWhereHas('FiveNote', fn ($f) => $f->where('note_d5', 'like', "%{$search}%"))
                    ->orWhere('original_name', 'like', "%{$search}%");
            });
        }

        return $query;
    }

    private function filteredQuery(): Builder
    {
        $query = $this->baseQuery();

        if ($situation = $this->filterValues('situation')) {
            $query->whereRaw('(' . self::SITUATION_SQL . ') IN (' . implode(',', array_fill(0, count($situation), '?')) . ')', $situation);
        }

        return $query;
    }

    public function getListsProperty()
    {
        return $this->filteredQuery()
            ->select('payment_letters.*')
            ->selectRaw(self::SITUATION_SQL . ' as situation')
            ->with(['Note:id,note', 'Company:id,name', 'FiveNote:id,note_d5', 'AttachedBy:id,name', 'Receipts' => fn ($q) => $q->select('id', 'payment_letter_id', 'signed_name', 'accepted_at')])
            ->orderByDesc('attached_at')
            ->paginate($this->perPage);
    }

    private function counts(): array
    {
        $rows = $this->baseQuery()->toBase()
            ->selectRaw(self::SITUATION_SQL . ' as st, COUNT(*) as total')
            ->groupBy('st')
            ->pluck('total', 'st')
            ->all();

        return collect(array_keys(self::SITUATIONS))->mapWithKeys(fn ($key) => [$key => (int) ($rows[$key] ?? 0)])->all();
    }

    public function render()
    {
        $term = $this->termId
            ? PaymentLetter::query()->with(['Note:id,note', 'Company:id,name', 'FiveNote:id,note_d5', 'ReleasedBy:id,name', 'AttachedBy:id,name', 'Receipts.User:id,name'])->find($this->termId)
            : null;

        return view('livewire.engineers.payment-letters', [
            'lists'       => $this->lists,
            'counts'      => $this->counts(),
            'situations'  => self::SITUATIONS,
            'term'        => $term,
            'hasCriteria' => $this->hasListFilters() || trim((string) $this->search) !== '',
        ]);
    }
}
