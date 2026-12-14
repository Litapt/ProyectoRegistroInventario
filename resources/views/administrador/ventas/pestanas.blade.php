{{--
    Pestañas de Ventas: Registrar · Cotizar · Consultar · Cotizaciones · Pedidos (dice cuántos hay en caja) · Cortes de caja.
    "Solicitudes" ya no es pestaña: es una opción del menú lateral (cambios del sistema, parte seis).
    Uso: @include('administrador.ventas.pestanas', ['activa' => 'consultar'])
--}}
@php
    $yo = auth()->user();
    $pedidosEnCaja = $yo->puede('pedidos.gestionar')
        ? \App\Models\Pedido::where('tipoPedido', \App\Models\Pedido::PEDIDO)->where('estadoPedido', \App\Models\Pedido::SURTIDO)->count()
        : 0;
    $pestanas = [
        ['clave' => 'registrar', 'texto' => 'Registrar venta', 'ruta' => 'ventas.index', 'permiso' => 'ventas.registrar'],
        ['clave' => 'cotizar', 'texto' => 'Cotizar', 'ruta' => 'ventas.cotizar', 'permiso' => 'ventas.registrar'],
        ['clave' => 'consultar', 'texto' => 'Consultar ventas', 'ruta' => 'ventas.consultar', 'permiso' => 'ventas.consultar'],
        ['clave' => 'cotizaciones', 'texto' => 'Cotizaciones', 'ruta' => 'ventas.cotizaciones', 'permiso' => 'pedidos.gestionar'],
        ['clave' => 'pedidos', 'texto' => 'Pedidos', 'ruta' => 'ventas.pedidos', 'permiso' => 'pedidos.gestionar'],
        ['clave' => 'cortes', 'texto' => 'Cortes de caja', 'ruta' => 'ventas.cortes', 'permiso' => 'solicitudes.autorizar'],
    ];
@endphp

<nav class="tabs-app d-flex flex-wrap gap-4 mb-4" aria-label="Secciones de ventas">
    @foreach ($pestanas as $pestana)
        @continue(!$yo->puede($pestana['permiso']))
        <a href="{{ \App\Support\Ruta::a($pestana['ruta']) }}" class="tab-app {{ $activa === $pestana['clave'] ? 'is-active' : '' }}"
           @if ($activa === $pestana['clave']) aria-current="page" @endif>
            {{ $pestana['texto'] }}
            @if ($pestana['clave'] === 'pedidos' && $pedidosEnCaja > 0)
                <span class="contador-pestana">{{ $pedidosEnCaja }}</span>
            @endif
        </a>
    @endforeach
</nav>
