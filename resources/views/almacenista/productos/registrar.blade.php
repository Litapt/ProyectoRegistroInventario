{{--
    "Registrar nuevo producto · Almacenista" (Figma). Lo manda Almacenista\ProductoController@create.
    Guarda el mismo código del administrador (ProductoController@store). Si hay errores regresa
    aquí con lo que se había escrito (old()).
    Vehículos e imagen: javascript/almacenista/producto.js
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Registrar nuevo producto')

@section('navegacion')
    @include('almacenista.menu', ['activo' => 'nuevo'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/productos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    <div class="tarjeta-producto">
        <nav class="field-help mb-3" aria-label="Ruta">
            <a href="{{ route('almacenista.inicio') }}" class="text-reset">Inventario</a> / Registrar nuevo producto
        </nav>

        <form method="post" action="{{ route('almacenista.productos.store') }}" enctype="multipart/form-data" class="panel" id="formProducto" data-validar novalidate>
            @csrf
            <div class="panel-body d-flex flex-column gap-4">
                <div class="pb-3 border-bottom">
                    <h1 class="page-heading fs-4 m-0">Registrar nuevo producto</h1>
                    <p class="panel-text m-0 mt-1">Completa los datos de la pieza para agregarla al inventario.</p>
                </div>

                @if ($errors->any())
                    @include('partials.errores')
                @endif

                @include('almacenista.productos.campos', ['producto' => null])
            </div>

            <div class="panel-body border-top d-flex flex-wrap align-items-center justify-content-between gap-3">
                <span class="field-help">Precios en MXN. El stock inicial queda en el historial como una entrada.</span>
                <div class="d-flex gap-3">
                    <a href="{{ route('almacenista.inicio') }}" class="btn-app btn-app-outline">Cancelar</a>
                    <button type="submit" class="btn-app btn-app-primary" id="productoGuardar">Registrar producto</button>
                </div>
            </div>
        </form>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('javascript/almacenista/producto.js') }}"></script>
@endpush
