{{--
    Ventas · pestaña "Cortes de caja" (administrador y gerente; cambios del sistema, parte siete).
    Lo manda Administrador\CorteCajaController@index. Sólo consulta.
      - Cajas abiertas ahora: quién está en cada caja y lo que debería haber hasta este momento.
      - Cortes hechos: de todas las cajas, con filtros (caja, cajero, fechas), lo esperado, lo contado,
        la diferencia y "Comprobante" (el mismo que imprime el cajero).
--}}
@extends('layouts.panel')

@section('titulo', 'Cortes de caja')
@section('menu', 'ventas')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $caja = fn ($n) => 'Caja ' . str_pad((string) $n, 2, '0', STR_PAD_LEFT);
    @endphp

    <div class="mb-3">
        <h1 class="page-heading m-0">Ventas</h1>
        <p class="page-description m-0 mt-1">Los cortes de caja de todas las cajas: las que están abiertas ahora y los cortes que ya se hicieron.</p>
    </div>

    @include('administrador.ventas.pestanas', ['activa' => 'cortes'])

    {{-- ---------- Cajas abiertas ahora ---------- --}}
    <section class="panel mb-4">
        <div class="panel-body pb-0">
            <h2 class="panel-title m-0">Cajas abiertas ahora ({{ $abiertas->count() }})</h2>
            <p class="panel-text m-0 mt-1">Lo que debería haber en cada caja hasta este momento (el fondo, más lo cobrado, menos las devoluciones en efectivo).</p>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Caja</th>
                        <th>Cajero</th>
                        <th>Abrió</th>
                        <th class="text-end">Fondo</th>
                        <th class="text-end">Ventas</th>
                        <th class="text-end">Efectivo esperado</th>
                        <th class="text-end">Otros métodos</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($abiertas as $abierta)
                        @php([$turno, $esperado] = [$abierta['turno'], $abierta['esperado']])
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $turno->nombre() }}</td>
                            <td>{{ $turno->trabajador?->nombreCompleto() }}</td>
                            <td class="text-nowrap">
                                <div>{{ $turno->fechaApertura->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $turno->fechaApertura->format('h:i a') }}</div>
                            </td>
                            <td class="text-end text-nowrap">{{ $dinero($esperado['fondo']) }}</td>
                            <td class="text-end">{{ $esperado['ventas'] }}</td>
                            <td class="text-end text-nowrap fw-semibold text-dark">{{ $dinero($esperado['efectivo']) }}</td>
                            <td class="text-end small">
                                @foreach ($esperado['otros'] as $metodo)
                                    <div class="text-nowrap">{{ $metodo['nombre'] }}: {{ $dinero($metodo['esperado']) }}</div>
                                @endforeach
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No hay cajas abiertas en este momento.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    {{-- ---------- Filtros ---------- --}}
    <section class="panel mb-4">
        <form method="get" action="{{ \App\Support\Ruta::a('ventas.cortes') }}" class="panel-body d-flex flex-column gap-3">
            <p class="panel-text m-0">Busca los cortes por caja, cajero o fecha del corte.</p>
            <div class="row g-3 align-items-end">
                <div class="col-md-6 col-xl-2">
                    <label for="filtroCaja" class="field-label-app">Caja</label>
                    <select id="filtroCaja" name="caja" class="form-select input-app">
                        <option value="">Todas</option>
                        @foreach ($cajas as $numero)
                            <option value="{{ $numero }}" @selected($filtros['caja'] === (int) $numero)>{{ $caja($numero) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-xl-3">
                    <label for="filtroCajero" class="field-label-app">Cajero</label>
                    <select id="filtroCajero" name="cajero" class="form-select input-app">
                        <option value="">Todos</option>
                        @foreach ($cajeros as $cajero)
                            <option value="{{ $cajero->idTrabajador }}" @selected($filtros['cajero'] === (int) $cajero->idTrabajador)>{{ $cajero->nombreCompleto() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-6 col-xl-2">
                    <label for="filtroDesde" class="field-label-app">Desde</label>
                    <input type="date" id="filtroDesde" name="desde" value="{{ $filtros['desde']?->format('Y-m-d') }}" class="form-control input-app">
                </div>
                <div class="col-md-6 col-xl-2">
                    <label for="filtroHasta" class="field-label-app">Hasta</label>
                    <input type="date" id="filtroHasta" name="hasta" value="{{ $filtros['hasta']?->format('Y-m-d') }}" class="form-control input-app">
                </div>
                <div class="col-md-12 col-xl-3 d-flex flex-wrap gap-2 justify-content-xl-end">
                    @if ($hayFiltros)
                        <a href="{{ \App\Support\Ruta::a('ventas.cortes') }}" class="btn-app btn-app-soft">Limpiar filtros</a>
                    @endif
                    <button type="submit" class="btn-app btn-app-primary">Buscar cortes</button>
                </div>
            </div>
        </form>
    </section>

    {{-- ---------- Cortes hechos ---------- --}}
    <section class="panel">
        <div class="panel-body pb-0">
            <h2 class="panel-title m-0">Cortes hechos</h2>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Caja · turno</th>
                        <th>Cajero</th>
                        <th>Abrió</th>
                        <th>Corte</th>
                        <th class="text-end">Esperado</th>
                        <th class="text-end">Contado</th>
                        <th class="text-end">Diferencia</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($cortes as $corte)
                        @php($diferencia = (float) $corte->diferencia)
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $corte->nombre() }}</td>
                            <td>{{ $corte->trabajador?->nombreCompleto() }}</td>
                            <td class="text-nowrap">
                                <div>{{ $corte->fechaApertura->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $corte->fechaApertura->format('h:i a') }}</div>
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $corte->fechaCierre?->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $corte->fechaCierre?->format('h:i a') }}</div>
                            </td>
                            <td class="text-end text-nowrap">{{ $dinero($corte->totalEsperado()) }}</td>
                            <td class="text-end text-nowrap fw-semibold text-dark">{{ $dinero($corte->totalContado()) }}</td>
                            <td class="text-end">
                                @if (abs($diferencia) < 0.005)
                                    <span class="badge-estado badge-ok">Cuadró</span>
                                @else
                                    <span class="badge-estado {{ $diferencia < 0 ? 'badge-danger' : 'badge-warning' }}">
                                        {{ $diferencia < 0 ? 'Faltan' : 'Sobran' }} {{ $dinero(abs($diferencia)) }}
                                    </span>
                                    @if ($corte->autorizoCierre)
                                        <div class="cell-sub mt-1">Autorizó {{ $corte->autorizoCierre->nombreCompleto() }}</div>
                                    @endif
                                    @if ($corte->observacionesCierre)
                                        <div class="cell-sub text-wrap">«{{ \Illuminate\Support\Str::limit($corte->observacionesCierre, 60) }}»</div>
                                    @endif
                                @endif
                            </td>
                            <td class="text-end">
                                <a href="{{ \App\Support\Ruta::a('ventas.cortes.comprobante', $corte) }}" class="btn-app btn-app-outline btn-app-sm" data-imprimir>Comprobante</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="text-center py-5 text-muted">
                                {{ $hayFiltros ? 'Ningún corte coincide con estos filtros.' : 'Todavía no hay cortes de caja.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacion', ['paginas' => $cortes, 'nombre' => 'cortes'])
    </section>
@endsection

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
@endpush
