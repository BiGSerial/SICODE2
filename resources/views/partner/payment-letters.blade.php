@extends('layouts.company')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <li class="breadcrumb-item"><a href="{{ route('company') }}">Home</a></li>
            <li class="breadcrumb-item">Parceiro</li>
            <li class="breadcrumb-item">{{ $kind === \App\Models\Payment\PaymentLetter::KIND_PARTIAL ? 'Informes parciais' : 'Informes de conclusão' }}</li>
            <li class="breadcrumb-item active" aria-current="page">Carta de pagamento</li>
        </ol>
    </nav>
@endsection

@section('menu')
    @livewire('partner.menu')
@endsection

@section('content')
    @livewire('partner.payment-letters', ['kind' => $kind], key('payment-letters-' . $kind))
@endsection
