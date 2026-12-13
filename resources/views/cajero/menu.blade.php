{{--
    Enlaces del cajero en la barra superior, en este orden (cambios del sistema, parte cinco):
    [logo y nombre de la tienda] … Ayuda · Ventas · Pedidos · Consultar productos | Hacer corte de caja | [usuario]
    El cajero ya no vende directo ni cotiza: su pantalla principal es «Pedidos» (también con el logo).
    "Consultar productos" es un botón: abre una ventana sin salir de la pantalla.
    Cada pantalla dice cuál está activa: @section('navegacion') @include('cajero.menu', ['activo' => 'pedidos']) @endsection
--}}
@php
    $activo = $activo ?? '';
    $enlaces = [
        ['clave' => 'ventas', 'texto' => 'Ventas', 'ruta' => route('cajero.ventas.consultar')],
        ['clave' => 'pedidos', 'texto' => 'Pedidos', 'ruta' => route('cajero.pedidos.index')],
    ];
@endphp
<a href="{{ route('ayuda') }}" class="topbar-nav-enlace d-inline-flex align-items-center gap-2 {{ request()->routeIs('ayuda') ? 'is-active' : '' }}"
   @if (request()->routeIs('ayuda')) aria-current="page" @endif>
    <span class="icono" style="--icono: url('{{ asset('imagenes/icon-help.svg') }}')"></span>
    Ayuda
</a>
@foreach ($enlaces as $enlace)
    <a href="{{ $enlace['ruta'] }}" class="topbar-nav-enlace {{ $activo === $enlace['clave'] ? 'is-active' : '' }}"
       @if ($activo === $enlace['clave']) aria-current="page" @endif>{{ $enlace['texto'] }}</a>
@endforeach
{{-- "Consultar productos" abre una ventana: no sale de la pantalla en la que está --}}
<button type="button" class="topbar-nav-enlace border-0 bg-transparent" data-bs-toggle="modal" data-bs-target="#modalConsultaProductos">
    Consultar productos
</button>
<span class="topbar-divider d-none d-lg-block mx-2" aria-hidden="true"></span>
<a href="{{ route('cajero.corte.index') }}" class="topbar-nav-enlace {{ $activo === 'corte' ? 'is-active' : '' }}"
   @if ($activo === 'corte') aria-current="page" @endif>Hacer corte de caja</a>

{{-- La ventana y su javascript, una sola vez aunque el menú salga dos veces (computadora y celular) --}}
@once
    @push('modales')
        @include('compartido.modalConsultaProductos')
    @endpush
    @push('scripts')
        <script src="{{ asset('javascript/consultaProductos.js') }}"></script>
    @endpush
@endonce
