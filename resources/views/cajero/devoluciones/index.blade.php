{{--
    Cajero · Pedidos → "Devoluciones" (cambios del sistema, parte seis).
    Lo manda Cajero\DevolucionPendienteController@index.
    Las devoluciones que mandan los vendedores: el vendedor ya eligió los productos y el motivo.
    Aquí el cajero recibe las piezas y:
      - "Revisar": dice cuáles llegaron bien y, con la autorización de un gerente o administrador,
        registra la devolución y regresa el dinero;
      - "Rechazar": escribe por qué no procede (el vendedor lo ve en «Consultar solicitudes»).
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Devoluciones')

@section('navegacion')
    @include('cajero.menu', ['activo' => 'pedidos'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cajero/cajero.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
        $estados = [
            \App\Models\Solicitud::APROBADA => ['badge-ok', 'Registrada'],
            \App\Models\Solicitud::RECHAZADA => ['badge-danger', 'Rechazada'],
        ];
    @endphp

    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
        <div>
            <h1 class="page-heading m-0">{{ $verResueltas ? 'Devoluciones que resolviste' : 'Devoluciones por recibir' }}</h1>
            <p class="page-description m-0 mt-1">Las que mandan los vendedores: recibe las piezas y regresa el dinero con la autorización de un gerente o administrador.</p>
        </div>
    </div>

    @if ($registradas->isNotEmpty())
        <div class="notice notice-ok d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="notice-title">Devolución registrada · regresa {{ $dinero($registradas->sum(fn ($s) => $s->reembolso())) }}</div>
                <div class="notice-text">{{ $registradas->map(fn ($s) => $s->cantidad . ' × ' . $s->producto?->nombre)->implode(' · ') }}</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @foreach ($registradas as $hecha)
                    <a href="{{ route('cajero.ventas.devolucion.comprobante', $hecha) }}" class="btn-app btn-app-outline" data-imprimir>
                        Comprobante {{ $hecha->folio }}
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    <section class="panel">
        <div class="panel-body pb-0 d-flex flex-wrap align-items-center justify-content-between gap-3">
            {{-- Las mismas pestañas de Pedidos, con "Devoluciones" marcada --}}
            <nav class="vista-ventas" aria-label="Qué pedidos ver">
                <a href="{{ route('cajero.pedidos.index') }}" class="vista-ventas-opcion">Pendientes de cobrar</a>
                <a href="{{ route('cajero.pedidos.index', ['ver' => 'almacen']) }}" class="vista-ventas-opcion">En almacén</a>
                <a href="{{ route('cajero.pedidos.index', ['ver' => 'cobrados']) }}" class="vista-ventas-opcion">Cobrados</a>
                <a href="{{ route('cajero.pedidos.index', ['ver' => 'cancelados']) }}" class="vista-ventas-opcion">Cancelados</a>
                <a href="{{ route('cajero.devoluciones.index') }}" class="vista-ventas-opcion is-active" aria-current="page">Devoluciones ({{ $pendientes }})</a>
            </nav>
            @if ($verResueltas)
                <a href="{{ route('cajero.devoluciones.index') }}" class="btn-text">Ver por recibir ({{ $pendientes }})</a>
            @else
                <a href="{{ route('cajero.devoluciones.index', ['ver' => 'resueltas']) }}" class="btn-text">Ver las que resolví</a>
            @endif
        </div>

        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Folio</th>
                        <th>Venta · cliente</th>
                        <th>Pidió</th>
                        <th>Productos que regresan</th>
                        <th class="text-end">Reembolso</th>
                        <th class="text-end">Opciones</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($lotes as $lote)
                        @php($primera = $lote['primera'])
                        <tr>
                            <td class="fw-semibold text-dark">
                                @foreach ($lote['solicitudes'] as $s)
                                    <div class="text-nowrap">{{ $s->folio }}</div>
                                @endforeach
                            </td>
                            <td>
                                <div class="cell-main">Venta {{ $primera->venta?->folio }}</div>
                                <div class="cell-sub">{{ $lote['datos']['cliente'] }}</div>
                            </td>
                            <td>
                                <div>{{ $primera->solicitante?->nombreCompleto() }}</div>
                                <div class="cell-sub">{{ $primera->fechaSolicitud->format('d/m/Y h:i a') }}</div>
                            </td>
                            <td class="small">
                                @foreach ($lote['solicitudes'] as $s)
                                    <div>
                                        <strong>{{ $s->cantidad }} × {{ $s->producto?->nombre }}</strong>
                                        <span class="text-muted">· {{ $s->motivoDe?->nombre }}</span>
                                    </div>
                                @endforeach
                                @if ($primera->comentario)
                                    <div class="cell-sub">«{{ \Illuminate\Support\Str::limit($primera->comentario, 80) }}»</div>
                                @endif
                            </td>
                            <td class="text-end text-nowrap fw-semibold text-dark">
                                {{ $dinero($lote['reembolso']) }}
                                @unless ($verResueltas)
                                    <div class="cell-sub fw-normal">aproximado</div>
                                @endunless
                            </td>
                            <td>
                                <div class="d-flex justify-content-end flex-wrap gap-2">
                                    @if ($verResueltas)
                                        @php([$clase, $texto] = $estados[$primera->estado] ?? ['badge-ok', $primera->estado])
                                        <div class="text-end">
                                            <span class="badge-estado {{ $clase }}">{{ $texto }}</span>
                                            @if ($primera->respuesta())
                                                <div class="cell-sub">«{{ $primera->respuesta() }}»</div>
                                            @endif
                                        </div>
                                        @if ($primera->estado === \App\Models\Solicitud::APROBADA)
                                            @foreach ($lote['solicitudes'] as $s)
                                                <a href="{{ route('cajero.ventas.devolucion.comprobante', $s) }}" class="btn-app btn-app-outline btn-app-sm" data-imprimir>Comprobante</a>
                                            @endforeach
                                        @endif
                                    @else
                                        <button type="button" class="btn-app btn-app-primary btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalDevolucionCaja"
                                                data-url="{{ route('cajero.devoluciones.registrar', $primera) }}"
                                                data-lote="{{ json_encode($lote['datos']) }}">
                                            Revisar
                                        </button>
                                        <button type="button" class="btn-app btn-app-danger btn-app-sm"
                                                data-bs-toggle="modal" data-bs-target="#modalRechazarDevolucion"
                                                data-url="{{ route('cajero.devoluciones.rechazar', $primera) }}"
                                                data-folio="{{ $lote['datos']['folio'] }}">
                                            Rechazar
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                {{ $verResueltas ? 'Todavía no resuelves devoluciones.' : 'No hay devoluciones por recibir. Aparecen aquí cuando un vendedor manda una.' }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
@endsection

@push('modales')
    {{-- Revisar: qué piezas llegaron bien + autorización --}}
    <div class="modal fade modal-app" id="modalDevolucionCaja" tabindex="-1" aria-labelledby="devolucionCajaTitulo" aria-hidden="true"
         @if ($loteAReabrir) data-reabrir="{{ json_encode($loteAReabrir) }}" @endif>
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="post" action="" class="modal-content" id="formDevolucionCaja" autocomplete="off" novalidate>
                @csrf
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <div>
                            <h2 class="modal-app-title m-0" id="devolucionCajaTitulo">Registrar devolución</h2>
                            <p class="panel-text fs-6 m-0 mt-1" id="devolucionCajaSubtitulo"></p>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    @if ($loteAReabrir && $errors->has('devolucion'))
                        <div class="alert alert-danger mb-0" role="alert" id="devolucionCajaErrores">
                            @foreach ($errors->get('devolucion') as $error)
                                <div>{{ $error }}</div>
                            @endforeach
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Producto</th>
                                    <th class="text-end">Piezas</th>
                                    <th>Motivo</th>
                                    <th class="text-center">Buen estado</th>
                                    <th class="text-end">Reembolso</th>
                                </tr>
                            </thead>
                            <tbody id="devolucionCajaRenglones"></tbody>
                        </table>
                    </div>
                    <p class="field-help m-0">Revisa las piezas que te entregan. «Buen estado»: regresan al inventario; si llegaron dañadas, quita la palomita.</p>
                    <p class="panel-text m-0 d-none" id="devolucionCajaComentario"></p>

                    <div class="tarjeta-gris d-flex align-items-center justify-content-between">
                        <span class="fw-semibold text-dark">Regresa al cliente (aprox.)</span>
                        <span class="summary-total fs-4" id="devolucionCajaTotal">$0.00</span>
                    </div>

                    <div>
                        <p class="fw-semibold text-dark mb-2">Autorización del gerente o administrador</p>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label for="devolucionCajaCorreo" class="field-label-app">Correo</label>
                                <input type="email" id="devolucionCajaCorreo" name="correo_autoriza" maxlength="120"
                                       value="{{ $loteAReabrir ? old('correo_autoriza') : '' }}"
                                       class="form-control input-app" placeholder="gerente@correo.com">
                            </div>
                            <div class="col-sm-6">
                                <label for="devolucionCajaContrasena" class="field-label-app">Contraseña</label>
                                <input type="password" id="devolucionCajaContrasena" name="contrasena_autoriza" maxlength="255"
                                       class="form-control input-app" placeholder="Ingresa la contraseña" autocomplete="new-password">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-app btn-app-primary" id="devolucionCajaBoton">Registrar devolución</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Rechazar: por qué no procede --}}
    <div class="modal fade modal-app" id="modalRechazarDevolucion" tabindex="-1" aria-labelledby="rechazarDevolucionTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="post" action="" class="modal-content" id="formRechazarDevolucion" novalidate>
                @csrf
                <div class="modal-body d-flex flex-column gap-3">
                    <div class="d-flex align-items-start justify-content-between gap-3">
                        <h2 class="modal-app-title m-0" id="rechazarDevolucionTitulo">Rechazar <span id="rechazarDevolucionFolio"></span></h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div>
                        <label for="rechazarDevolucionRespuesta" class="field-label-app">¿Por qué no procede?</label>
                        <textarea id="rechazarDevolucionRespuesta" name="respuesta" rows="3" maxlength="500" class="form-control input-app"
                                  placeholder="Ej. la pieza ya está instalada"></textarea>
                        <div class="field-help">El vendedor lo verá en «Consultar solicitudes». La venta no cambia.</div>
                    </div>
                </div>
                <div class="modal-footer justify-content-end gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn-app btn-app-danger" id="rechazarDevolucionBoton">Rechazar devolución</button>
                </div>
            </form>
        </div>
    </div>
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    <script src="{{ asset('javascript/cajero/devoluciones.js') }}"></script>
@endpush
