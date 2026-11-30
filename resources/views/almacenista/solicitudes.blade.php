{{--
    "Consultar solicitudes" del almacenista (Figma: "Solicitudes pendientes").
    Lo manda Almacenista\SolicitudController@index. Sus ediciones y eliminaciones que no se
    autorizaron en el momento. "Autorizar": un gerente o administrador pone aquí su correo y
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
            \App\Models\Solicitud::APROBADA => ['badge-ok', 'Autorizada'],
            \App\Models\Solicitud::RECHAZADA => ['badge-danger', 'Rechazada'],
        ];
        $tarjetas = [
            ['P', 'Pendientes', $totales['pendientes'], ['estado' => 'pendientes']],
            ['E', 'Ediciones', $totales['ediciones'], ['estado' => 'pendientes', 'tipo' => 'edicion']],
            ['B', 'Eliminaciones', $totales['eliminaciones'], ['estado' => 'pendientes', 'tipo' => 'eliminacion']],
        ];
    @endphp

    <a href="{{ route('almacenista.inicio') }}" class="btn-text d-inline-block mb-2">← Volver a la pantalla principal</a>
    <div class="mb-4">
        <h1 class="page-heading m-0">Solicitudes pendientes</h1>
        <p class="page-description m-0 mt-1">Ediciones y eliminaciones que no se autorizaron en el momento porque no había un gerente o administrador disponible.</p>
    </div>

    <div class="row g-3 mb-4">
        @foreach ($tarjetas as [$letra, $texto, $cuantas, $enlace])
            <div class="col-md-4">
                <a href="{{ route('almacenista.solicitudes.index', $enlace) }}" class="panel panel-body d-flex align-items-center gap-3 text-decoration-none h-100">
                    <span class="icono-letra">{{ $letra }}</span>
                    <span>
                        <span class="d-block btn-text">{{ $texto }}</span>
                        <span class="d-block fs-5 fw-semibold text-dark">{{ $cuantas }}</span>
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

    <section class="panel">
        <div class="panel-body pb-0">
            <p class="panel-text m-0">Puedes combinar los filtros para afinar tu consulta.</p>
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
                            <td class="text-nowrap">{{ $solicitud->tipoTexto() }}</td>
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
                                    @if ($solicitud->estado === \App\Models\Solicitud::PENDIENTE)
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
                                {{ $hayFiltros ? 'Ninguna solicitud coincide con estos filtros.' : 'No tienes solicitudes. Se guardan desde Editar o Eliminar cuando no hay un gerente disponible.' }}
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

@push('scripts')
    <script src="{{ asset('javascript/solicitudesInventario.js') }}"></script>
@endpush
