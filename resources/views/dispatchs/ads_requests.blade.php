@extends('layouts.padrao')

@section('breadcrumb')
    <nav aria-label="breadcrumb" class="py-0 my-0">
        <ol class="breadcrumb bg-light px-3 pt-3 rounded-3">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="{{ route('home') }}">Home</a></li>
                <li class="breadcrumb-item">Despachos</li>
                <li class="breadcrumb-item">{{ $service->service }}</li>
                <li class="breadcrumb-item">Solicitacoes ADS</li>
            </ol>
        </ol>
    </nav>
@endsection

@section('menu')
    @if (view()->exists('dispatchs.' . $service->folder . '.menu'))
        @include('dispatchs.' . $service->folder . '.menu')
    @else
        @include('dispatchs.menu')
    @endif
@endsection

@section('content')
    @livewire('responsible.ads-requests', ['activityService' => $service->uuid, 'activityAccess' => 'dispatch'], key('dispatch-ads-requests'))
@endsection

@push('script')
    <script>
        window.addEventListener('alertar', function(e) {
            const Confirmation = Swal.mixin({
                customClass: {
                    confirmButton: 'btn btn-success',
                    cancelButton: 'btn btn-danger'
                },
                buttonsStyling: false
            });

            Swal.fire({
                title: e.detail.title,
                html: e.detail.msg,
                icon: e.detail.icon,
                showCancelButton: true,
                confirmButtonText: e.detail.btnOktxt,
                cancelButtonText: e.detail.btnCanceltxt,
                reverseButtons: true
            }).then((result) => {
                if (result.isConfirmed) {
                    Livewire.emit(e.detail.action)
                } else if (result.dismiss === Swal.DismissReason.cancel) {
                    Swal.fire(
                        e.detail.cancel_titulo,
                        e.detail.cancel_msg,
                        'success'
                    )
                }
            })
        });
    </script>
@endpush
