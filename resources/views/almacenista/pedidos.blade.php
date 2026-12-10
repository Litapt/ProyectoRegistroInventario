{{--
    "Pedidos pendientes de surtir" del almacenista (Figma). Lo manda Almacenista\PedidoController@index.
    El vendedor manda lo que pide el cliente → el almacenista junta las piezas ("Ver detalles"
    dice cuántas y dónde están) → "Entregar a caja" → el cajero cobra.
    Pestañas: Pendientes · Completados · Cancelados.
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Pedidos por surtir')

@section('navegacion')
    @include('almacenista.menu', ['activo' => 'pedidos'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    @php
        $otrosFiltros = array_filter(request()->only(['folio', 'cliente', 'trabajador']), fn ($v) => $v !== null && $v !== '');
        $vistas = [
            'pendientes' => 'Pendientes (' . $totales['pendientes'] . ')',
            'completados' => 'Completados (' . $totales['completados'] . ')',
            'cancelados' => 'Cancelados (' . $totales['cancelados'] . ')',
        ];
        $titulos = ['pendientes' => 'Pedidos pendientes de surtir', 'completados' => 'Pedidos completados', 'cancelados' => 'Pedidos cancelados'];
    @endphp

    <a href="{{ route('almacenista.inicio') }}" class="btn-text d-inline-block mb-2">← Volver a la pantalla principal</a>
    <div class="mb-4">
        <h1 class="page-heading m-0">{{ $titulos[$vista] }}</h1>
        <p class="page-description m-0 mt-1">
            {{ $vista === 'pendientes' ? 'Lo que los vendedores mandan para sus clientes: junta las piezas y entrégalas a caja para que las cobren.' : 'Busca por uno o varios datos del pedido.' }}
        </p>
    </div>

    {{-- ---------- Filtros ---------- --}}
    <section class="panel mb-4">
        <form method="get" action="{{ route('almacenista.pedidos.index') }}" class="panel-body">
            @if ($vista !== 'pendientes')
                <input type="hidden" name="ver" value="{{ $vista }}">
            @endif
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-3">
                    <label for="filtroFolio" class="field-label-app">Folio</label>
                    <input type="search" id="filtroFolio" name="folio" value="{{ $filtros['folio'] }}" maxlength="30"
                           class="form-control input-app mayusculas" placeholder="Escribe el folio del pedido">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroCliente" class="field-label-app">Buscar cliente por nombre o teléfono</label>
                    <input type="search" id="filtroCliente" name="cliente" value="{{ $filtros['cliente'] }}" maxlength="60"
                           class="form-control input-app" placeholder="Nombre, teléfono o «público»">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroTrabajador" class="field-label-app">Trabajador</label>
                    <select id="filtroTrabajador" name="trabajador" class="form-select input-app">
                        <option value="">Todos los vendedores</option>
                        @foreach ($trabajadores as $trabajador)
                            <option value="{{ $trabajador->idTrabajador }}" @selected($filtros['trabajador'] === (int) $trabajador->idTrabajador)>{{ $trabajador->nombreCompleto() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-xl-3 d-flex flex-wrap gap-2 justify-content-xl-end">
                    @if ($hayFiltros)
                        <a href="{{ route('almacenista.pedidos.index', $vista !== 'pendientes' ? ['ver' => $vista] : []) }}" class="btn-app btn-app-soft">Limpiar filtros</a>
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
                    <a href="{{ route('almacenista.pedidos.index', $otrosFiltros + ($clave === 'pendientes' ? [] : ['ver' => $clave])) }}"
                       class="vista-ventas-opcion {{ $vista === $clave ? 'is-active' : '' }}" @if ($vista === $clave) aria-current="page" @endif>{{ $texto }}</a>
                @endforeach
            </nav>
            <a href="{{ request()->fullUrl() }}" class="btn-app btn-app-primary btn-app-sm">Recargar</a>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Cliente</th>
                        <th>Trabajador</th>
                        <th>{{ $vista === 'pendientes' ? 'Llegó' : 'Fecha' }}</th>
                        <th class="text-end">Piezas</th>
                        <th>Estado</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pedidos as $pedido)
                        @php
                            $faltan = $pedido->detalles->filter(fn ($d) => !$d->producto || $d->cantidad > $d->producto->existencia)->count();
                            $detalle = [
                                'folio' => $pedido->folio,
                                'fecha' => $pedido->fechaPedido->format('d/m/Y h:i a'),
                                'cliente' => $pedido->nombreCliente(),
                                'datosCliente' => $pedido->cliente ? $pedido->cliente->codigo() . ' · ' . $pedido->cliente->telefono : '',
                                'trabajador' => $pedido->trabajador?->nombreCompleto(),
                                'productos' => $pedido->detalles->map(fn ($d) => [
                                    'codigo' => $d->producto?->codigoInterno,
                                    'nombre' => $d->producto?->nombre ?? 'Producto eliminado',
                                    'imagen' => $d->producto?->urlImagen(),
                                    'cantidad' => $d->cantidad,
                                    'hay' => $d->producto?->existencia ?? 0,
                                    'unidad' => $d->producto?->abreviaturaUnidad() ?? 'pza',
                                    'lugar' => $d->producto?->ubicacion ? implode(' · ', array_filter([$d->producto->ubicacion->zona(), $d->producto->ubicacion->anaquel, $d->producto->ubicacion->rack])) : '',
                                ])->values()->all(),
                                'surtir' => $vista === 'pendientes' && $faltan === 0 ? route('almacenista.pedidos.surtir', $pedido) : null,
                                'faltan' => $faltan,
                            ];
                        @endphp
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">
                                {{ $pedido->folio }}
                                @if ($pedido->venta)
                                    <div class="cell-sub fw-normal">Venta {{ $pedido->venta->folio }}</div>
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
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $pedido->fechaPedido->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $pedido->fechaPedido->format('h:i a') }}</div>
                            </td>
                            <td class="text-end">{{ $pedido->piezas() }}</td>
                            <td>
                                @switch($pedido->estadoPedido)
                                    @case(\App\Models\Pedido::PENDIENTE)
                                        <span class="badge-estado badge-warning">Pendiente</span>
                                        @if ($faltan > 0)
                                            <div class="cell-sub text-danger mt-1">No alcanzan las piezas</div>
                                        @endif
                                        @break
                                    @case(\App\Models\Pedido::SURTIDO)
                                        <span class="badge-estado badge-primary">En caja · por cobrar</span>
                                        @break
                                    @case(\App\Models\Pedido::CONVERTIDA)
                                        <span class="badge-estado badge-ok">Cobrado</span>
                                        @break
                                    @default
                                        <span class="badge-estado badge-danger">Cancelado</span>
                                        <div class="cell-sub text-wrap mt-1">{{ \Illuminate\Support\Str::limit($pedido->observaciones, 50) }}</div>
                                @endswitch
                                @if ($quien = $surtio[$pedido->idPedido] ?? null)
                                    <div class="cell-sub mt-1">Entregó {{ $quien->trabajador?->nombreCompleto() }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    @if ($vista === 'pendientes')
                                        @if ($faltan === 0)
                                            <form method="post" action="{{ route('almacenista.pedidos.surtir', $pedido) }}" class="m-0">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn-app btn-app-primary btn-app-sm">Entregar a caja</button>
                                            </form>
                                        @endif
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalCancelarPedido"
                                                data-url="{{ route('almacenista.pedidos.cancelar', $pedido) }}"
                                                data-folio="{{ $pedido->folio }}"
                                                data-detalle="{{ $pedido->nombreCliente() }} · {{ $pedido->piezas() }} piezas · {{ $pedido->trabajador?->nombreCompleto() }}">
                                            Cancelar
                                        </button>
                                    @endif
                                    <button type="button" class="btn-app btn-app-soft btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalSurtirPedido"
                                            data-pedido="{{ json_encode($detalle, JSON_UNESCAPED_UNICODE) }}">
                                        Ver detalles del pedido
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                @if ($hayFiltros)
                                    Ningún pedido coincide con estos filtros.
                                @elseif ($vista === 'pendientes')
                                    No hay pedidos por surtir. Cuando un vendedor mande uno, aparece aquí.
                                @else
                                    {{ $vista === 'completados' ? 'Todavía no hay pedidos entregados a caja.' : 'No hay pedidos cancelados.' }}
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
    @include('almacenista.modalSurtirPedido')
    @include('vendedor.pedidos.modalCancelar', ['rutaCancelar' => 'almacenista.pedidos.cancelar'])
@endpush

@push('scripts')
    <script src="{{ asset('javascript/vendedor/inicio.js') }}"></script>
    <script src="{{ asset('javascript/almacenista/pedidos.js') }}"></script>
@endpush
