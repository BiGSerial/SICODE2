<?php

namespace App\Http\Livewire\Partner;

use App\Http\Livewire\Concerns\{ShowsErrorAlert, WithListFilters};
use App\Http\Livewire\Partner\Concerns\{AuthorizesPartnerAccess, PartnerListToolkit};
use App\Models\Payment\PaymentLetter;
use App\Services\Payment\Letters\{PaymentLetterException, PaymentLetterService};
use App\Support\Errors\ErrorCode;
use Illuminate\Database\Eloquent\Builder;
use Livewire\{Component, WithPagination};

/**
 * Carta de pagamento no portal da parceira (docs/pagamento/CARTA_DE_PAGAMENTO.md): uma tela só, aberta pela aba Informes de
 * conclusão (`kind` final) ou Informes parciais (`kind` partial). Só aparecem cartas liberadas da empresa do usuário; baixar exige
 * aceitar a declaração de recebimento com o nome completo, e cada download fica registrado e assinado (`PaymentLetterService::receive`).
 */
class PaymentLetters extends Component
{
    use AuthorizesPartnerAccess;
    use PartnerListToolkit;
    use ShowsErrorAlert;
    use WithListFilters;
    use WithPagination;

    protected $paginationTheme = 'bootstrap';

    /** Chave => [rótulo, tom]. */
    private const RECEIPT = [
        'pending'  => ['Aguardando download', 'amber'],
        'received' => ['Recebida', 'green'],
    ];

    public string $kind = PaymentLetter::KIND_FINAL;

    public $search = '';

    public $perPage = 50;

    /** Carta aberta no modal de recebimento. */
    public ?int $receivingId = null;

    public string $signedName = '';

    public bool $accepted = false;

    protected $queryString = [
        'search'  => ['except' => ''],
        'page'    => ['except' => 1, 'as' => 'p'],
        'perPage' => ['as' => 'pp'],
        'filters' => ['except' => [], 'as' => 'f'],
    ];

    public function mount(string $kind = PaymentLetter::KIND_FINAL): void
    {
        $this->kind = $kind === PaymentLetter::KIND_PARTIAL ? PaymentLetter::KIND_PARTIAL : PaymentLetter::KIND_FINAL;
        $this->authorizePartnerAccess($this->permission());
        $this->perPage = in_array((int) $this->perPage, [25, 50, 100, 250, 500], true) ? (int) $this->perPage : 50;
        $this->filters = $this->normalizeFilters($this->filters);
    }

    private function permission(): string
    {
        return $this->kind === PaymentLetter::KIND_PARTIAL ? 'partial_reports.payment_letters' : 'conclusion_reports.payment_letters';
    }

    protected function listFilterDefinitions(): array
    {
        return [
            'company' => ['label' => 'Empreiteira'],
            'receipt' => ['label' => 'Recebimento'],
        ];
    }

    protected function listFilterOptions(): array
    {
        return [
            'company' => $this->companyFilterOptions(),
            'receipt' => collect(self::RECEIPT)->map(fn ($meta, $key) => ['v' => $key, 'l' => $meta[0]])->values()->all(),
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

    public function quickReceipt(string $receipt): void
    {
        $current = $this->filterValues('receipt');

        $this->applyListFilters(array_merge($this->filters, ['receipt' => $current === [$receipt] ? [] : [$receipt]]));
    }

    public function clearAllCriteria(): void
    {
        $this->search = '';
        $this->clearListFilters();
    }

    public function openReceive(int $letterId): void
    {
        $letter = $this->baseQuery()->find($letterId);

        if (!$letter) {
            $this->errorAlert(PaymentLetterException::of(ErrorCode::PaymentLetterNotAvailable, 'Esta carta de pagamento não está disponível para a sua empresa.'), 'Carta de pagamento', ErrorCode::PartnerUnexpected);

            return;
        }

        $this->receivingId = $letter->id;
        $this->signedName  = '';
        $this->accepted    = false;
        $this->resetErrorBag();
    }

    public function closeReceive(): void
    {
        $this->receivingId = null;
        $this->signedName  = '';
        $this->accepted    = false;
        $this->resetErrorBag();
    }

    /** Registra o aceite assinado e entrega o arquivo. Nada é baixado sem o registro. */
    public function receive()
    {
        $letter = $this->receivingId ? $this->baseQuery()->find($this->receivingId) : null;

        try {
            if (!$letter) {
                throw PaymentLetterException::of(ErrorCode::PaymentLetterNotAvailable, 'Esta carta de pagamento não está disponível para a sua empresa.');
            }

            $service = app(PaymentLetterService::class);
            $service->receive($letter, auth()->user(), $this->signedName, $this->accepted, request()->ip(), request()->userAgent());

            $this->closeReceive();

            return $service->download($letter);
        } catch (\Throwable $e) {
            $this->errorAlert($e, 'Não foi possível baixar a carta', ErrorCode::PartnerUnexpected, ['payment_letter_id' => $letter?->id]);
        }
    }

    /** Cartas liberadas do tipo da aba, no escopo de empresa da parceira, com busca e filtro de empresa. */
    private function baseQuery(): Builder
    {
        $query = PaymentLetter::query()->visibleToPartner()->where('kind', $this->kind);

        $this->applyPartnerCompanyScope($query);
        $this->applyCompanyFilter($query);

        if (trim((string) $this->search) !== '') {
            $terms = $this->parseSearchTerms($this->search);

            $query->whereHas('Note', fn ($q) => $q->whereIn('note', $terms)->orWhere('note', 'like', '%' . trim($this->search) . '%'));
        }

        return $query;
    }

    public function getListsProperty()
    {
        $query = $this->baseQuery();

        if (($receipt = $this->filterValues('receipt')) && count($receipt) === 1) {
            $receipt === ['received'] ? $query->whereNotNull('first_received_at') : $query->whereNull('first_received_at');
        }

        return $query
            ->with(['Note:id,note', 'Company:id,name', 'FiveNote:id,note_d5', 'Receipts.User:id,name'])
            ->orderByRaw('first_received_at IS NOT NULL')
            ->orderByDesc('released_at')
            ->paginate($this->perPage);
    }

    private function counts(): array
    {
        $row = $this->baseQuery()->toBase()
            ->selectRaw('COUNT(*) as total, SUM(CASE WHEN first_received_at IS NULL THEN 1 ELSE 0 END) as pending')
            ->first();

        $total = (int) ($row->total ?? 0);

        return ['total' => $total, 'pending' => (int) ($row->pending ?? 0), 'received' => $total - (int) ($row->pending ?? 0)];
    }

    public function render()
    {
        $receiving = $this->receivingId ? $this->baseQuery()->with(['Note:id,note', 'FiveNote:id,note_d5'])->find($this->receivingId) : null;

        return view('livewire.partner.payment-letters', [
            'lists'       => $this->lists,
            'counts'      => $this->counts(),
            'receiptMeta' => self::RECEIPT,
            'receiving'   => $receiving,
            'statement'   => $receiving ? app(PaymentLetterService::class)->statementText($receiving) : null,
            'hasCriteria' => $this->hasListFilters() || trim((string) $this->search) !== '',
            'isPartial'   => $this->kind === PaymentLetter::KIND_PARTIAL,
        ]);
    }
}
