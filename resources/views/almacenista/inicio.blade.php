{{--
    "Menú principal · Almacenista" (Figma): el inventario. Lo manda Almacenista\InicioController.
    Filtros combinables (formulario GET: quedan en la dirección) y la tabla de piezas con su
    ubicación (zona, anaquel y rack). "Ver stock bajo" deja sólo las que están en o bajo su mínimo.
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Inventario')
@section('claseContenido', 'contenido-ancho')

@section('navegacion')
    @include('almacenista.menu', ['activo' => 'inventario'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    @php
        $precio = fn ($cantidad) => \App\Models\Producto::formatoPrecio($cantidad);
        $conservar = request()->except(['ver', 'page']);
        $valor = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    @endphp

    @php
        $pedidosPendientes = $pedidosPorSurtir;
    @endphp
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <div class="field-help text-uppercase">Menú principal</div>
            <h1 class="page-heading m-0">Bienvenido, {{ auth()->user()->nombres }}</h1>
            <p class="page-description m-0 mt-1">Encuentra piezas y consulta sus existencias, precios y ubicación.</p>
            <p class="field-help m-0 mt-1">{{ ucfirst(now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY')) }}</p>
        </div>
        {{-- Grande y naranja cuando hay pedidos esperando (el número se actualiza solo: avisoPedidos.js) --}}
        <a href="{{ route('almacenista.pedidos.index') }}" class="boton-pedidos {{ $pedidosPendientes > 0 ? 'hay-pedidos' : '' }}" data-boton-pedidos>
            <span class="boton-pedidos-numero" data-boton-pedidos-numero>{{ $pedidosPendientes }}</span>
            <span>
                <span class="boton-pedidos-texto d-block" data-boton-pedidos-texto>{{ $pedidosPendientes === 1 ? 'pedido pendiente' : 'pedidos pendientes' }}</span>
                <span class="boton-pedidos-sub d-block">Ver pedidos por surtir →</span>
            </span>
        </a>
    </div>

    {{-- ---------- Filtros ---------- --}}
    <section class="panel mb-4">
        <form method="get" action="{{ route('almacenista.inicio') }}" class="panel-body d-flex flex-column gap-3">
            @if ($stockBajo)
                <input type="hidden" name="ver" value="stock-bajo">
            @endif

            <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div>
                    <h2 class="panel-title m-0">Inventario</h2>
                    <p class="panel-text m-0 mt-1">Busca por uno o varios datos de la pieza.</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    {{-- "Pedidos pendientes" se movió arriba, junto a «Bienvenido» (grande y naranja) --}}
                    <a href="{{ route('almacenista.productos.create') }}" class="btn-app btn-app-primary">Registrar nuevo producto</a>
                    <a href="{{ route('almacenista.ajustes.index') }}" class="btn-app btn-app-outline">Registrar ajuste de stock</a>
                    <a href="{{ route('almacenista.alertas.incidencias') }}" class="btn-app btn-app-outline">Administración de incidencias ({{ $incidenciasAbiertas }})</a>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6 col-xl">
                    <label for="filtroBuscar" class="field-label-app">ID, nombre o descripción</label>
                    <input type="search" id="filtroBuscar" name="buscar" value="{{ $filtros['buscar'] }}" maxlength="100"
                           class="form-control input-app" placeholder="Escribe el dato de la pieza">
                </div>
                <div class="col-md-6 col-xl">
                    <label for="filtroMarca" class="field-label-app">Marca</label>
                    <select id="filtroMarca" name="marca" class="form-select input-app">
                        <option value="">Todas las marcas</option>
                        @foreach ($marcas as $marca)
                            <option value="{{ $marca->idMarca }}" @selected($filtros['marca'] === $marca->idMarca)>{{ $marca->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 col-xl">
                    <label for="filtroZona" class="field-label-app">Ubicación</label>
                    <select id="filtroZona" name="zona" class="form-select input-app">
                        <option value="">Todas las ubicaciones</option>
                        @foreach ($zonas as $zona)
                            <option value="{{ $zona }}" @selected($filtros['zona'] === $zona)>{{ $zona }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <label for="filtroAnaquel" class="field-label-app">Anaquel</label>
                    <input type="search" id="filtroAnaquel" name="anaquel" value="{{ $filtros['anaquel'] }}" maxlength="20"
                           class="form-control input-app mayusculas" placeholder="Ej. A-01">
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <label for="filtroRack" class="field-label-app">Rack</label>
                    <input type="search" id="filtroRack" name="rack" value="{{ $filtros['rack'] }}" maxlength="20"
                           class="form-control input-app mayusculas" placeholder="Ej. R-01">
                </div>
            </div>

            <div class="row g-3">
                <div class="col-6 col-xl">
                    <label for="filtroCompraDesde" class="field-label-app">Precio de compra desde (MXN)</label>
                    <input type="number" id="filtroCompraDesde" name="compraDesde" value="{{ $valor($filtros['compraDesde']) }}" min="0" step="0.01"
                           class="form-control input-app" placeholder="0.00">
                </div>
                <div class="col-6 col-xl">
                    <label for="filtroCompraHasta" class="field-label-app">Precio de compra hasta (MXN)</label>
                    <input type="number" id="filtroCompraHasta" name="compraHasta" value="{{ $valor($filtros['compraHasta']) }}" min="0" step="0.01"
                           class="form-control input-app" placeholder="Sin máximo">
                </div>
                <div class="col-6 col-xl">
                    <label for="filtroVentaDesde" class="field-label-app">Precio de venta desde (MXN)</label>
                    <input type="number" id="filtroVentaDesde" name="ventaDesde" value="{{ $valor($filtros['ventaDesde']) }}" min="0" step="0.01"
                           class="form-control input-app" placeholder="0.00">
                </div>
                <div class="col-6 col-xl">
                    <label for="filtroVentaHasta" class="field-label-app">Precio de venta hasta (MXN)</label>
                    <input type="number" id="filtroVentaHasta" name="ventaHasta" value="{{ $valor($filtros['ventaHasta']) }}" min="0" step="0.01"
                           class="form-control input-app" placeholder="Sin máximo">
                </div>
                <div class="col-6 col-xl">
                    <label for="filtroStockMinimo" class="field-label-app">Stock mínimo</label>
                    <input type="number" id="filtroStockMinimo" name="stockMinimo" value="{{ $valor($filtros['stockMinimo']) }}" min="0" step="1"
                           class="form-control input-app" placeholder="Ej. 10">
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-end gap-2">
                @if ($hayFiltros)
                    <a href="{{ route('almacenista.inicio', $stockBajo ? ['ver' => 'stock-bajo'] : []) }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                @endif
                <button type="submit" class="btn-app btn-app-primary">Buscar piezas</button>
            </div>
        </form>
    </section>

    {{-- ---------- Lista ---------- --}}
    <section class="panel">
        <div class="panel-body pb-0 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <p class="panel-text m-0">Puedes combinar los filtros para afinar tu consulta.</p>
            @if ($stockBajo)
                <a href="{{ route('almacenista.inicio', $conservar) }}" class="btn-app btn-app-soft btn-app-sm">Ver todo el inventario</a>
            @else
                <a href="{{ route('almacenista.inicio', $conservar + ['ver' => 'stock-bajo']) }}" class="btn-app btn-app-outline btn-app-sm">Ver stock bajo ({{ $totalStockBajo }})</a>
            @endif
        </div>

        <div class="table-responsive">
            <table class="data-table tabla-inventario">
                <thead>
                    <tr>
                        <th>ID de pieza</th>
                        <th>Imagen</th>
                        <th>Nombre de la pieza</th>
                        <th>Marca</th>
                        <th>Descripción</th>
                        <th class="text-end">Compra (MXN)</th>
                        <th class="text-end">Venta (MXN)</th>
                        <th class="text-end">Stock</th>
                        <th class="text-end">Stock mínimo</th>
                        <th>Ubicación</th>
                        <th>Anaquel</th>
                        <th>Rack</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($productos as $producto)
                        @php
                            $bajo = $producto->existencia <= $producto->stockMinimoEfectivo();
                        @endphp
                        <tr>
                            <td class="text-muted small text-nowrap">{{ $producto->codigoInterno }}</td>
                            <td class="celda-foto">@include('compartido.fotoProducto', ['producto' => $producto])</td>
                            <td class="cell-main">{{ $producto->nombre }}</td>
                            <td>{{ $producto->marca?->nombre }}</td>
                            <td class="text-muted small celda-descripcion">{{ \Illuminate\Support\Str::limit($producto->descripcion, 80) ?: '—' }}</td>
                            <td class="text-end text-nowrap">{{ $precio($producto->precioCompraActual) }}</td>
                            <td class="text-end text-nowrap text-dark">{{ $precio($producto->precioVentaActual) }}</td>
                            <td class="text-end">
                                @if ($bajo)
                                    <span class="badge-estado {{ $producto->existencia === 0 ? 'badge-danger' : 'badge-warning' }}">{{ $producto->existencia }} {{ $producto->abreviaturaUnidad() }}</span>
                                @else
                                    {{ $producto->existencia }} <span class="text-muted small">{{ $producto->abreviaturaUnidad() }}</span>
                                @endif
                            </td>
                            <td class="text-end">
                                {{ $producto->stockMinimoEfectivo() }}
                                @if ($producto->stockMinimo === null)
                                    <div class="cell-sub">general</div>
                                @endif
                            </td>
                            <td class="text-muted text-nowrap">{{ $producto->ubicacion?->zona() ?: '—' }}</td>
                            <td class="text-nowrap">{{ $producto->ubicacion?->anaquel ?? '—' }}</td>
                            <td class="text-nowrap">{{ $producto->ubicacion?->rack ?? '—' }}</td>
                            <td>
                                @php
                                    $espera = $pendientes[$producto->idProducto] ?? null;
                                @endphp
                                <div class="opciones-pieza">
                                    @if ($espera)
                                        {{-- Mientras espera autorización no se puede editar ni eliminar --}}
                                        <a href="{{ route('almacenista.solicitudes.index', ['estado' => 'pendientes']) }}"
                                           class="badge-estado badge-warning text-decoration-none text-nowrap text-center opciones-pieza-completo"
                                           title="Solicitud {{ $espera->folio }}">{{ $espera->tipoTexto() }} pendiente</a>
                                    @else
                                        <a href="{{ route('almacenista.productos.edit', $producto) }}" class="btn-app btn-app-outline btn-app-sm">Editar</a>
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalEliminarProducto"
                                                data-url="{{ route('almacenista.productos.eliminar', $producto) }}"
                                                data-nombre="{{ $producto->nombre }}" data-codigo="{{ $producto->codigoInterno }}">
                                            Eliminar
                                        </button>
                                    @endif
                                    <a href="{{ route('almacenista.productos.ajuste', $producto) }}" class="btn-app btn-app-soft btn-app-sm">Ajustar stock</a>
                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalIncidenciaPieza"
                                            data-url="{{ route('almacenista.productos.incidencia', $producto) }}"
                                            data-nombre="{{ $producto->nombre }}" data-codigo="{{ $producto->codigoInterno }}"
                                            data-existencia="{{ $producto->existencia }}">
                                        Incidencia
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="text-center py-5 text-muted">
                                @if ($hayFiltros || $stockBajo)
                                    Ninguna pieza coincide con estos filtros.
                                @else
                                    Todavía no hay productos. Usa «Registrar nuevo producto» para agregar el primero.
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacion', ['paginas' => $productos, 'nombre' => 'piezas'])
    </section>
@endsection

@push('modales')
    @include('almacenista.productos.modalEliminar')
    @include('almacenista.productos.modalIncidencia')
    @if ($guardada = session('solicitudGuardada'))
        @include('almacenista.modalSolicitudGuardada', ['guardada' => $guardada])
    @endif
@endpush

@push('scripts')
    <script src="{{ asset('javascript/almacenista/pasos.js') }}"></script>
    <script src="{{ asset('javascript/almacenista/inventario.js') }}"></script>
@endpush
