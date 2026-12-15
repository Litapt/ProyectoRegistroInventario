{{--
    "Consultar solicitudes" del almacenista (Figma: "Solicitudes pendientes").
    Lo manda Almacenista\SolicitudController@index. Sus ediciones, eliminaciones e incidencias que
    no se autorizaron en el momento. "Autorizar": un gerente o administrador pone aquí su correo y
    contraseña y el cambio se hace. También pueden resolverlas desde su panel.
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Mis solicitudes')

@section('navegacion')
    @include('almacenista.menu', ['activo' => 'solicitudes'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    @php
        $insignias = [
            \App\Models\Solicitud::PENDIENTE => ['badge-warning', 'Pendiente'],
            \App\Models\Solicitud::EN_REVISION => ['badge-primary', 'En revisión'],
            \App\Models\Solicitud::APROBADA => ['badge-ok', 'Autorizada'],
            \App\Models\Solicitud::RESUELTA => ['badge-ok', 'Resuelta'],
            \App\Models\Solicitud::RECHAZADA => ['badge-danger', 'Rechazada'],
        ];
        // Cada tarjeta filtra la lista de abajo (sus pendientes). La que está elegida se marca;
        // si se vuelve a picar, quita el filtro. "de N en total" = todas las que ha mandado de ese tipo.
        $tarjetas = [
            ['P', 'Pendientes', $totales['pendientes'], $enTotal['pendientes'], 'pendientes', ['estado' => 'pendientes'], 'solicitudes pendientes'],
            ['E', 'Ediciones', $totales['ediciones'], $enTotal['ediciones'], 'ediciones', ['estado' => 'pendientes', 'tipo' => 'edicion'], 'ediciones pendientes'],
            ['B', 'Eliminaciones', $totales['eliminaciones'], $enTotal['eliminaciones'], 'eliminaciones', ['estado' => 'pendientes', 'tipo' => 'eliminacion'], 'eliminaciones pendientes'],
            ['I', 'Incidencias', $totales['incidencias'], $enTotal['incidencias'], 'incidencias', ['estado' => 'pendientes', 'tipo' => 'incidencia'], 'incidencias pendientes'],
        ];
        $tarjetaActiva = null;
        foreach ($tarjetas as $t) {
            if ($filtros['estado'] === 'pendientes' && $filtros['tipo'] === ($t[5]['tipo'] ?? '') && !$filtros['fecha']) {
                $tarjetaActiva = $t;
            }
        }
    @endphp

    <a href="{{ route('almacenista.inicio') }}" class="btn-text d-inline-block mb-2">← Volver a la pantalla principal</a>
    <div class="mb-4">
        <h1 class="page-heading m-0">Solicitudes pendientes</h1>
        <p class="page-description m-0 mt-1">Ediciones, eliminaciones e incidencias que no se autorizaron en el momento porque no había un gerente o administrador disponible. Cuando esté contigo, puede autorizarlas aquí.</p>
    </div>

    <div class="row g-3 mb-4">
        @foreach ($tarjetas as $tarjeta)
            @php
                [$letra, $texto, $cuantas, $total, $clave, $enlace] = $tarjeta;
                $activa = $tarjetaActiva === $tarjeta;
            @endphp
            <div class="col-6 col-lg-3">
                {{-- Lleva a la lista (#listaSolicitudes) para que se vea el resultado; elegida otra vez, quita el filtro --}}
                <a href="{{ route('almacenista.solicitudes.index', $activa ? [] : $enlace) }}#listaSolicitudes"
                   class="panel panel-body d-flex align-items-center gap-3 text-decoration-none h-100 tarjeta-filtro {{ $activa ? 'is-active' : '' }}"
                   @if ($activa) aria-current="true" title="Picar otra vez para ver todas" @endif>
                    <span class="icono-letra">{{ $letra }}</span>
                    <span>
                        <span class="d-block btn-text">{{ $texto }}</span>
                        <span class="d-block fs-5 fw-semibold text-dark">{{ $cuantas }}</span>
                        <span class="d-block field-help">{{ $cuantas === 1 ? 'pendiente' : 'pendientes' }} · de {{ $total }} en total</span>
                    </span>
                </a>
            </div>
        @endforeach
    </div>

    <section class="panel mb-4">
        <form method="get" action="{{ route('almacenista.solicitudes.index') }}" class="panel-body d-flex flex-column gap-3">
            <div>
                <h2 class="panel-title m-0">Filtrar solicitudes</h2>
                <p class="panel-text m-0 mt-1">Todos los criterios son opcionales. Se combinan los campos que completes.</p>
            </div>
            <div class="row g-3 align-items-end">
                <div class="col-md-4 col-xl-3">
                    <label for="filtroTipo" class="field-label-app">Tipo de solicitud</label>
                    <select id="filtroTipo" name="tipo" class="form-select input-app">
                        <option value="">Todas</option>
                        <option value="edicion" @selected($filtros['tipo'] === 'edicion')>Edición</option>
                        <option value="eliminacion" @selected($filtros['tipo'] === 'eliminacion')>Eliminación</option>
                        <option value="incidencia" @selected($filtros['tipo'] === 'incidencia')>Incidencia</option>
                    </select>
                </div>
                <div class="col-md-4 col-xl-3">
                    <label for="filtroEstado" class="field-label-app">Estado</label>
                    <select id="filtroEstado" name="estado" class="form-select input-app">
                        <option value="">Todos</option>
                        <option value="pendientes" @selected($filtros['estado'] === 'pendientes')>Pendientes</option>
                        <option value="aceptadas" @selected($filtros['estado'] === 'aceptadas')>Autorizadas</option>
                        <option value="rechazadas" @selected($filtros['estado'] === 'rechazadas')>Rechazadas</option>
                    </select>
                </div>
                <div class="col-md-4 col-xl-3">
                    <label for="filtroFecha" class="field-label-app">Fecha de solicitud</label>
                    <input type="date" id="filtroFecha" name="fecha" value="{{ $filtros['fecha']?->format('Y-m-d') }}" class="form-control input-app">
                </div>
                <div class="col-xl-3 d-flex flex-wrap justify-content-end gap-2">
                    @if ($hayFiltros)
                        <a href="{{ route('almacenista.solicitudes.index') }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                    @endif
                    <button type="submit" class="btn-app btn-app-primary">Buscar solicitud</button>
                </div>
            </div>
        </form>
    </section>

    <section class="panel" id="listaSolicitudes">
        <div class="panel-body pb-0 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <p class="panel-text m-0">
                @if ($tarjetaActiva)
                    Mostrando: <strong>{{ $tarjetaActiva[6] }}</strong>.
                @else
                    Puedes combinar los filtros para afinar tu consulta.
                @endif
            </p>
            @if ($hayFiltros)
                <a href="{{ route('almacenista.solicitudes.index') }}#listaSolicitudes" class="btn-text">Ver todas mis solicitudes</a>
            @endif
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Producto</th>
                        <th>Tipo</th>
                        <th>Motivo</th>
                        <th>Fecha</th>
                        <th>Estado</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($solicitudes as $solicitud)
                        @php
                            [$clase, $texto] = $insignias[$solicitud->estado] ?? ['badge-ok', $solicitud->estado];
                        @endphp
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $solicitud->folio }}</td>
                            <td>
                                <div class="cell-main">{{ $solicitud->producto?->nombre }}</div>
                                <div class="cell-sub">{{ $solicitud->producto?->codigoInterno }}</div>
                            </td>
                            <td class="text-nowrap">
                                {{ $solicitud->tipoTexto() }}
                                @if ($solicitud->tipoSolicitud === \App\Models\Solicitud::INCIDENCIA)
                                    <div class="cell-sub">{{ $solicitud->motivoDe?->nombre }} · {{ $solicitud->cantidad }} {{ (int) $solicitud->cantidad === 1 ? 'pieza' : 'piezas' }}</div>
                                @endif
                            </td>
                            <td class="small" style="max-width: 260px">{{ \Illuminate\Support\Str::limit($solicitud->motivo, 80) }}</td>
                            <td class="text-nowrap">
                                <div>{{ $solicitud->fechaSolicitud->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $solicitud->fechaSolicitud->format('h:i a') }}</div>
                            </td>
                            <td>
                                <span class="badge-estado {{ $clase }}">{{ $texto }}</span>
                                @if ($solicitud->responsable)
                                    <div class="cell-sub mt-1">{{ $solicitud->responsable->nombreCompleto() }}</div>
                                @endif
                                @if ($solicitud->respuesta())
                                    <div class="cell-sub">«{{ \Illuminate\Support\Str::limit($solicitud->respuesta(), 60) }}»</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                            data-bs-toggle="modal" data-bs-target="#modalDetalleSolicitud"
                                            data-solicitud="{{ json_encode($solicitud->datosDetalleInventario()) }}">Ver</button>
                                    @if ($solicitud->tipoSolicitud === \App\Models\Solicitud::INCIDENCIA && in_array($solicitud->estado, [\App\Models\Solicitud::PENDIENTE, \App\Models\Solicitud::EN_REVISION], true))
                                        {{-- Incidencia: el gerente la resuelve aquí mismo (cómo y cuántas piezas dar de baja) --}}
                                        <button type="button" class="btn-app btn-app-soft btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalResolverIncidencia"
                                                data-url="{{ route('almacenista.solicitudes.autorizar', $solicitud) }}"
                                                data-folio="{{ $solicitud->folio }}" data-producto="{{ $solicitud->producto?->nombre }}"
                                                data-tipo="{{ $solicitud->motivoDe?->nombre }} · {{ $solicitud->cantidad }} {{ (int) $solicitud->cantidad === 1 ? 'pieza reportada' : 'piezas reportadas' }}"
                                                data-piezas="{{ $solicitud->cantidad }}" data-existencia="{{ $solicitud->producto?->existencia ?? 0 }}">Resolver</button>
                                    @elseif (in_array($solicitud->estado, [\App\Models\Solicitud::PENDIENTE, \App\Models\Solicitud::EN_REVISION], true))
                                        <button type="button" class="btn-app btn-app-soft btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalAutorizarSolicitud"
                                                data-url="{{ route('almacenista.solicitudes.autorizar', $solicitud) }}"
                                                data-folio="{{ $solicitud->folio }}" data-producto="{{ $solicitud->producto?->nombre }}"
                                                data-tipo="{{ $solicitud->tipoTexto() }}">Autorizar</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                @if ($tarjetaActiva)
                                    No tienes {{ $tarjetaActiva[6] }}: todo está al día.
                                    @if ($tarjetaActiva[3] > 0)
                                        <a href="{{ route('almacenista.solicitudes.index', array_filter(['tipo' => $tarjetaActiva[5]['tipo'] ?? null])) }}#listaSolicitudes" class="btn-text">Ver las {{ $tarjetaActiva[3] }} que ya se resolvieron</a>
                                    @endif
                                @else
                                    {{ $hayFiltros ? 'Ninguna solicitud coincide con estos filtros.' : 'No tienes solicitudes. Se guardan desde Editar, Eliminar o Incidencia cuando no hay un gerente disponible.' }}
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
    @include('compartido.modalDetalleSolicitudInventario')

    {{-- "Autorizar": el gerente o administrador escribe sus datos aquí mismo --}}
    <div class="modal fade modal-app" id="modalAutorizarSolicitud" tabindex="-1" aria-labelledby="autorizarSolicitudTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="" class="modal-content" autocomplete="off" novalidate>
                @csrf
                @method('PATCH')
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between">
                        <h2 class="modal-app-title m-0" id="autorizarSolicitudTitulo">Datos del gerente</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <p class="text-danger m-0">Se requiere autorización para aplicar esta solicitud.</p>
                    <div class="tarjeta-gris">
                        <div class="fw-semibold text-dark" data-producto></div>
                        <div class="small text-muted"><span data-tipo></span> · <span data-folio></span></div>
                    </div>
                    @include('cajero.autorizacion', ['prefijo' => 'solicitud', 'reabrir' => false, 'titulo' => 'Correo y contraseña del gerente o administrador'])
                    <p class="field-help m-0">Al autorizar, el cambio se hace en ese momento y queda a nombre de quien autorizó.</p>
                </div>
                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-app btn-app-primary">Autorizar</button>
                </div>
            </form>
        </div>
    </div>
@endpush

@push('modales')
    {{-- "Resolver incidencia": como en Alertas del gerente, pero con su correo y contraseña --}}
    <div class="modal fade modal-app" id="modalResolverIncidencia" tabindex="-1" aria-labelledby="resolverIncidenciaTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="" class="modal-content" autocomplete="off" novalidate>
                @csrf
                @method('PATCH')
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between">
                        <h2 class="modal-app-title m-0" id="resolverIncidenciaTitulo">Resolver incidencia <span data-folio></span></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="tarjeta-gris">
                        <div class="fw-semibold text-dark" data-producto></div>
                        <div class="small text-muted" data-tipo></div>
                    </div>
                    <div>
                        <label for="resolverComentario" class="field-label-app">¿Cómo se resolvió? *</label>
                        <textarea id="resolverComentario" name="comentario" rows="2" maxlength="500" required class="form-control input-app"
                                  placeholder="Ej. se mandaron a garantía con el proveedor y se sacaron del estante"></textarea>
                    </div>
                    <div style="max-width: 320px">
                        <label for="resolverBaja" class="field-label-app">Piezas a dar de baja del inventario</label>
                        <input type="number" id="resolverBaja" name="piezasDeBaja" min="0" step="1" value="0" class="form-control input-app">
                        <p class="field-help m-0 mt-1" id="resolverBajaAyuda">Pon 0 si las piezas siguen sirviendo.</p>
                    </div>
                    @include('cajero.autorizacion', ['prefijo' => 'resolver', 'reabrir' => false, 'titulo' => 'Correo y contraseña del gerente o administrador'])
                    <p class="field-help m-0">Queda resuelta a nombre de quien autoriza, igual que si lo hiciera desde sus Alertas.</p>
                </div>
                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-app btn-app-primary">Resolver incidencia</button>
                </div>
            </form>
        </div>
    </div>
@endpush

@push('scripts')
    <script src="{{ asset('javascript/solicitudesInventario.js') }}"></script>
@endpush
