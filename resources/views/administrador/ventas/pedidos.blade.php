{{--
    Ventas · pestaña "Pedidos" (administrador y gerente). Lo manda Administrador\VentaController@pedidos.
    Los pedidos de TODOS los vendedores. Camino: vendedor → almacén (los surte) → caja (los cobra).
      - En almacén: el almacenista los está surtiendo (se pueden ver o cancelar).
      - Por cobrar (el que llegó primero, arriba): "Cobrar" abre Registrar venta con todo puesto;
        "Cancelar" pide sólo el motivo (ellos son los que autorizan).
      - Cobrados (con su venta y quién la cobró) y cancelados (con su motivo).
--}}
@extends('layouts.panel')

@section('titulo', 'Pedidos')
@section('menu', 'ventas')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $puedeCobrar = auth()->user()->puede('ventas.registrar');
        $otrosFiltros = array_filter(request()->only(['folio', 'cliente', 'trabajador']), fn ($v) => $v !== null && $v !== '');
        $vistas = [
            'pendientes' => 'Pendientes de cobrar (' . $totales['pendientes'] . ')',
            'almacen' => 'En almacén (' . $totales['almacen'] . ')',
            'cobrados' => 'Cobrados (' . $totales['cobrados'] . ')',
            'cancelados' => 'Cancelados (' . $totales['cancelados'] . ')',
        ];
    @endphp

    <div class="mb-3">
        <h1 class="page-heading m-0">Ventas</h1>
        <p class="page-description m-0 mt-1">Los vendedores mandan los pedidos al almacén; cuando el almacenista los entrega a caja, cóbralos aquí mismo o cancélalos.</p>
    </div>

    @include('administrador.ventas.pestanas', ['activa' => 'pedidos'])

    {{-- ---------- Filtros ---------- --}}
    <section class="panel mb-4">
        <form method="get" action="{{ \App\Support\Ruta::a('ventas.pedidos') }}" class="panel-body d-flex flex-column gap-3">
            @if ($vista !== 'pendientes')
                <input type="hidden" name="ver" value="{{ $vista }}">
            @endif
            <p class="panel-text m-0">Busca por uno o varios datos del pedido.</p>
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-3">
                    <label for="filtroFolio" class="field-label-app">Folio</label>
                    <input type="search" id="filtroFolio" name="folio" value="{{ $filtros['folio'] }}" maxlength="30"
                           class="form-control input-app mayusculas" placeholder="Folio del pedido">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroCliente" class="field-label-app">Cliente</label>
                    <input type="search" id="filtroCliente" name="cliente" value="{{ $filtros['cliente'] }}" maxlength="60"
                           class="form-control input-app" placeholder="Nombre, teléfono o «público»">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroTrabajador" class="field-label-app">Vendedor</label>
                    <select id="filtroTrabajador" name="trabajador" class="form-select input-app">
                        <option value="">Todos</option>
                        @foreach ($trabajadores as $trabajador)
                            <option value="{{ $trabajador->idTrabajador }}" @selected($filtros['trabajador'] === (int) $trabajador->idTrabajador)>
                                {{ $trabajador->nombreCompleto() }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-xl-3 d-flex flex-wrap gap-2 justify-content-xl-end">
                    @if ($hayFiltros)
                        <a href="{{ \App\Support\Ruta::a('ventas.pedidos', $vista !== 'pendientes' ? ['ver' => $vista] : []) }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                    @endif
                    <button type="submit" class="btn-app btn-app-primary">Buscar pedido</button>
                </div>
            </div>
        </form>
    </section>

    {{-- ---------- Lista ---------- --}}
    <section class="panel">
        <div class="panel-body pb-0 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <nav class="vista-ventas" aria-label="Qué pedidos ver">
                @foreach ($vistas as $clave => $texto)
                    <a href="{{ \App\Support\Ruta::a('ventas.pedidos', $otrosFiltros + ($clave === 'pendientes' ? [] : ['ver' => $clave])) }}"
                       class="vista-ventas-opcion {{ $vista === $clave ? 'is-active' : '' }}" @if ($vista === $clave) aria-current="page" @endif>{{ $texto }}</a>
                @endforeach
            </nav>
            <a href="{{ request()->fullUrl() }}" class="btn-text">Recargar</a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Cliente</th>
                        <th>Vendedor · almacén</th>
                        <th>{{ $vista === 'pendientes' ? 'Llegó' : 'Fecha' }}</th>
                        <th class="text-end">Piezas</th>
                        <th class="text-end">Total</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pedidos as $pedido)
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">
                                {{ $pedido->folio }}
                                @if ($pedido->venta)
                                    <div class="cell-sub fw-normal">Venta {{ $pedido->venta->folio }} · cobró {{ $pedido->venta->trabajador?->nombreCompleto() }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="cell-main">{{ $pedido->nombreCliente() }}</div>
                                @if ($pedido->cliente)
                                    <div class="cell-sub">{{ $pedido->cliente->codigo() }} · {{ $pedido->cliente->telefono }}</div>
                                @endif
                            </td>
                            <td>
                                <div>{{ $pedido->trabajador?->nombreCompleto() }}</div>
                                <div class="cell-sub">{{ $pedido->trabajador?->rolTexto() }}</div>
                                @include('compartido.surtioPedido', ['pedido' => $pedido, 'entrega' => $surtio[$pedido->idPedido] ?? null])
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $pedido->fechaPedido->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $pedido->fechaPedido->format('h:i a') }}</div>
                            </td>
                            <td class="text-end">{{ $pedido->piezas() }}</td>
                            <td class="text-end text-nowrap fw-semibold text-dark">
                                {{ $dinero($pedido->venta?->total ?? $pedido->total) }}
                                @if ($pedido->estadoPedido === \App\Models\Pedido::CANCELADO)
                                    <div class="cell-sub fw-normal text-wrap">{{ \Illuminate\Support\Str::limit($pedido->observaciones, 50) }}</div>
                                @elseif ((float) $pedido->descuentoTotal > 0 && $vista === 'pendientes')
                                    <div class="cell-sub fw-normal">Con descuento</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalDetallePedido"
                                            data-pedido="{{ json_encode($pedido->datosParaDetalle()) }}"
                                            @if ($vista === 'pendientes' && $puedeCobrar) data-cobrar="{{ \App\Support\Ruta::a('ventas.index', ['pedido' => $pedido->idPedido]) }}" @endif>
                                        Ver
                                    </button>
                                    @if (in_array($vista, ['pendientes', 'almacen'], true))
                                        @if ($puedeCobrar && $vista === 'pendientes')
                                            <a href="{{ \App\Support\Ruta::a('ventas.index', ['pedido' => $pedido->idPedido]) }}" class="btn-app btn-app-primary btn-app-sm">Cobrar</a>
                                        @endif
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalCancelarPedido"
                                                data-url="{{ \App\Support\Ruta::a('ventas.pedidos.cancelar', $pedido) }}"
                                                data-folio="{{ $pedido->folio }}"
                                                data-detalle="{{ $pedido->nombreCliente() }} · {{ $dinero($pedido->total) }} · {{ $pedido->piezas() }} piezas">
                                            Cancelar
                                        </button>
                                    @elseif ($pedido->venta)
                                        <a href="{{ \App\Support\Ruta::a('ventas.ticket', $pedido->venta) }}" class="btn-app btn-app-outline btn-app-sm" data-imprimir>Ticket</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                @if ($hayFiltros)
                                    Ningún pedido coincide con estos filtros.
                                @elseif ($vista === 'pendientes')
                                    No hay pedidos por cobrar. Aparecen aquí cuando el almacenista entrega las piezas a caja.
                                @elseif ($vista === 'almacen')
                                    No hay pedidos en almacén.
                                @else
                                    {{ $vista === 'cobrados' ? 'Todavía no hay pedidos cobrados.' : 'No hay pedidos cancelados.' }}
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacion', ['paginas' => $pedidos, 'nombre' => 'pedidos'])
    </section>
@endsection

@push('modales')
    @include('compartido.modalDetallePedido')
    @include('administrador.ventas.modalCancelarPedido')
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    <script src="{{ asset('javascript/administrador/pedidos.js') }}"></script>
@endpush
