{{--
    "Solicitudes" (opción del menú lateral; antes era una pestaña de Ventas: cambios del sistema, parte seis).
    Lo que otros piden y un gerente o administrador decide:
      - Editar venta (se mandó sin autorización en el momento),
      - Cancelar venta (la pide el vendedor).
    Las devoluciones que pide el vendedor se terminan en CAJA: aquí sólo se ven en "Ver resueltas".
    Aceptar = se hace lo que se pidió. Rechazar = la venta no cambia (y quien la pidió ve la respuesta).
    Filtros (cambios del sistema, parte 39): folio de la solicitud, quién la hizo y estado.
    Con un estado elegido se busca entre pendientes y resueltas a la vez.
    Arriba: «Ventas | Productos» (parte 42). «Productos» abre las solicitudes de cambios en productos
    (administrador/productos/solicitudes) sin salir de «Solicitudes».
    Todo lo manda Administrador\SolicitudVentaController@index.
--}}
@extends('layouts.panel')

@section('titulo', 'Solicitudes de ventas')
@section('menu', 'solicitudes')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $nombreCliente = fn ($id) => $id ? ($clientes[$id]?->nombre() ?? 'Cliente #' . $id) : 'Público en general';
        // Los filtros escritos se conservan al cambiar de pestaña
        $filtrosActivos = array_filter($filtros, fn ($v) => $v !== '' && $v !== 0);
        $sinEstado = array_diff_key($filtrosActivos, ['estado' => true]);
        $estados = [
            \App\Models\Solicitud::PENDIENTE => 'Pendientes',
            \App\Models\Solicitud::APROBADA => 'Aceptadas',
            \App\Models\Solicitud::RECHAZADA => 'Rechazadas',
        ];
    @endphp

    <div class="mb-3">
        <h1 class="page-heading m-0">Solicitudes</h1>
    </div>

    {{-- Ventas | Productos: las dos clases de solicitudes desde el mismo lugar (cambios del sistema, parte 42) --}}
    <nav class="vista-ventas mb-3" aria-label="Clase de solicitudes" id="claseSolicitudes">
        <a href="{{ \App\Support\Ruta::a('ventas.solicitudes') }}" class="vista-ventas-opcion is-active">Ventas</a>
        <a href="{{ \App\Support\Ruta::a('productos.solicitudes', ['desde' => 'solicitudes']) }}" class="vista-ventas-opcion">Productos{{ $pendientesProductos > 0 ? ' (' . $pendientesProductos . ')' : '' }}</a>
    </nav>

    <section class="panel mb-4">
        <form method="get" action="{{ \App\Support\Ruta::a('ventas.solicitudes') }}" class="panel-body d-flex flex-column gap-3" id="filtrosSolicitudes">
            <div>
                <h2 class="panel-title m-0">Buscar</h2>
            </div>
            @if ($tipo !== '')
                <input type="hidden" name="tipo" value="{{ $tipo }}">
            @endif
            @if ($verResueltas && $filtros['estado'] === '')
                <input type="hidden" name="ver" value="resueltas">
            @endif

            <div class="row g-3">
                <div class="col-md-4">
                    <label for="filtroFolio" class="field-label-app">Folio de la solicitud</label>
                    <input type="search" id="filtroFolio" name="folio" value="{{ $filtros['folio'] }}" maxlength="30"
                           class="form-control input-app mayusculas" placeholder="Ej. SOL-2026-…">
                </div>
                <div class="col-md-4">
                    <label for="filtroTrabajador" class="field-label-app">Solicitado por</label>
                    <select id="filtroTrabajador" name="trabajador" class="form-select input-app">
                        <option value="">Todos los trabajadores</option>
                        @foreach ($trabajadores as $quien)
                            <option value="{{ $quien->idTrabajador }}" @selected($filtros['trabajador'] === (int) $quien->idTrabajador)>{{ $quien->nombreCompleto() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label for="filtroEstado" class="field-label-app">Estado</label>
                    <select id="filtroEstado" name="estado" class="form-select input-app">
                        <option value="">Todos</option>
                        @foreach ($estados as $clave => $texto)
                            <option value="{{ $clave }}" @selected($filtros['estado'] === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 d-flex flex-wrap align-items-end justify-content-end gap-3">
                    @if ($hayFiltros)
                        <a href="{{ \App\Support\Ruta::a('ventas.solicitudes', array_filter(['tipo' => $tipo ?: null])) }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                    @endif
                    <button type="submit" class="btn-app btn-app-primary">Buscar solicitudes</button>
                </div>
            </div>
        </form>
    </section>

    <section class="panel">
        <div class="panel-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h2 class="panel-title m-0">{{ $soloDevoluciones ? 'Devoluciones' : ($filtros['estado'] !== '' ? 'Solicitudes ' . mb_strtolower($estados[$filtros['estado']]) : ($verResueltas ? 'Solicitudes resueltas' : 'Solicitudes pendientes')) }}</h2>
            </div>
            @php
                // "Devoluciones" siempre se puede consultar (todas, pendientes en caja y resueltas)
                $tipos = ['' => 'Todas', \App\Models\Solicitud::EDITAR_VENTA => 'Editar venta', \App\Models\Solicitud::CANCELAR_VENTA => 'Cancelaciones', \App\Models\Solicitud::DEVOLUCION => 'Devoluciones'];
            @endphp
            <nav class="vista-ventas w-100 order-last" aria-label="Tipo de solicitud">
                @foreach ($tipos as $clave => $texto)
                    @php
                        $esDevoluciones = $clave === \App\Models\Solicitud::DEVOLUCION;
                        $cuantas = $esDevoluciones ? $devolucionesEnCaja : ($clave === '' ? $totalPendientes : (int) ($pendientesPorTipo[$clave] ?? 0));
                        $etiqueta = $esDevoluciones
                            ? ($cuantas > 0 ? " ({$cuantas} en caja)" : '')
                            : (!$verResueltas && $cuantas > 0 ? " ({$cuantas})" : '');
                    @endphp
                    <a href="{{ \App\Support\Ruta::a('ventas.solicitudes', array_filter(['ver' => $verResueltas && !$esDevoluciones && $filtros['estado'] === '' ? 'resueltas' : null, 'tipo' => $clave ?: null]) + $filtrosActivos) }}"
                       class="vista-ventas-opcion {{ $tipo === $clave ? 'is-active' : '' }}">{{ $texto }}{{ $etiqueta }}</a>
                @endforeach
            </nav>
            @if ($soloDevoluciones || $filtros['estado'] !== '')
                {{-- Aquí ya salen todas o las del estado elegido: no hace falta "Ver resueltas" --}}
            @elseif ($verResueltas)
                <a href="{{ \App\Support\Ruta::a('ventas.solicitudes', array_filter(['tipo' => $tipo ?: null]) + $sinEstado) }}" class="btn-text">Ver pendientes ({{ $totalPendientes }})</a>
            @else
                <a href="{{ \App\Support\Ruta::a('ventas.solicitudes', array_filter(['ver' => 'resueltas', 'tipo' => $tipo ?: null]) + $sinEstado) }}" class="btn-text">Ver resueltas</a>
            @endif
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Tipo</th>
                        <th>Venta</th>
                        <th>Solicitado por</th>
                        <th>Fecha de solicitud</th>
                        <th>Qué se pide</th>
                        <th class="text-end">Monto</th>
                        <th>Estado</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($solicitudes as $solicitud)
                        @php
                            $p = $solicitud->datosPropuestos ?? [];
                            $antes = collect($p['antes']['productos'] ?? [])->pluck('cantidad', 'id');
                            $despues = collect($p['productos'] ?? [])->pluck('cantidad', 'id');
                            $ids = $antes->keys()->merge($despues->keys())->unique();
                            $cambioCliente = (int) ($p['cliente'] ?? 0) !== (int) ($p['antes']['cliente'] ?? 0);
                            $esEdicion = $solicitud->tipoSolicitud === \App\Models\Solicitud::EDITAR_VENTA;
                            $esDevolucion = $solicitud->tipoSolicitud === \App\Models\Solicitud::DEVOLUCION;
                        @endphp
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $solicitud->folio }}</td>
                            <td class="text-nowrap">{{ $solicitud->tipoTexto() }}</td>
                            <td class="text-nowrap">
                                <div>{{ $solicitud->venta?->folio }}</div>
                                <div class="cell-sub">{{ $solicitud->venta?->nombreCliente() }}</div>
                            </td>
                            <td>
                                <div>{{ $solicitud->solicitante?->nombreCompleto() }}</div>
                                <div class="cell-sub">{{ $solicitud->solicitante?->rolTexto() }}</div>
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $solicitud->fechaSolicitud->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $solicitud->fechaSolicitud->format('h:i a') }}</div>
                            </td>
                            <td style="max-width: 260px">
                                @if ($esEdicion)
                                    <span class="text-muted">{{ $solicitud->motivo }}</span>
                                @elseif ($esDevolucion)
                                    <div class="text-dark">{{ $solicitud->cantidad }} × {{ $solicitud->producto?->nombre }}</div>
                                    <div class="cell-sub">{{ $solicitud->motivoDe?->nombre }} · {{ ($p['regresaInventario'] ?? true) ? 'regresa al inventario' : 'llegó dañada' }}</div>
                                @else
                                    <div class="text-dark">Cancelar toda la venta</div>
                                    <div class="cell-sub">{{ $solicitud->motivoDe?->nombre }}</div>
                                @endif
                                @if (!$esEdicion && $solicitud->comentario)
                                    <div class="cell-sub">«{{ \Illuminate\Support\Str::limit($solicitud->comentario, 80) }}»</div>
                                @endif
                                @if (!$esEdicion && $solicitud->respuesta())
                                    <div class="cell-sub">Respuesta: {{ $solicitud->respuesta() }}</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap">
                                @if ($esEdicion)
                                    <div class="cell-sub">{{ $dinero($p['antes']['total'] ?? 0) }} →</div>
                                    <div class="fw-semibold text-dark">{{ $dinero($p['total'] ?? 0) }}</div>
                                @elseif ($esDevolucion)
                                    <div class="cell-sub">Reembolso</div>
                                    <div class="fw-semibold text-dark">{{ $dinero($solicitud->reembolso()) }}</div>
                                @else
                                    <div class="cell-sub">Total de la venta</div>
                                    <div class="fw-semibold text-dark">{{ $dinero($solicitud->venta?->total ?? 0) }}</div>
                                @endif
                            </td>
                            <td>
                                @if ($solicitud->estado === \App\Models\Solicitud::PENDIENTE && $esDevolucion)
                                    <span class="badge-estado badge-warning">Esperando en caja</span>
                                @elseif ($solicitud->estado === \App\Models\Solicitud::PENDIENTE)
                                    <span class="badge-estado badge-warning">Pendiente</span>
                                @elseif ($solicitud->estado === \App\Models\Solicitud::APROBADA)
                                    <span class="badge-estado badge-ok">Aceptada</span>
                                @else
                                    <span class="badge-estado badge-danger">Rechazada</span>
                                @endif
                                @if ($solicitud->responsable)
                                    <div class="cell-sub mt-1">{{ $solicitud->responsable->nombreCompleto() }} · {{ $solicitud->fechaResolucion?->format('d/m/Y h:i a') }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    @if ($esEdicion)
                                        <button type="button" class="btn-app btn-app-outline btn-app-sm" data-bs-toggle="collapse"
                                                data-bs-target="#cambios{{ $solicitud->idSolicitud }}" aria-expanded="false">
                                            Ver cambios
                                        </button>
                                    @endif
                                    @if ($esDevolucion && $solicitud->estado === \App\Models\Solicitud::APROBADA)
                                        <a href="{{ \App\Support\Ruta::a('ventas.devolucion.comprobante', $solicitud) }}" class="btn-app btn-app-outline btn-app-sm" data-imprimir>Comprobante</a>
                                    @endif
                                    @if ($solicitud->estaPendiente() && in_array($solicitud->tipoSolicitud, \App\Models\Solicitud::QUE_DECIDE_UN_SUPERIOR, true))
                                        <button type="button" class="btn-app btn-app-primary btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalConfirmar"
                                                data-confirmar-url="{{ \App\Support\Ruta::a('ventas.solicitudes.aprobar', $solicitud) }}"
                                                data-confirmar-metodo="PATCH"
                                                data-confirmar-titulo="¿Aceptar {{ $solicitud->folio }}?"
                                                data-confirmar-texto="{{ match ($solicitud->tipoSolicitud) {
                                                    \App\Models\Solicitud::DEVOLUCION => 'Se registra la devolución: se regresan ' . $dinero($solicitud->reembolso()) . ' al cliente' . (($p['regresaInventario'] ?? true) ? ' y las piezas vuelven al inventario.' : '.'),
                                                    \App\Models\Solicitud::CANCELAR_VENTA => 'La venta ' . $solicitud->venta?->folio . ' se cancela y sus piezas regresan al inventario.',
                                                    default => 'La venta ' . $solicitud->venta?->folio . ' y el inventario cambiarán como dice «Ver cambios».',
                                                } }}"
                                                data-confirmar-boton="Aceptar solicitud">
                                            Aceptar
                                        </button>
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalRechazar"
                                                data-url="{{ \App\Support\Ruta::a('ventas.solicitudes.rechazar', $solicitud) }}"
                                                data-folio="{{ $solicitud->folio }}">
                                            Rechazar
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @if ($esEdicion)
                        <tr class="collapse" id="cambios{{ $solicitud->idSolicitud }}">
                            <td colspan="9" class="bg-light">
                                <div class="d-flex flex-column gap-2 py-2">
                                    <div>
                                        <span class="field-help">Cliente:</span>
                                        @if ($cambioCliente)
                                            <span class="cambio-menos">{{ $nombreCliente($p['antes']['cliente'] ?? null) }}</span> →
                                            <span class="cambio-mas">{{ $nombreCliente($p['cliente'] ?? null) }}</span>
                                        @else
                                            {{ $nombreCliente($p['cliente'] ?? null) }} (sin cambio)
                                        @endif
                                    </div>
                                    @if (isset($p['descuento']))
                                        <div>
                                            <span class="field-help">Descuento:</span>
                                            @if (abs((float) $p['descuento'] - (float) ($p['antes']['descuento'] ?? 0)) >= 0.005)
                                                <span class="cambio-menos">{{ (float) ($p['antes']['descuento'] ?? 0) }} %</span> →
                                                <span class="cambio-mas">{{ (float) $p['descuento'] }} %</span>
                                            @else
                                                {{ (float) $p['descuento'] }} % (sin cambio)
                                            @endif
                                        </div>
                                    @endif
                                    <table class="table table-sm mb-0" style="max-width: 640px">
                                        <thead>
                                            <tr><th>Producto</th><th class="text-end">Antes</th><th class="text-end">Después</th><th></th></tr>
                                        </thead>
                                        <tbody>
                                            @foreach ($ids as $id)
                                                @php
                                                    $a = (int) ($antes[$id] ?? 0);
                                                    $d = (int) ($despues[$id] ?? 0);
                                                @endphp
                                                <tr>
                                                    <td>{{ $productos[$id]?->codigoInterno }} · {{ $productos[$id]?->nombre ?? 'Producto #' . $id }}</td>
                                                    <td class="text-end">{{ $a }}</td>
                                                    <td class="text-end">{{ $d }}</td>
                                                    <td class="text-nowrap">
                                                        @if ($a === 0)
                                                            <span class="cambio-mas">Se agrega</span>
                                                        @elseif ($d === 0)
                                                            <span class="cambio-menos">Se quita</span>
                                                        @elseif ($d > $a)
                                                            <span class="cambio-mas">+{{ $d - $a }}</span>
                                                        @elseif ($d < $a)
                                                            <span class="cambio-menos">−{{ $a - $d }}</span>
                                                        @else
                                                            <span class="text-muted">Igual</span>
                                                        @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                    @if ($solicitud->comentario)
                                        <div><span class="field-help">Comentario al rechazar:</span> {{ $solicitud->comentario }}</div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @endif
                    @empty
                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                @if ($hayFiltros)
                                    Ninguna solicitud coincide con estos filtros.
                                @else
                                    {{ $soloDevoluciones ? 'Todavía no hay devoluciones.' : ($verResueltas ? 'Todavía no hay solicitudes resueltas.' : 'No hay solicitudes pendientes. 🎉') }}
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacion', ['paginas' => $solicitudes, 'nombre' => 'solicitudes'])
    </section>
