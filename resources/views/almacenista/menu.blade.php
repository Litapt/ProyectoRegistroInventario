{{--
    Enlaces del almacenista en la barra superior.
    Cada pantalla dice cuál está activa: @section('navegacion') @include('almacenista.menu', ['activo' => 'inventario']) @endsection
--}}
@php
    $activo = $activo ?? '';
    $enlaces = [
        ['clave' => 'inventario', 'texto' => 'Inventario', 'ruta' => route('almacenista.inicio')],
        ['clave' => 'nuevo', 'texto' => 'Registrar producto', 'ruta' => route('almacenista.productos.create')],
        ['clave' => 'solicitudes', 'texto' => 'Consultar solicitudes', 'ruta' => route('almacenista.solicitudes.index')],
    ];
@endphp
@foreach ($enlaces as $enlace)
    <a href="{{ $enlace['ruta'] }}" class="topbar-nav-enlace {{ $activo === $enlace['clave'] ? 'is-active' : '' }}"
       @if ($activo === $enlace['clave']) aria-current="page" @endif>{{ $enlace['texto'] }}</a>
@endforeach
