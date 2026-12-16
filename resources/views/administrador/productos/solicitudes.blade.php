{{--
    Productos → "Solicitudes" (administrador y gerente). Figma: "Solicitudes pendientes".
    Lo manda Administrador\SolicitudInventarioController@index.
    Ediciones y eliminaciones de productos que el almacenista guardó sin autorización en el momento.
    Aceptar = se hace (tú quedas como quien autorizó). Rechazar = el producto no cambia.
    Con ?desde=solicitudes (parte 42) se abre como parte del menú «Solicitudes»: arriba «Ventas | Productos»,
    el menú lateral marca «Solicitudes» y «Volver» regresa ahí. El "desde" se conserva en filtros y pestañas.
--}}
@extends('layouts.panel')

@section('titulo', 'Solicitudes de inventario')
@section('menu', request()->query('desde') === 'solicitudes' ? 'solicitudes' : 'productos')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    @php
        $desdeSolicitudes = request()->query('desde') === 'solicitudes';
        $ruta = fn (array $extra = []) => \App\Support\Ruta::a('productos.solicitudes', array_filter($extra + ['ver' => $verResueltas ? 'resueltas' : null, 'tipo' => $tipo ?: null, 'trabajador' => $solicitante ?: null, 'desde' => $desdeSolicitudes ? 'solicitudes' : null]));
        $tipos = ['' => 'Todas (' . $totales['pendientes'] . ')', \App\Models\Solicitud::EDITAR_PRODUCTO => 'Ediciones (' . $totales['ediciones'] . ')', \App\Models\Solicitud::ELIMINAR_PRODUCTO => 'Eliminaciones (' . $totales['eliminaciones'] . ')'];
        $insignias = [
            \App\Models\Solicitud::PENDIENTE => ['badge-warning', 'Pendiente'],
            \App\Models\Solicitud::APROBADA => ['badge-ok', 'Aceptada'],
            \App\Models\Solicitud::RECHAZADA => ['badge-danger', 'Rechazada'],
        ];
    @endphp

    @if ($desdeSolicitudes)
        <div class="mb-3">
            <h1 class="page-heading m-0">Solicitudes</h1>
        </div>
        <nav class="vista-ventas mb-3" aria-label="Clase de solicitudes" id="claseSolicitudes">
            <a href="{{ \App\Support\Ruta::a('ventas.solicitudes') }}" class="vista-ventas-opcion">Ventas</a>
            <a href="{{ \App\Support\Ruta::a('productos.solicitudes', ['desde' => 'solicitudes']) }}" class="vista-ventas-opcion is-active">Productos{{ $totales['pendientes'] > 0 ? ' (' . $totales['pendientes'] . ')' : '' }}</a>
        </nav>
    @else
        <a href="{{ \App\Support\Ruta::a('productos.index') }}" class="btn-text d-inline-block mb-2">← Volver a Productos</a>
        <div class="mb-4">
            <h1 class="page-heading m-0">Solicitudes de inventario</h1>
        </div>
    @endif

    <section class="panel">
        <div class="panel-body d-flex flex-column gap-3">
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-3">
                <nav class="vista-ventas" aria-label="Tipo de solicitud">
                    @foreach ($tipos as $clave => $texto)
                        <a href="{{ $ruta(['tipo' => $clave ?: null]) }}" class="vista-ventas-opcion {{ $tipo === $clave ? 'is-active' : '' }}">{{ $texto }}</a>
                    @endforeach
                </nav>
                <form method="get" action="{{ \App\Support\Ruta::a('productos.solicitudes') }}" class="d-flex flex-wrap align-items-end gap-2">
                    @if ($verResueltas) <input type="hidden" name="ver" value="resueltas"> @endif
                    @if ($tipo) <input type="hidden" name="tipo" value="{{ $tipo }}"> @endif
                    @if ($desdeSolicitudes) <input type="hidden" name="desde" value="solicitudes"> @endif
                    <div>
                        <label for="filtroTrabajador" class="field-label-app">Solicitado por</label>
                        <select id="filtroTrabajador" name="trabajador" class="form-select input-app" onchange="this.form.submit()">
                            <option value="">Todos los usuarios</option>
                            @foreach ($trabajadores as $trabajador)
                                <option value="{{ $trabajador->idTrabajador }}" @selected($solicitante === (int) $trabajador->idTrabajador)>{{ $trabajador->nombreCompleto() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <noscript><button type="submit" class="btn-app btn-app-primary">Buscar</button></noscript>
                </form>
            </div>
            <div>
                @if ($verResueltas)
                    <a href="{{ $ruta(['ver' => null]) ?: \App\Support\Ruta::a('productos.solicitudes') }}" class="btn-text">Ver pendientes ({{ $totales['pendientes'] }})</a>
                @else
                    <a href="{{ $ruta(['ver' => 'resueltas']) }}" class="btn-text">Ver resueltas</a>
                @endif
            </div>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Producto</th>
                        <th>Tipo</th>
                        <th>Solicitado por</th>
                        <th>Motivo</th>
                        <th>Fecha de solicitud</th>
                        <th>Estado</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($solicitudes as $solicitud)
                        @php
                            [$clase, $texto] = $insignias[$solicitud->estado] ?? ['badge-ok', $solicitud->estado];
                            $cambios = count($solicitud->cambiosProducto());
                        @endphp
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $solicitud->folio }}</td>
                            <td>
                                <div class="cell-main">{{ $solicitud->producto?->nombre }}</div>
                                <div class="cell-sub">{{ $solicitud->producto?->codigoInterno }}</div>
                            </td>
                            <td class="text-nowrap">
                                {{ $solicitud->tipoTexto() }}
                                @if ($solicitud->tipoSolicitud === \App\Models\Solicitud::EDITAR_PRODUCTO)
                                    <div class="cell-sub">{{ $cambios }} {{ $cambios === 1 ? 'cambio' : 'cambios' }}</div>
                                @endif
                            </td>
                            <td>
                                <div>{{ $solicitud->solicitante?->nombreCompleto() }}</div>
                                <div class="cell-sub">{{ $solicitud->solicitante?->rolTexto() }}</div>
                            </td>
                            <td class="small" style="max-width: 240px">{{ \Illuminate\Support\Str::limit($solicitud->motivo, 80) }}</td>
                            <td class="text-nowrap">
                                <div>{{ $solicitud->fechaSolicitud->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $solicitud->fechaSolicitud->format('h:i a') }}</div>
                            </td>
                            <td>
                                <span class="badge-estado {{ $clase }}">{{ $texto }}</span>
                                @if ($solicitud->responsable)
                                    <div class="cell-sub mt-1">{{ $solicitud->responsable->nombreCompleto() }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalDetalleSolicitud"
                                            data-solicitud="{{ json_encode($solicitud->datosDetalleInventario()) }}">Ver</button>
                                    @if ($solicitud->estado === \App\Models\Solicitud::PENDIENTE)
                                        <form method="post" action="{{ \App\Support\Ruta::a('productos.solicitudes.aprobar', $solicitud) }}" class="m-0">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-app btn-app-primary btn-app-sm">Aceptar</button>
                                        </form>
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalRechazarSolicitud"
                                                data-url="{{ \App\Support\Ruta::a('productos.solicitudes.rechazar', $solicitud) }}"
                                                data-folio="{{ $solicitud->folio }}" data-producto="{{ $solicitud->producto?->nombre }}">Rechazar</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                {{ $verResueltas ? 'Todavía no hay solicitudes resueltas.' : 'No hay solicitudes pendientes. Cuando el almacenista guarde una edición o eliminación sin autorización, aparece aquí.' }}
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
    @include('compartido.modalDetalleSolicitudInventario')

    <div class="modal fade modal-app" id="modalRechazarSolicitud" tabindex="-1" aria-labelledby="rechazarSolicitudTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="" class="modal-content">
                @csrf
                @method('PATCH')
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between">
                        <h2 class="modal-app-title m-0" id="rechazarSolicitudTitulo">Rechazar solicitud <span data-folio></span></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <p class="panel-text m-0">«<span data-producto></span>» se queda como está. Quien la pidió verá tu respuesta.</p>
                    <div>
                        <label for="rechazarComentario" class="field-label-app">Respuesta <span class="field-help">(opcional)</span></label>
                        <textarea id="rechazarComentario" name="comentario" rows="3" maxlength="500" class="form-control input-app" placeholder="Ej. El precio de venta está mal"></textarea>
                    </div>
                </div>
                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-app btn-app-danger">Rechazar</button>
                </div>
            </form>
        </div>
    </div>
@endpush

@push('scripts')
    <script src="{{ asset('javascript/solicitudesInventario.js') }}"></script>
@endpush