@endsection

@push('modales')
    @include('partials.modalConfirmar')
    <div class="modal fade modal-app" id="modalRechazar" tabindex="-1" aria-labelledby="rechazarTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="" class="modal-content" id="formRechazar">
                @csrf
                @method('PATCH')
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between">
                        <h2 class="modal-app-title m-0" id="rechazarTitulo">Rechazar <span id="rechazarFolio"></span></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <p class="panel-text fs-6 m-0">La venta se queda como está. Quien la pidió ve tu comentario.</p>
                    <div>
                        <label for="rechazarComentario" class="field-label-app">Comentario <span class="field-help">(opcional)</span></label>
                        <textarea id="rechazarComentario" name="comentario" rows="2" maxlength="500" class="form-control input-app"
                                  placeholder="Ej. el cliente no lo pidió así"></textarea>
                    </div>
                </div>
                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Volver</button>
                    <button type="submit" class="btn-app btn-app-danger">Rechazar solicitud</button>
                </div>
            </form>
        </div>
    </div>
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    <script src="{{ asset('javascript/confirmar.js') }}"></script>
    <script>
        // Rechazar: la ventana toma la dirección y el folio del botón
        document.getElementById('modalRechazar').addEventListener('show.bs.modal', function (event) {
            const boton = event.relatedTarget;
            document.getElementById('formRechazar').action = boton.dataset.url;
            document.getElementById('rechazarFolio').textContent = boton.dataset.folio;
            document.getElementById('rechazarComentario').value = '';
        });
    </script>
@endpush
