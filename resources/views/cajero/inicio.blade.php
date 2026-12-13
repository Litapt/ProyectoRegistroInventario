{{--
    Cajero · Inicio (lo manda Cajero\InicioController).
    El cajero ya NO vende directo: sólo cobra los pedidos que arman los vendedores (cambios del sistema,
    parte cinco). Su pantalla principal es «Pedidos»; aquí sólo llega cuando no ha abierto su turno:
    encima aparece la ventana "Abrir turno" (no se puede cerrar). Al abrirlo, se va a «Pedidos».
    También muestra el aviso del corte recién guardado (para imprimir el comprobante).
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Abrir turno')

@section('navegacion')
    @include('cajero.menu', ['activo' => ''])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/cajero/cajero.css') }}">
@endpush

@section('pagina')
    <div class="mb-4">
        <h1 class="page-heading m-0">Abre tu turno</h1>
        <p class="page-description m-0 mt-1">Cuenta el fondo de la caja para empezar a cobrar los pedidos.</p>
    </div>

    @if ($corteGuardado)
        <div class="notice notice-ok d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="notice-title">Corte del {{ $corteGuardado->nombre() }} guardado</div>
                <div class="notice-text">El comprobante con todas tus ventas del turno se manda a imprimir solo. Para seguir cobrando, abre otro turno.</div>
            </div>
            <a href="{{ route('cajero.corte.comprobante', $corteGuardado) }}" class="btn-app btn-app-outline" data-imprimir data-imprimir-auto>
                Imprimir corte
            </a>
        </div>
    @endif

    <section class="panel">
        <div class="panel-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h2 class="panel-title m-0">Tu turno está cerrado</h2>
                <p class="panel-text m-0 mt-1">Al abrirlo te llevamos a «Pedidos», donde cobras los pedidos de los vendedores.</p>
            </div>
            <button type="button" class="btn-app btn-app-primary" data-bs-toggle="modal" data-bs-target="#modalAbrirTurno">Abrir turno</button>
        </div>
    </section>
@endsection

@push('modales')
    @include('cajero.modalAbrirTurno')
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    <script src="{{ asset('javascript/cajero/inicio.js') }}"></script>
@endpush
