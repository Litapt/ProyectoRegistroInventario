{{--
    Enlaces del almacenista en la barra superior, en este orden (cambios del sistema, parte cuatro):
    [logo y nombre de la tienda] … Ayuda · Pedidos · Registrar producto · Consultar solicitudes | [usuario]
    El inventario es su pantalla de inicio: se llega con el logo o el nombre de la tienda.
    Cada pantalla dice cuál está activa: @section('navegacion') @include('almacenista.menu', ['activo' => 'pedidos']) @endsection

    También carga el aviso de "nuevo pedido para atender" (javascript/almacenista/avisoPedidos.js).
--}}
@php
    $activo = $activo ?? '';
    $porSurtir = \App\Models\Pedido::where('tipoPedido', \App\Models\Pedido::PEDIDO)->where('estadoPedido', \App\Models\Pedido::PENDIENTE)->count();
    $enlaces = [
        ['clave' => 'pedidos', 'texto' => 'Pedidos', 'ruta' => route('almacenista.pedidos.index'), 'conteo' => true],
        ['clave' => 'nuevo', 'texto' => 'Registrar producto', 'ruta' => route('almacenista.productos.create')],
        ['clave' => 'solicitudes', 'texto' => 'Consultar solicitudes', 'ruta' => route('almacenista.solicitudes.index')],
    ];
@endphp
<a href="{{ route('ayuda') }}" class="topbar-nav-enlace d-inline-flex align-items-center gap-2 {{ request()->routeIs('ayuda') ? 'is-active' : '' }}"
   @if (request()->routeIs('ayuda')) aria-current="page" @endif>
    <span class="icono" style="--icono: url('{{ asset('imagenes/icon-help.svg') }}')"></span>
    Ayuda
</a>
@foreach ($enlaces as $enlace)
    <a href="{{ $enlace['ruta'] }}" class="topbar-nav-enlace {{ $activo === $enlace['clave'] ? 'is-active' : '' }}"
       @if ($activo === $enlace['clave']) aria-current="page" @endif>
        {{ $enlace['texto'] }}
        @if (!empty($enlace['conteo']))
            <span class="conteo-pedidos {{ $porSurtir > 0 ? '' : 'd-none' }}" data-pedidos-conteo>{{ $porSurtir }}</span>
        @endif
    </a>
@endforeach

@once
    @push('scripts')
        {{-- Revisa cada 20 segundos si llegó un pedido nuevo y avisa con una ventanita --}}
        <script src="{{ asset('javascript/almacenista/avisoPedidos.js') }}"
                data-url="{{ route('almacenista.pedidos.pendientes') }}"
                data-url-pedidos="{{ route('almacenista.pedidos.index') }}"
                data-usuario="{{ auth()->id() }}"></script>
    @endpush
@endonce
