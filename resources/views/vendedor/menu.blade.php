{{--
    Enlaces del vendedor en la barra superior.
    Cada pantalla dice cuál está activa: @section('navegacion') @include('vendedor.menu', ['activo' => 'pedidos']) @endsection
--}}
@php
    $activo = $activo ?? '';
    $enlaces = [
        ['clave' => 'pedidos', 'texto' => 'Mis pedidos', 'ruta' => route('vendedor.inicio')],
        ['clave' => 'nuevo', 'texto' => 'Registrar pedido', 'ruta' => route('vendedor.pedidos.create')],
        ['clave' => 'cotizar', 'texto' => 'Cotizar', 'ruta' => route('vendedor.ventas.cotizar')],
        ['clave' => 'cotizaciones', 'texto' => 'Cotizaciones', 'ruta' => route('vendedor.ventas.cotizaciones')],
        ['clave' => 'solicitudes', 'texto' => 'Consultar solicitudes', 'ruta' => route('vendedor.solicitudes.index')],
    ];
@endphp
@foreach ($enlaces as $enlace)
    <a href="{{ $enlace['ruta'] }}" class="topbar-nav-enlace {{ $activo === $enlace['clave'] ? 'is-active' : '' }}"
       @if ($activo === $enlace['clave']) aria-current="page" @endif>{{ $enlace['texto'] }}</a>
@endforeach
{{-- "Consultar productos" abre una ventana: no sale de la pantalla en la que está --}}
<button type="button" class="topbar-nav-enlace border-0 bg-transparent" data-bs-toggle="modal" data-bs-target="#modalConsultaProductos">
    Consultar productos
</button>

@once
    @push('modales')
        @include('compartido.modalConsultaProductos')
    @endpush
    @push('scripts')
        <script src="{{ asset('javascript/consultaProductos.js') }}"></script>
    @endpush
@endonce
