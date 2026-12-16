{{--
    Cajero · "Ventas". Lo manda Cajero\VentaController@consultar (los mismos datos que
    Consultar ventas del administrador) y reusa su ventana de detalle.
    Cambios del sistema, parte 39: aquí el cajero SÓLO CONSULTA sus ventas, su estado y sus detalles.
    No imprime tickets, no abona ni cancela desde esta pantalla (los abonos se hacen en Pedidos → Cobrados;
    las devoluciones las termina en Pedidos → Devoluciones).
    Sólo salen las ventas que hizo ESTE cajero (por eso no hay filtro ni columna de trabajador).
    Cuatro listas separadas: Realizadas · Con saldo · Devoluciones · Canceladas.
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Ventas')

@section('navegacion')
    @include('cajero.menu', ['activo' => 'ventas'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cajero/cajero.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
    @endphp

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
        <div>
            <h1 class="page-heading m-0">Ventas</h1>
        </div>
    </div>

    <section class="panel mb-4">
        <form method="get" action="{{ \App\Support\Ruta::a('ventas.consultar') }}" class="panel-body d-flex flex-column gap-3" id="filtrosVentas">
            <div>
                <h2 class="panel-title m-0">Consultar</h2>
            </div>

            @if ($verCanceladas || $verDevoluciones)
                <input type="hidden" name="ver" value="{{ $verCanceladas ? 'canceladas' : 'devoluciones' }}">
            @endif
            @if ($soloConSaldo)
                <input type="hidden" name="saldo" value="1">
            @endif

            <div class="row g-3">
                <div class="col-md-6 col-xl-2">
                    <label for="filtroFolio" class="field-label-app">Folio</label>
                    <input type="search" id="filtroFolio" name="folio" value="{{ $filtros['folio'] }}" maxlength="30"
                           class="form-control input-app mayusculas" placeholder="Ej. V-2026-…">
                </div>
                <div class="col-md-12 col-xl-6">
                    <label for="filtroCliente" class="field-label-app">Cliente</label>
                    <input type="search" id="filtroCliente" name="cliente" value="{{ $filtros['cliente'] }}" maxlength="60"
                           class="form-control input-app" placeholder="Nombre, teléfono o «público»">
                </div>
                <div class="col-md-6 col-xl-2">
                    <label for="filtroDesde" class="field-label-app">Desde</label>
                    <input type="date" id="filtroDesde" name="desde" value="{{ $filtros['desde']?->format('Y-m-d') }}" class="form-control input-app">
                </div>
                <div class="col-md-6 col-xl-2">
                    <label for="filtroHasta" class="field-label-app">Hasta</label>
                    <input type="date" id="filtroHasta" name="hasta" value="{{ $filtros['hasta']?->format('Y-m-d') }}" class="form-control input-app">
                </div>
                <div class="col-12 d-flex flex-wrap align-items-end justify-content-end gap-3">
                    <button type="button" class="btn-text" id="filtroHoy">Sólo hoy</button>
                    @if ($hayFiltros)
                        <a href="{{ \App\Support\Ruta::a('ventas.consultar', array_filter(['ver' => request('ver'), 'saldo' => $soloConSaldo ? 1 : null])) }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                    @endif
                    <button type="submit" class="btn-app btn-app-primary">{{ $verDevoluciones ? 'Buscar devoluciones' : 'Buscar ventas' }}</button>
                </div>
            </div>
        </form>
    </section>

    <section class="panel">
        @php
            // Los filtros escritos se conservan al cambiar de lista
            $otrosFiltros = array_filter(request()->only(['folio', 'cliente', 'desde', 'hasta']), fn ($v) => $v !== null && $v !== '');
            $listas = [
                ['texto' => 'Realizadas', 'activa' => !$verCanceladas && !$verDevoluciones && !$soloConSaldo, 'params' => []],
                ['texto' => 'Con saldo (' . $totalConSaldo . ')', 'activa' => $soloConSaldo, 'params' => ['saldo' => 1]],
                ['texto' => 'Devoluciones (' . $totalDevoluciones . ')', 'activa' => $verDevoluciones, 'params' => ['ver' => 'devoluciones']],
                ['texto' => 'Canceladas (' . $totalCanceladas . ')', 'activa' => $verCanceladas, 'params' => ['ver' => 'canceladas']],
            ];
        @endphp
        <div class="panel-body pb-0 d-flex flex-column gap-3">
            <nav class="vista-ventas" aria-label="Qué lista ver">
                @foreach ($listas as $lista)
                    <a href="{{ \App\Support\Ruta::a('ventas.consultar', $otrosFiltros + $lista['params']) }}"
                       class="vista-ventas-opcion {{ $lista['activa'] ? 'is-active' : '' }}" @if ($lista['activa']) aria-current="page" @endif>{{ $lista['texto'] }}</a>
                @endforeach
            </nav>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span class="panel-text">
                    @if ($verDevoluciones)
                        {{ number_format($devoluciones->total()) }} {{ $devoluciones->total() === 1 ? 'devolución' : 'devoluciones' }}{{ $hayFiltros ? ' con estos filtros' : '' }}
                    @else
                        {{ number_format($ventas->total()) }} {{ $ventas->total() === 1 ? 'venta' : 'ventas' }}{{ $hayFiltros ? ' con estos filtros' : '' }}
                    @endif
                </span>
                @if ($verDevoluciones)
                    <span class="panel-text">Reembolsado: <strong class="text-dark">{{ $dinero($totalReembolsado) }}</strong></span>
                @elseif (!$verCanceladas)
                    <span class="panel-text">Vendido: <strong class="text-dark">{{ $dinero($totalVendido) }}</strong></span>
                @endif
            </div>
        </div>

        @if ($verDevoluciones)
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Folio</th>
                            <th>Venta</th>
                            <th>Producto</th>
                            <th>Motivo</th>
                            <th>Fecha</th>
                            <th class="text-end">Reembolso</th>
                            <th>Inventario</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($devoluciones as $devolucion)
                            <tr>
                                <td class="text-nowrap fw-semibold text-dark">{{ $devolucion->folio }}</td>
                                <td>
                                    <div class="cell-main text-nowrap">{{ $devolucion->venta?->folio }}</div>
                                    <div class="cell-sub">{{ $devolucion->venta?->nombreCliente() }}</div>
                                </td>
                                <td>
                                    <div>{{ $devolucion->cantidad }} × {{ $devolucion->producto?->nombre }}</div>
                                    <div class="cell-sub">{{ $devolucion->producto?->codigoInterno }}</div>
                                </td>
                                <td>
                                    <div>{{ $devolucion->motivoDe?->nombre }}</div>
                                    @if ($devolucion->comentario)
                                        <div class="cell-sub">{{ \Illuminate\Support\Str::limit($devolucion->comentario, 60) }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <div>{{ $devolucion->fechaSolicitud?->format('d/m/Y') }}</div>
                                    <div class="cell-sub">{{ $devolucion->fechaSolicitud?->format('h:i a') }}</div>
                                </td>
                                <td class="text-end text-nowrap fw-semibold text-dark">{{ $dinero($devolucion->reembolso()) }}</td>
                                <td>
                                    @if ($devolucion->datosPropuestos['regresaInventario'] ?? false)
                                        <span class="badge-estado badge-ok">Regresó</span>
                                    @else
                                        <span class="badge-estado badge-danger">Dañada</span>
                                    @endif
                                    <div class="cell-sub mt-1">Autorizó {{ $devolucion->responsable?->nombreCompleto() }}</div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-muted">
                                    {{ $hayFiltros ? 'Ninguna devolución coincide con estos filtros.' : 'Todavía no hay devoluciones.' }}
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @include('partials.paginacion', ['paginas' => $devoluciones, 'nombre' => 'devoluciones'])
        @else
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Cliente</th>
                        <th>Fecha</th>
                        <th>Pago</th>
                        <th class="text-end">Total</th>
                        <th>Estado</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ventas as $venta)
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $venta->folio }}</td>
                            <td>
                                <div class="cell-main">{{ $venta->nombreCliente() }}</div>
                                @if ($venta->cliente)
                                    <div class="cell-sub">{{ $venta->cliente->codigo() }}</div>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $venta->fechaVenta->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $venta->fechaVenta->format('h:i a') }}</div>
                            </td>
                            <td class="text-muted">
                                <div>{{ $venta->pagos->isEmpty() ? 'Sin pago' : $venta->metodosPagoTexto() }}</div>
                                @if ($venta->tieneSaldo())
                                    {{-- Con el mismo formato que la columna Total --}}
                                    <div class="text-nowrap fw-semibold text-dark">Debe {{ $dinero($venta->saldo()) }}</div>
                                @elseif ($venta->esCredito())
                                    <div class="cell-sub">Crédito liquidado</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap fw-semibold text-dark {{ $venta->estaCancelada() ? 'text-decoration-line-through' : '' }}">
                                {{ $dinero($venta->total) }}
                            </td>
                            <td>
                                @if ($venta->estaCancelada())
                                    <span class="badge-estado badge-danger">Cancelada</span>
                                @else
                                    <span class="badge-estado badge-ok">Completada</span>
                                    @if ($venta->solicitudPendiente)
                                        <div class="cell-sub mt-1" title="Solicitud {{ $venta->solicitudPendiente->folio }}">Edición pendiente</div>
                                    @endif
                                @endif
                                @if ($venta->devoluciones->isNotEmpty())
                                    <a href="{{ \App\Support\Ruta::a('ventas.consultar', ['ver' => 'devoluciones', 'folio' => $venta->folio]) }}" class="cell-sub d-block mt-1">Con devolución ({{ $dinero($venta->devoluciones->sum(fn ($d) => $d->reembolso())) }})</a>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    {{-- Sólo consultar: sin ticket, abono ni cancelar (cambios del sistema, parte 39) --}}
                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalDetalleVenta"
                                            data-venta="{{ json_encode($venta->datosParaDetalle()) }}">
                                        Ver
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                @if ($hayFiltros)
                                    Ninguna venta {{ $verCanceladas ? 'cancelada ' : '' }}coincide con estos filtros.
                                @else
                                    {{ $verCanceladas ? 'No hay ventas canceladas.' : 'Todavía no has registrado ventas.' }}
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacion', ['paginas' => $ventas, 'nombre' => 'ventas'])
        @endif
    </section>
@endsection

@push('modales')
    @include('administrador.ventas.modalDetalleVenta', ['sinImprimir' => true])
@endpush

@push('scripts')
    <script src="{{ asset('javascript/administrador/consultarVentas.js') }}"></script>
@endpush
