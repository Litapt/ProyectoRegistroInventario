{{--
    "Registrar ajuste de stock" del almacenista (botón del menú principal).
    Lo manda Almacenista\AjusteStockController@elegir: busca la pieza → "Ajustar" abre la pantalla
    de ajuste. Abajo, sus últimos ajustes (entradas y egresos) y quién autorizó los egresos.
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Ajuste de stock')

@section('navegacion')
    @include('almacenista.menu', ['activo' => 'inventario'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    <a href="{{ route('almacenista.inicio') }}" class="btn-text d-inline-block mb-2">← Volver a la pantalla principal</a>
    <div class="mb-4">
        <h1 class="page-heading m-0">Registrar ajuste de stock</h1>
        <p class="page-description m-0 mt-1">Busca la pieza. Una entrada (llegó mercancía) se aplica de inmediato; un egreso pide la autorización de un gerente o administrador.</p>
    </div>

    <section class="panel mb-4">
        <form method="get" action="{{ route('almacenista.ajustes.index') }}" class="panel-body d-flex flex-wrap align-items-end gap-3">
            <div class="flex-grow-1" style="min-width: 240px">
                <label for="buscarPieza" class="field-label-app">ID o nombre de la pieza</label>
                <input type="search" id="buscarPieza" name="buscar" value="{{ $buscar }}" maxlength="60" autofocus
                       class="form-control input-app" placeholder="Ej. FR-BOS-001 o balatas">
            </div>
            <button type="submit" class="btn-app btn-app-primary">Buscar pieza</button>
        </form>

        @if ($buscar !== '')
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>ID de pieza</th>
                            <th>Nombre</th>
                            <th>Marca</th>
                            <th class="text-end">Stock</th>
                            <th>Ubicación</th>
                            <th class="text-end">Opciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($productos as $producto)
                            <tr>
                                <td class="text-muted small text-nowrap">{{ $producto->codigoInterno }}</td>
                                <td class="cell-main">{{ $producto->nombre }}</td>
                                <td>{{ $producto->marca?->nombre }}</td>
                                <td class="text-end">{{ $producto->existencia }}</td>
                                <td class="text-muted text-nowrap">{{ $producto->ubicacion?->texto() ?: '—' }}</td>
                                <td class="text-end">
                                    <a href="{{ route('almacenista.productos.ajuste', $producto) }}" class="btn-app btn-app-primary btn-app-sm">Ajustar</a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center py-4 text-muted">Ninguna pieza coincide con «{{ $buscar }}».</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="panel">
        <div class="panel-body pb-0">
            <h2 class="panel-title m-0">Tus últimos ajustes</h2>
        </div>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Fecha</th>
                        <th>Pieza</th>
                        <th>Movimiento</th>
                        <th class="text-end">Stock</th>
                        <th>Motivo</th>
                        <th>Autorizó</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($ajustes as $ajuste)
                        @php
                            $esEntrada = $ajuste->tipoAjuste === \App\Models\AjusteInventario::ENTRADA;
                        @endphp
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $ajuste->folio }}</td>
                            <td class="text-nowrap">
                                <div>{{ $ajuste->fecha?->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $ajuste->fecha?->format('h:i a') }}</div>
                            </td>
                            <td>
                                <div>{{ $ajuste->producto?->nombre }}</div>
                                <div class="cell-sub">{{ $ajuste->producto?->codigoInterno }}</div>
                            </td>
                            <td class="text-nowrap">
                                <span class="badge-estado {{ $esEntrada ? 'badge-ok' : 'badge-warning' }}">{{ $esEntrada ? '+' : '−' }}{{ $ajuste->cantidad }} · {{ $esEntrada ? 'Entrada' : 'Egreso' }}</span>
                            </td>
                            <td class="text-end text-nowrap text-muted">{{ $ajuste->existenciaSistema }} → {{ $esEntrada ? $ajuste->existenciaSistema + $ajuste->cantidad : $ajuste->existenciaSistema - $ajuste->cantidad }}</td>
                            <td class="small">{{ $ajuste->motivo?->nombre }}</td>
                            <td class="small">{{ $esEntrada ? '—' : $ajuste->autoriza?->nombreCompleto() }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center py-4 text-muted">Todavía no has registrado ajustes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection
