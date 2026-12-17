<?php

namespace App\Http\Livewire\Partner\Count;

use App\Http\Livewire\Partner\Concerns\AuthorizesPartnerAccess;
use App\Models\Payment\PaymentLetter;
use Livewire\Component;

/** Contador do menu da parceira: cartas de pagamento liberadas que a empresa ainda não baixou (docs/pagamento/CARTA_DE_PAGAMENTO.md). */
class PaymentLettersCount extends Component
{
    use AuthorizesPartnerAccess;

    public string $kind = PaymentLetter::KIND_FINAL;

    public function render()
    {
        return view('livewire.partner.count.payment-letters-count', ['count' => $this->count]);
    }

    public function getCountProperty(): int
    {
        $query = PaymentLetter::query()->visibleToPartner()->where('kind', $this->kind)->whereNull('first_received_at');

        $this->applyPartnerCompanyScope($query);

        return $query->count();
    }
}
