{{--
    Configuración → "Catálogos" (administrador). Lo manda Administrador\CatalogoController@index.
    Pestañas: Categorías · Marcas de refacciones · Vehículos (marcas y sus modelos) ·
    Motivos (de devolución, cancelación, ajuste de stock e incidencia).
    Cada lista es su propia tabla en la base de datos. Se agregan, se renombran y se
    desactivan/reactivan; nunca se borran (los productos que ya las usan las conservan).
--}}
@extends('layouts.panel')

@section('titulo', 'Catálogos')
@section('menu', 'configuracion')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/administrador/configuracion.css') }}">
@endpush

@section('pagina')
    @php
        $ruta = fn (array $extra = []) => \App\Support\Ruta::a('configuracion.catalogos', array_filter($extra));
        $pestanas = [
            'categorias' => 'Categorías (' . $totales['categorias'] . ')',
            'marcas' => 'Marcas de refacciones (' . $totales['marcas'] . ')',
            'unidades' => 'Unidades de medida (' . $totales['unidades'] . ')',
            'vehiculos' => 'Vehículos (' . $totales['vehiculos'] . ' marcas)',
            'motivos' => 'Motivos (' . $totales['motivos'] . ')',
        ];
        $textos = [
            'categorias' => ['singular' => 'categoría', 'ejemplo' => 'Ej. Baterías', 'ejemploDesc' => 'Ej. Acumuladores y accesorios'],
            'marcas' => ['singular' => 'marca', 'ejemplo' => 'Ej. Optima', 'ejemploDesc' => 'Ej. Baterías de alto rendimiento'],
            'unidades' => ['singular' => 'unidad de medida', 'ejemplo' => 'Ej. Rollo', 'ejemploDesc' => 'Ej. rollo'],
        ];
    @endphp

    <a href="{{ \App\Support\Ruta::a('configuracion.index') }}#inventario" class="btn-text d-inline-block mb-2">← Volver a Configuración</a>
    <div class="mb-4">
        <h1 class="page-heading m-0">Catálogos</h1>
        <p class="page-description m-0 mt-1">Las listas que se usan al registrar productos y al hacer devoluciones, cancelaciones, ajustes e incidencias. Si desactivas una, ya no sale en la lista, pero lo que ya la usa la conserva.</p>
    </div>

    <nav class="vista-ventas mb-4" aria-label="Catálogo">
        @foreach ($pestanas as $clave => $texto)
            <a href="{{ $ruta(['ver' => $clave]) }}" class="vista-ventas-opcion {{ $vista === $clave ? 'is-active' : '' }}" @if ($vista === $clave) aria-current="page" @endif>{{ $texto }}</a>
        @endforeach
    </nav>

    @if ($errors->catalogo->any())
        <div class="alert alert-danger">
            @foreach ($errors->catalogo->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @if ($vista === 'motivos')
        @php
            $tiposMotivo = \App\Http\Controllers\Administrador\CatalogoController::TIPOS_MOTIVO;
            $paraQue = [
                'DEVOLUCION' => 'Salen al registrar una devolución (en caja y en Ventas).',
                'CANCELACION' => 'Salen al cancelar una venta o un pedido.',
                'AJUSTE' => 'Salen al registrar un ajuste de stock (entrada o egreso).',
                'INCIDENCIA' => 'Son los tipos de incidencia (producto dañado, defectuoso…).',
            ];
        @endphp
        <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Tipo de motivo">
            @foreach ($tiposMotivo as $clave => $texto)
                <a href="{{ $ruta(['ver' => 'motivos', 'tipo' => $clave]) }}"
                   class="btn-app btn-app-sm {{ $tipoMotivo === $clave ? 'btn-app-primary' : 'btn-app-outline' }}"
                   @if ($tipoMotivo === $clave) aria-current="page" @endif>{{ $texto }} ({{ $porTipo[$clave] ?? 0 }})</a>
            @endforeach
        </nav>

        <section class="panel mb-4">
            <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.store', 'motivos') }}" class="panel-body">
                @csrf
                <input type="hidden" name="tipo" value="{{ $tipoMotivo }}">
                <h2 class="panel-title m-0">Agregar motivo de {{ mb_strtolower($tiposMotivo[$tipoMotivo]) }}</h2>
                <p class="panel-text m-0 mt-1 mb-3">{{ $paraQue[$tipoMotivo] }}</p>
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="nuevoNombre" class="field-label-app">Motivo</label>
                        <input type="text" id="nuevoNombre" name="nombre" value="{{ old('nombre') }}" maxlength="80" required class="form-control input-app" placeholder="Ej. Pieza equivocada">
                    </div>
                    <div class="col-md-6">
                        <label for="nuevaDescripcion" class="field-label-app">Descripción <span class="field-help">(opcional)</span></label>
                        <input type="text" id="nuevaDescripcion" name="descripcion" value="{{ old('descripcion') }}" maxlength="255" class="form-control input-app" placeholder="Para qué casos es">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn-app btn-app-primary w-100">Agregar</button>
                    </div>
                </div>
            </form>
        </section>

        <section class="panel">
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Motivo</th>
                            <th>Descripción</th>
                            <th class="text-end">Veces usado</th>
                            <th>Estado</th>
                            <th class="text-end">Opciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($elementos as $elemento)
                            <tr class="{{ $elemento->activo ? '' : 'text-muted' }}">
                                <td class="cell-main">{{ $elemento->nombre }}</td>
                                <td class="small">{{ $elemento->descripcion ?: '—' }}</td>
                                <td class="text-end">{{ $elemento->usos }}</td>
                                <td><span class="badge-estado {{ $elemento->activo ? 'badge-ok' : 'badge-danger' }}">{{ $elemento->activo ? 'Activo' : 'Desactivado' }}</span></td>
                                <td>
                                    <div class="d-flex justify-content-end flex-wrap gap-2">
                                        <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalEditarCatalogo"
                                                data-url="{{ \App\Support\Ruta::a('configuracion.catalogos.update', ['motivos', $elemento->idMotivo]) }}"
                                                data-nombre="{{ $elemento->nombre }}" data-descripcion="{{ $elemento->descripcion }}" data-con-descripcion="1">Editar</button>
                                        <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.estado', ['motivos', $elemento->idMotivo]) }}" class="m-0">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-app btn-app-sm {{ $elemento->activo ? 'btn-app-outline text-danger' : 'btn-app-soft' }}">{{ $elemento->activo ? 'Desactivar' : 'Reactivar' }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-5 text-muted">Todavía no hay motivos de este tipo.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @elseif ($vista !== 'vehiculos')
        @php
            $t = $textos[$vista];
            $esUnidad = $vista === 'unidades';   // las unidades llevan abreviatura en vez de descripción
        @endphp
        {{-- ---------- Agregar ---------- --}}
        <section class="panel mb-4">
            <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.store', $vista) }}" class="panel-body">
                @csrf
                <h2 class="panel-title mb-3">Agregar {{ $t['singular'] }}</h2>
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label for="nuevoNombre" class="field-label-app">Nombre</label>
                        <input type="text" id="nuevoNombre" name="nombre" value="{{ old('nombre') }}" maxlength="80" required
                               class="form-control input-app" placeholder="{{ $t['ejemplo'] }}">
                    </div>
                    <div class="col-md-6">
                        @if ($esUnidad)
                            <label for="nuevaAbreviatura" class="field-label-app">Abreviatura</label>
                            <input type="text" id="nuevaAbreviatura" name="abreviatura" value="{{ old('abreviatura') }}" maxlength="10" required
                                   class="form-control input-app" placeholder="{{ $t['ejemploDesc'] }}" style="max-width: 200px">
                        @else
                            <label for="nuevaDescripcion" class="field-label-app">Descripción <span class="field-help">(opcional)</span></label>
                            <input type="text" id="nuevaDescripcion" name="descripcion" value="{{ old('descripcion') }}" maxlength="255"
                                   class="form-control input-app" placeholder="{{ $t['ejemploDesc'] }}">
                        @endif
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn-app btn-app-primary w-100">Agregar</button>
                    </div>
                </div>
            </form>
        </section>

        {{-- ---------- Lista ---------- --}}
        <section class="panel">
            <form method="get" action="{{ $ruta() }}" class="panel-body pb-0 d-flex flex-wrap gap-2 align-items-end">
                <input type="hidden" name="ver" value="{{ $vista }}">
                <div style="min-width: 240px">
                    <label for="buscarCatalogo" class="visually-hidden">Buscar</label>
                    <input type="search" id="buscarCatalogo" name="buscar" value="{{ $buscar }}" maxlength="60" class="form-control input-app" placeholder="Buscar por nombre">
                </div>
                <button type="submit" class="btn-app btn-app-outline">Buscar</button>
                @if ($buscar !== '')
                    <a href="{{ $ruta(['ver' => $vista]) }}" class="btn-app btn-app-soft">Limpiar</a>
                @endif
            </form>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Nombre</th>
                            <th>{{ $esUnidad ? 'Abreviatura' : 'Descripción' }}</th>
                            <th class="text-end">Productos</th>
                            <th>Estado</th>
                            <th class="text-end">Opciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($elementos as $elemento)
                            <tr class="{{ $elemento->activo ? '' : 'text-muted' }}">
                                <td class="cell-main">{{ $elemento->nombre }}</td>
                                <td class="small">{{ ($esUnidad ? $elemento->abreviatura : $elemento->descripcion) ?: '—' }}</td>
                                <td class="text-end">{{ $elemento->usos }}</td>
                                <td><span class="badge-estado {{ $elemento->activo ? 'badge-ok' : 'badge-danger' }}">{{ $elemento->activo ? 'Activa' : 'Desactivada' }}</span></td>
                                <td>
                                    <div class="d-flex justify-content-end flex-wrap gap-2">
                                        <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalEditarCatalogo"
                                                data-url="{{ \App\Support\Ruta::a('configuracion.catalogos.update', [$vista, $elemento->getKey()]) }}"
                                                data-nombre="{{ $elemento->nombre }}"
                                                @if ($esUnidad) data-abreviatura="{{ $elemento->abreviatura }}"
                                                @else data-descripcion="{{ $elemento->descripcion }}" data-con-descripcion="1" @endif>Editar</button>
                                        <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.estado', [$vista, $elemento->getKey()]) }}" class="m-0">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="btn-app btn-app-sm {{ $elemento->activo ? 'btn-app-outline text-danger' : 'btn-app-soft' }}">{{ $elemento->activo ? 'Desactivar' : 'Reactivar' }}</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center py-5 text-muted">{{ $buscar !== '' ? 'Nada coincide con «' . $buscar . '».' : 'Todavía no hay elementos.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @else
        {{-- ---------- Vehículos: marcas (izquierda) y modelos de la marca elegida (derecha) ---------- --}}
        <div class="row g-4">
            <div class="col-lg-5">
                <section class="panel h-100">
                    <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.store', 'vehiculos') }}" class="panel-body border-bottom">
                        @csrf
                        <h2 class="panel-title mb-3">Marcas de vehículo</h2>
                        <label for="nuevaMarcaVehiculo" class="field-label-app">Agregar marca</label>
                        <div class="d-flex gap-2">
                            <input type="text" id="nuevaMarcaVehiculo" name="nombre" value="{{ old('marcaVehiculo') ? '' : old('nombre') }}" maxlength="60" required class="form-control input-app" placeholder="Ej. Kia">
                            <button type="submit" class="btn-app btn-app-primary">Agregar</button>
                        </div>
                    </form>
                    <ul class="lista-catalogo list-unstyled m-0">
                        @forelse ($marcasVehiculo as $marca)
                            @php $elegida = $marcaElegida && $marcaElegida->idMarcaVehiculo === $marca->idMarcaVehiculo; @endphp
                            <li class="lista-catalogo-fila {{ $elegida ? 'is-active' : '' }} {{ $marca->activo ? '' : 'text-muted' }}">
                                <a href="{{ $ruta(['ver' => 'vehiculos', 'marca' => $marca->idMarcaVehiculo]) }}" class="flex-grow-1 text-reset text-decoration-none" @if ($elegida) aria-current="true" @endif>
                                    <span class="fw-semibold {{ $marca->activo ? 'text-dark' : '' }}">{{ $marca->nombre }}</span>
                                    <span class="d-block small">{{ $marca->modelosActivos }} {{ $marca->modelosActivos === 1 ? 'modelo' : 'modelos' }}{{ $marca->activo ? '' : ' · desactivada' }}</span>
                                </a>
                                <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                        data-bs-toggle="modal" data-bs-target="#modalEditarCatalogo"
                                        data-url="{{ \App\Support\Ruta::a('configuracion.catalogos.update', ['vehiculos', $marca->idMarcaVehiculo]) }}"
                                        data-nombre="{{ $marca->nombre }}">Editar</button>
                                <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.estado', ['vehiculos', $marca->idMarcaVehiculo]) }}" class="m-0">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn-app btn-app-sm {{ $marca->activo ? 'btn-app-outline text-danger' : 'btn-app-soft' }}">{{ $marca->activo ? 'Desactivar' : 'Reactivar' }}</button>
                                </form>
                            </li>
                        @empty
                            <li class="p-4 text-muted text-center">Todavía no hay marcas de vehículo.</li>
                        @endforelse
                    </ul>
                </section>
            </div>

            <div class="col-lg-7">
                <section class="panel h-100">
                    @if ($marcaElegida)
                        <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.store', 'modelos') }}" class="panel-body border-bottom">
                            @csrf
                            <input type="hidden" name="marcaVehiculo" value="{{ $marcaElegida->idMarcaVehiculo }}">
                            <h2 class="panel-title mb-1">Modelos de {{ $marcaElegida->nombre }}</h2>
                            @unless ($marcaElegida->activo)
                                <p class="field-help text-danger m-0 mb-2">Esta marca está desactivada: sus modelos no salen al elegir vehículos.</p>
                            @endunless
                            <label for="nuevoModelo" class="field-label-app mt-2">Agregar modelo</label>
                            <div class="d-flex gap-2">
                                <input type="text" id="nuevoModelo" name="nombre" value="{{ old('marcaVehiculo') ? old('nombre') : '' }}" maxlength="60" required class="form-control input-app" placeholder="Ej. Sentra">
                                <button type="submit" class="btn-app btn-app-primary">Agregar</button>
                            </div>
                        </form>
                        <div class="table-responsive">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Modelo</th>
                                        <th class="text-end">Productos compatibles</th>
                                        <th>Estado</th>
                                        <th class="text-end">Opciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse ($modelos as $modelo)
                                        <tr class="{{ $modelo->activo ? '' : 'text-muted' }}">
                                            <td class="cell-main">{{ $modelo->nombre }}</td>
                                            <td class="text-end">{{ $modelo->usos }}</td>
                                            <td><span class="badge-estado {{ $modelo->activo ? 'badge-ok' : 'badge-danger' }}">{{ $modelo->activo ? 'Activo' : 'Desactivado' }}</span></td>
                                            <td>
                                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                                    <button type="button" class="btn-app btn-app-outline btn-app-sm"
                                                            data-bs-toggle="modal" data-bs-target="#modalEditarCatalogo"
                                                            data-url="{{ \App\Support\Ruta::a('configuracion.catalogos.update', ['modelos', $modelo->idModeloVehiculo]) }}"
                                                            data-nombre="{{ $modelo->nombre }}">Editar</button>
                                                    <form method="post" action="{{ \App\Support\Ruta::a('configuracion.catalogos.estado', ['modelos', $modelo->idModeloVehiculo]) }}" class="m-0">
                                                        @csrf
                                                        @method('PATCH')
                                                        <button type="submit" class="btn-app btn-app-sm {{ $modelo->activo ? 'btn-app-outline text-danger' : 'btn-app-soft' }}">{{ $modelo->activo ? 'Desactivar' : 'Reactivar' }}</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center py-5 text-muted">{{ $marcaElegida->nombre }} todavía no tiene modelos.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="panel-body text-muted">Agrega una marca de vehículo para empezar.</div>
                    @endif
                </section>
            </div>
        </div>
    @endif
@endsection

@push('modales')
    <div class="modal fade modal-app" id="modalEditarCatalogo" tabindex="-1" aria-labelledby="editarCatalogoTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between">
                        <h2 class="modal-app-title m-0" id="editarCatalogoTitulo">Editar</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div>
                        <label for="editarNombre" class="field-label-app">Nombre</label>
                        <input type="text" id="editarNombre" name="nombre" maxlength="80" required class="form-control input-app">
                        <p class="field-help m-0 mt-1">Lo que ya la usa mostrará el nombre nuevo.</p>
                    </div>
                    <div id="editarAbreviaturaCampo" class="d-none">
                        <label for="editarAbreviatura" class="field-label-app">Abreviatura</label>
                        <input type="text" id="editarAbreviatura" name="abreviatura" maxlength="10" class="form-control input-app" style="max-width: 200px" disabled>
                    </div>
                    <div id="editarDescripcionCampo">
                        <label for="editarDescripcion" class="field-label-app">Descripción <span class="field-help">(opcional)</span></label>
                        <input type="text" id="editarDescripcion" name="descripcion" maxlength="255" class="form-control input-app">
                    </div>
                </div>
                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-app btn-app-primary">Guardar</button>
                </div>
            </form>
        </div>
    </div>
@endpush

@push('scripts')
    <script src="{{ asset('javascript/administrador/catalogos.js') }}"></script>
@endpush
