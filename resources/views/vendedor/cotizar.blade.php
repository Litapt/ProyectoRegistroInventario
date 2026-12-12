{{--
    Vendedor · "Cotizar". Lo manda Vendedor\VentaController@cotizar (heredado de Administrador\VentaController);
    el formulario está en compartido/formularioCotizar.
    Con descuento, la cotización la autoriza un gerente o administrador (javascript/vendedor/pedido.js;
    el servidor también lo revisa).
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Cotizar')

@section('navegacion')
    @include('vendedor.menu', ['activo' => 'cotizar'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cajero/cajero.css') }}">
@endpush

@section('pagina')
    <div class="mb-4">
        <h1 class="page-heading m-0">Cotizar</h1>
        <p class="page-description m-0 mt-1">Cotiza sin límite de existencias: la cotización no aparta mercancía ni toca el inventario.</p>
    </div>

    @include('compartido.formularioCotizar', [
        'rutas' => [
            'buscarClientes' => route('vendedor.buscarClientes'),
            'buscarProductos' => route('vendedor.buscarProductos'),
            'registrarCliente' => route('vendedor.clientes.store'),
            'vista' => route('vendedor.ventas.cotizacion.vista'),
            'guardar' => route('vendedor.ventas.cotizacion.store'),
        ],
        'imprimir' => fn ($cotizacion) => route('vendedor.ventas.cotizacion', $cotizacion),
        'conAutorizacion' => true,
    ])
@endsection

@push('modales')
    @include('administrador.ventas.modalClienteRapido')
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    {{-- pedido.js va ANTES de ventas.js: revisa la autorización del descuento antes de enviar --}}
    <script src="{{ asset('javascript/vendedor/pedido.js') }}"></script>
    <script src="{{ asset('javascript/administrador/ventas.js') }}"></script>
@endpush
