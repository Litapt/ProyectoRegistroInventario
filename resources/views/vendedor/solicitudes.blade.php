{{--
    Vendedor · "Consultar solicitudes" (Figma). Lo manda Vendedor\SolicitudController@index.
    Las devoluciones y cancelaciones que ÉL pidió: pendientes, aceptadas o rechazadas,
    quién las resolvió y su respuesta.
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Mis solicitudes')

@section('navegacion')
    @include('vendedor.menu', ['activo' => 'solicitudes'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $opciones = [
            '' => 'Todas',
            'pendientes' => 'Pendientes (' . $totales['pendientes'] . ')',
            'aceptadas' => 'Aceptadas (' . $totales['aceptadas'] . ')',
            'rechazadas' => 'Rechazadas (' . $totales['rechazadas'] . ')',
        ];
        $insignias = [
            \App\Models\Solicitud::PENDIENTE => ['badge-warning', 'Esperando respuesta'],
            \App\Models\Solicitud::APROBADA => ['badge-ok', 'Aceptada'],
            \App\Models\Solicitud::RECHAZADA => ['badge-danger', 'Rechazada'],
        ];
    @endphp

    <div class="mb-4">
        <h1 class="page-heading m-0">Consultar solicitudes</h1>
        <p class="page-description m-0 mt-1">Las devoluciones y cancelaciones que pediste. Las devoluciones las termina el cajero en caja; las cancelaciones las decide un gerente o administrador.</p>
    </div>

    <section class="panel">
        <div class="panel-body pb-0">
            <nav class="vista-ventas" aria-label="Qué solicitudes ver">
                @foreach ($opciones as $clave => $texto)
                    <a href="{{ route('vendedor.solicitudes.index', $clave !== '' ? ['estado' => $clave] : []) }}"
                       class="vista-ventas-opcion {{ $estado === $clave ? 'is-active' : '' }}" @if ($estado === $clave) aria-current="page" @endif>{{ $texto }}</a>
                @endforeach
            </nav>
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Tipo</th>
                        <th>Venta</th>
                        <th>Qué pediste</th>
                        <th>Fecha</th>
                        <th class="text-end">Monto</th>
                        <th>Estado</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($solicitudes as $solicitud)
                        @php
                            [$clase, $texto] = $insignias[$solicitud->estado] ?? ['badge-ok', $solicitud->estado];
                            $esDevolucion = $solicitud->tipoSolicitud === \App\Models\Solicitud::DEVOLUCION;
                        @endphp
                        <tr>
                            <td class="text-nowrap fw-semibold text-dark">{{ $solicitud->folio }}</td>
                            <td class="text-nowrap">{{ $solicitud->tipoTexto() }}</td>
                            <td class="text-nowrap">
                                <div>{{ $solicitud->venta?->folio }}</div>
                                <div class="cell-sub">{{ $solicitud->venta?->nombreCliente() }}</div>
                            </td>
                            <td style="max-width: 280px">
                                <div class="text-dark">
                                    {{ $esDevolucion ? $solicitud->cantidad . ' × ' . $solicitud->producto?->nombre : 'Cancelar toda la venta' }}
                                </div>
                                <div class="cell-sub">{{ $solicitud->motivoDe?->nombre }}</div>
                                @if ($solicitud->comentario)
                                    <div class="cell-sub">«{{ \Illuminate\Support\Str::limit($solicitud->comentario, 80) }}»</div>
                                @endif
                            </td>
                            <td class="text-nowrap">
                                <div>{{ $solicitud->fechaSolicitud->format('d/m/Y') }}</div>
                                <div class="cell-sub">{{ $solicitud->fechaSolicitud->format('h:i a') }}</div>
                            </td>
                            <td class="text-end text-nowrap fw-semibold text-dark">
                                {{ $dinero($esDevolucion ? $solicitud->reembolso() : ($solicitud->venta?->total ?? 0)) }}
                                <div class="cell-sub fw-normal">{{ $esDevolucion ? 'reembolso' : 'total de la venta' }}</div>
                            </td>
                            <td>
                                <span class="badge-estado {{ $clase }}">{{ $texto }}</span>
                                @if ($esDevolucion && $solicitud->estaPendiente())
                                    <div class="cell-sub mt-1">Esperando en caja</div>
                                @endif
                                @if ($solicitud->responsable)
                                    <div class="cell-sub mt-1">{{ $solicitud->responsable->nombreCompleto() }} · {{ $solicitud->fechaResolucion?->format('d/m/Y h:i a') }}</div>
                                @endif
                                @if ($solicitud->respuesta())
                                    <div class="cell-sub">«{{ $solicitud->respuesta() }}»</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                {{ $estado === '' ? 'Todavía no has mandado solicitudes. Se piden desde «Mis pedidos», en los pedidos cobrados.' : 'No hay solicitudes en esta lista.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @include('partials.paginacion', ['paginas' => $solicitudes, 'nombre' => 'solicitudes'])
    </section>
@endsection
