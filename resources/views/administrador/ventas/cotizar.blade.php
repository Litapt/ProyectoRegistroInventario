{{--
    Ventas del administrador y del gerente · pestaña "Cotizar".
    Lo manda Administrador\VentaController@cotizar; el formulario está en compartido/formularioCotizar.
--}}
@extends('layouts.panel')

@section('titulo', 'Cotizar')
@section('menu', 'ventas')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
@endpush

@section('pagina')
    @php
        $puedeRegistrarCliente = auth()->user()->puede('clientes.gestionar');
    @endphp

    <div class="mb-3">
        <h1 class="page-heading m-0">Ventas</h1>
        <p class="page-description m-0 mt-1">Cotiza sin límite de existencias: la cotización no aparta mercancía.</p>
    </div>

    @include('administrador.ventas.pestanas', ['activa' => 'cotizar'])

    @include('compartido.formularioCotizar', [
        'rutas' => [
            'buscarClientes' => \App\Support\Ruta::a('ventas.buscarClientes'),
            'buscarProductos' => \App\Support\Ruta::a('ventas.buscarProductos'),
            'registrarCliente' => $puedeRegistrarCliente ? \App\Support\Ruta::a('clientes.store') : null,
            'vista' => \App\Support\Ruta::a('ventas.cotizacion.vista'),
            'guardar' => auth()->user()->puede('pedidos.gestionar') ? \App\Support\Ruta::a('ventas.cotizacion.store') : null,
        ],
        'imprimir' => fn ($cotizacion) => \App\Support\Ruta::a('ventas.cotizacion', $cotizacion),
        // El gerente tiene límite de descuento (el administrador no): si lo pasa, autoriza un administrador
        'conAutorizacion' => true,
    ])
@endsection

@push('modales')
    @if ($puedeRegistrarCliente)
        @include('administrador.ventas.modalClienteRapido')
    @endif
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    {{-- pedido.js va ANTES de ventas.js: revisa la autorización del descuento antes de enviar --}}
    <script src="{{ asset('javascript/vendedor/pedido.js') }}"></script>
    <script src="{{ asset('javascript/administrador/ventas.js') }}"></script>
@endpush
