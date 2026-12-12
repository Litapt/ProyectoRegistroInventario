{{--
    Datos para transferencia: aparecen debajo de "Método de pago" cuando eligen «Transferencia»
    (javascript/datosTransferencia.js). Los escribe el administrador en Configuración → Datos de la tienda.
    Uso, justo después del <select id="metodoPago">: @include('compartido.datosTransferencia', ['metodosPago' => $metodosPago])
--}}
@php
    $tiendaTransferencia = \App\Support\Tienda::datos();
    // El método "Transferencia" (sin importar mayúsculas ni acentos)
    $idTransferencia = $metodosPago->first(
        fn ($m) => str_starts_with(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($m->nombre)), 'transfer')
    )?->idMetodoPago;
@endphp
@if ($idTransferencia)
    <div class="notice notice-transferencia mt-2 d-none" id="avisoTransferencia" data-metodo="{{ $idTransferencia }}" role="status" aria-live="polite">
        <div class="notice-title">Datos para la transferencia</div>
        @if ($tiendaTransferencia['banco'] || $tiendaTransferencia['titular'] || $tiendaTransferencia['cuenta'])
            <dl class="datos-transferencia m-0 mt-1">
                @if ($tiendaTransferencia['banco'])
                    <dt>Banco</dt><dd>{{ $tiendaTransferencia['banco'] }}</dd>
                @endif
                @if ($tiendaTransferencia['titular'])
                    <dt>Titular</dt><dd>{{ $tiendaTransferencia['titular'] }}</dd>
                @endif
                @if ($tiendaTransferencia['cuenta'])
                    <dt>Cuenta</dt><dd class="numero-cuenta">{{ $tiendaTransferencia['cuenta'] }}</dd>
                @endif
            </dl>
        @else
            <div class="notice-text">Todavía no hay datos para transferencia: el administrador los escribe en Configuración → Datos de la tienda.</div>
        @endif
    </div>

    @once
        @push('scripts')
            <script src="{{ asset('javascript/datosTransferencia.js') }}"></script>
        @endpush
    @endonce
@endif
