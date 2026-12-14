{{--
    "Menú principal · Vendedor" (Figma). Lo manda Vendedor\InicioController.
    SUS pedidos con filtros (folio, cliente, estado, fecha) y sus estados:
    En almacén (lo surte el almacenista) · En caja (por cobrar) · Cobrado · Cancelado.
    Los que siguen en almacén se pueden ver, editar o cancelar.
    De los cobrados puede "Solicitar devolución" (se manda a CAJA: marca los productos del pedido que se
    devuelven, con piezas y motivo) o "Solicitar cancelación" (la decide un gerente o administrador).
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Mis pedidos')

@section('navegacion')
    @include('vendedor.menu', ['activo' => 'pedidos'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cajero/cajero.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $estados = [
            \App\Models\Pedido::PENDIENTE => ['badge-warning', 'En almacén'],
            \App\Models\Pedido::SURTIDO => ['badge-primary', 'En caja · por cobrar'],
            \App\Models\Pedido::CONVERTIDA => ['badge-ok', 'Cobrado'],
            \App\Models\Pedido::CANCELADO => ['badge-danger', 'Cancelado'],
        ];
    @endphp

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <div class="field-help text-uppercase">Menú principal</div>
            <h1 class="page-heading m-0">Bienvenido, {{ auth()->user()->nombres }}</h1>
            <p class="page-description m-0 mt-1">Tus pedidos, con su estado, sus productos y el precio de venta.</p>
        </div>
        <div class="d-flex flex-column align-items-end gap-2">
            <span class="page-description text-capitalize">{{ now()->locale('es')->isoFormat('dddd, D [de] MMMM [de] YYYY') }}</span>
            <a href="{{ route('vendedor.pedidos.create') }}" class="btn-app btn-app-primary">Registrar nuevo pedido</a>
        </div>
    </div>

    @if ($pedidoGuardado)
        <div class="notice notice-ok mb-4">
            <div class="notice-title">Pedido {{ $pedidoGuardado->folio }} en almacén · {{ $dinero($pedidoGuardado->total) }}</div>
            <div class="notice-text">{{ $pedidoGuardado->nombreCliente() }} · El almacenista junta las piezas y las entrega a caja. Dile al cliente que pase a caja con el folio {{ $pedidoGuardado->folio }}.</div>
        </div>
    @endif

    {{-- ---------- Filtros ---------- --}}
    <section class="panel mb-4">
        <form method="get" action="{{ route('vendedor.inicio') }}" class="panel-body d-flex flex-column gap-3">
            <div>
                <h2 class="panel-title m-0">Pedidos</h2>
                <p class="panel-text m-0 mt-1">Puedes combinar los filtros para afinar tu consulta.</p>
            </div>
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-2">
                    <label for="filtroFolio" class="field-label-app">Folio</label>
                    <input type="search" id="filtroFolio" name="folio" value="{{ $filtros['folio'] }}" maxlength="30"
                           class="form-control input-app mayusculas" placeholder="Folio del pedido">
                </div>
                <div class="col-md-6 col-xl-4">
                    <label for="filtroCliente" class="field-label-app">Cliente</label>
                    <input type="search" id="filtroCliente" name="cliente" value="{{ $filtros['cliente'] }}" maxlength="60"
                           class="form-control input-app" placeholder="Nombre, teléfono o «público»">
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroEstado" class="field-label-app">Estado del pedido</label>
                    <select id="filtroEstado" name="estado" class="form-select input-app">
                        <option value="">Todos los estados</option>
                        <option value="pendientes" @selected($filtros['estado'] === 'pendientes')>En almacén</option>
                        <option value="encaja" @selected($filtros['estado'] === 'encaja')>En caja · por cobrar</option>
                        <option value="cobrados" @selected($filtros['estado'] === 'cobrados')>Cobrado</option>
                        <option value="cancelados" @selected($filtros['estado'] === 'cancelados')>Cancelado</option>
                    </select>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroFecha" class="field-label-app">Fecha del pedido</label>
                    <input type="date" id="filtroFecha" name="fecha" value="{{ $filtros['fecha']?->format('Y-m-d') }}" class="form-control input-app">
                </div>
                <div class="col-12 d-flex flex-wrap justify-content-end gap-2">
                    @if ($hayFiltros)
                        <a href="{{ route('vendedor.inicio') }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                    @endif
                    <button type="submit" class="btn-app btn-app-primary">Buscar pedido</button>
                </div>
            </div>
        </form>
    </section>

    {{-- ---------- Lista ---------- --}}
    <section class="panel">
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Cliente</th>
                        <th>Fecha de pedido</th>
                        <th>Cobrado</th>
                        <th class="text-end">Total</th>
                        <th>Observaciones</th>
                        <th>Estado</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($pedidos as $pedido)
                        @php
                            [$clase, $texto] = $estados[$pedido->estadoPedido] ?? ['badge-ok', $pedido->estadoPedido];
                            $pendiente = $pedido->estadoPedido === \App\Models\Pedido::PENDIENTE;
                            $venta = $pedido->venta;
                            if ($venta?->estaCancelada()) {
                                [$clase, $texto] = ['badge-danger', 'Venta cancelada'];
                            }
                            $esperando = $venta ? ($pendientesPorVenta[$venta->idVenta] ?? collect()) : collect();
                            $puedePedir = $venta && !$venta->estaCancelada();
                            // Sin las piezas que ya están en una devolución esperando en caja
                            $paraDevolver = $puedePedir && !$venta->tieneSaldo() ? $venta->datosParaDevolucion(true) : null;
                            // Pasado el plazo de Configuración (30 días si no se ha cambiado) ya no se puede pedir
                            $enPlazo = $venta?->dentroDelPlazo() ?? false;
                            $fueraDePlazo = 'Pasaron más de ' . \App\Models\Venta::diasParaDevolver() . ' días desde la venta';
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
                            <td class="text-nowrap">
                                <div>{{ $pedido->fechaPedido->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $pedido->fechaPedido->format('h:i a') }}</div>
                            </td>
                            <td class="text-nowrap text-muted">
                                {{ $pedido->venta ? $pedido->venta->fechaVenta->format('d/m/Y h:i a') : '—' }}
                            </td>
                            <td class="text-end text-nowrap fw-semibold text-dark">{{ $dinero($pedido->venta?->total ?? $pedido->total) }}</td>
                            <td class="small">
                                @if ($pedido->estadoPedido === \App\Models\Pedido::CANCELADO)
                                    {{ \Illuminate\Support\Str::limit($pedido->observaciones, 60) }}
                                @elseif ($pedido->venta?->tieneSaldo())
                                    <span class="saldo-pendiente">Pago a crédito · debe {{ $dinero($pedido->venta->saldo()) }}</span>
                                @elseif ((float) $pedido->descuentoTotal > 0)
                                    Descuento de {{ $dinero($pedido->descuentoTotal) }}
                                @endif
                            </td>
                            <td>
                                <span class="badge-estado {{ $clase }}">{{ $texto }}</span>
                                @foreach ($esperando as $solicitud)
                                    <div class="cell-sub mt-1">{{ $solicitud->tipoTexto() }} solicitada ({{ $solicitud->folio }})</div>
                                @endforeach
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalDetallePedido"
                                            data-pedido="{{ json_encode($pedido->datosParaDetalle()) }}"
                                            @if ($pendiente) data-editar="{{ route('vendedor.pedidos.edit', $pedido) }}" @endif>
                                        Ver
                                    </button>
                                    @if ($pendiente)
                                        <a href="{{ route('vendedor.pedidos.edit', $pedido) }}" class="btn-app btn-app-outline btn-app-sm">Editar</a>
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalCancelarPedido"
                                                data-url="{{ route('vendedor.pedidos.cancelar', $pedido) }}"
                                                data-folio="{{ $pedido->folio }}"
                                                data-detalle="{{ $pedido->nombreCliente() }} · {{ $dinero($pedido->total) }} · {{ $pedido->piezas() }} piezas">
                                            Cancelar
                                        </button>
                                    @elseif ($puedePedir)
                                        @if ($paraDevolver && count($paraDevolver['renglones']) > 0)
                                            <button type="button" class="btn-app btn-app-soft btn-app-sm" @disabled(!$enPlazo) @unless ($enPlazo) title="{{ $fueraDePlazo }}" @endunless
                                                    data-bs-toggle="modal" data-bs-target="#modalSolicitarDevolucion"
                                                    data-url="{{ route('vendedor.ventas.devolucion', $venta) }}"
                                                    data-devolucion="{{ json_encode($paraDevolver) }}">
                                                Solicitar devolución
                                            </button>
                                        @endif
                                        @unless ($esperando->contains('tipoSolicitud', \App\Models\Solicitud::CANCELAR_VENTA))
                                            <button type="button" class="btn-app btn-app-outline btn-app-sm text-danger" @disabled(!$enPlazo) @unless ($enPlazo) title="{{ $fueraDePlazo }}" @endunless
                                                    data-bs-toggle="modal" data-bs-target="#modalCancelarVenta"
                                                    data-url="{{ route('vendedor.ventas.cancelar', $venta) }}"
                                                    data-folio="{{ $venta->folio }}"
                                                    data-detalle="{{ $venta->nombreCliente() }} · {{ $dinero($venta->total) }} · {{ $venta->fechaVenta->format('d/m/Y h:i a') }}">
                                                Solicitar cancelación
                                            </button>
                                        @endunless
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                {{ $hayFiltros ? 'Ningún pedido coincide con estos filtros.' : 'Todavía no has registrado pedidos.' }}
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
    @include('vendedor.pedidos.modalCancelar')
    {{-- Devolución: varios productos, se manda a caja. Cancelación: la misma ventana de Ventas, como SOLICITUD --}}
    @include('vendedor.modalDevolucion')
    @include('administrador.ventas.modalCancelarVenta', ['comoSolicitud' => true])
@endpush

@push('scripts')
    <script src="{{ asset('javascript/vendedor/inicio.js') }}"></script>
    <script src="{{ asset('javascript/administrador/consultarVentas.js') }}"></script>
    <script src="{{ asset('javascript/vendedor/devolucion.js') }}"></script>
@endpush
