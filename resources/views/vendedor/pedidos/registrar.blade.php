{{--
    "Registrar nuevo pedido · Vendedor" (Figma) y "Editar pedido" (la misma pantalla).
    Lo manda Vendedor\PedidoController. El vendedor NO cobra: "Mandar al almacén" guarda el pedido
    y el cajero lo cobra (ahí se descuenta el inventario).

    Usa el mismo javascript/administrador/ventas.js que "Registrar venta". El descuento pide la
    autorización de un gerente o administrador (javascript/vendedor/pedido.js; el servidor también lo revisa).
    También hace cotizaciones: "Mostrar cotización" (sólo imprime) y "Convertir a cotización" (la guarda).
--}}
@extends('layouts.barraSuperior')

@section('titulo', $pedido ? 'Editar pedido ' . $pedido->folio : 'Registrar pedido')

@section('navegacion')
    @include('vendedor.menu', ['activo' => $pedido ? 'pedidos' : 'nuevo'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
    <link rel="stylesheet" href="{{ asset('css/cajero/cajero.css') }}">
@endpush

@section('pagina')
    @php
        $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
    @endphp

    <nav class="field-help mb-3" aria-label="Ruta">
        <a href="{{ route('vendedor.inicio') }}" class="text-reset">Mis pedidos</a> / {{ $pedido ? 'Editar pedido ' . $pedido->folio : 'Registrar nuevo pedido' }}
    </nav>

    <div class="mb-4">
        <h1 class="page-heading m-0">{{ $pedido ? 'Editar pedido ' . $pedido->folio : 'Registrar nuevo pedido' }}</h1>
        <p class="page-description m-0 mt-1">Arma el pedido y mándalo al almacén: el almacenista junta las piezas y las lleva a caja, donde lo cobran.</p>
    </div>

    @if ($cotizacionGuardada)
        <div class="notice notice-ok d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="notice-title">Cotización {{ $cotizacionGuardada->folio }} · {{ $dinero($cotizacionGuardada->total) }}</div>
                <div class="notice-text">{{ $cotizacionGuardada->cliente?->nombre() ?? 'Público en general' }} · válida hasta el {{ $cotizacionGuardada->vigencia->format('d/m/Y') }}</div>
            </div>
            <a href="{{ route('vendedor.ventas.cotizacion', $cotizacionGuardada) }}" class="btn-app btn-app-outline" data-imprimir>Imprimir cotización</a>
        </div>
    @endif

    @if ($cotizacion)
        <div class="notice notice-warning mb-4">
            <div class="notice-title">Pedido con la cotización {{ $cotizacion->folio }} (cotizada en {{ $dinero($cotizacion->total) }})</div>
            <div class="notice-text">
                Se usan los precios de hoy.
                {{ (float) $cotizacion->descuentoTotal > 0 ? 'Trae descuento: pide autorización.' : '' }}
                {{ $cotizacion->estaVigente() ? '' : 'Ojo: su vigencia terminó el ' . $cotizacion->vigencia?->format('d/m/Y') . '.' }}
            </div>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4">@include('partials.errores')</div>
    @endif

    <form method="post" action="{{ $pedido ? route('vendedor.pedidos.update', $pedido) : route('vendedor.pedidos.store') }}" id="formVenta" novalidate autocomplete="off"
          data-buscar-clientes="{{ route('vendedor.buscarClientes') }}"
          data-buscar-productos="{{ route('vendedor.buscarProductos') }}"
          data-registrar-cliente="{{ route('vendedor.clientes.store') }}"
          data-carrito="{{ json_encode($carritoAnterior) }}"
          data-cliente="{{ json_encode($clienteAnterior) }}"
          data-icono-quitar="{{ asset('imagenes/icon-trash.svg') }}"
          data-descuento-autorizado="{{ $pedido && (float) $pedido->descuentoTotal > 0 && $pedido->descuentoAutorizado() ? $pedido->porcentajeDescuento() : '' }}">
        @csrf
        @if ($pedido)
            @method('PUT')
        @endif
        <div id="camposOcultos"></div>
        @if ($cotizacion)
            <input type="hidden" name="cotizacion" value="{{ $cotizacion->idPedido }}">
        @endif

        <div class="row g-4 align-items-start">
            <div class="col-xl-8 d-flex flex-column gap-4">
                {{-- ---------- Cliente ---------- --}}
                <section class="panel">
                    <div class="panel-body d-flex flex-column gap-3">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <h2 class="panel-title m-0">Cliente</h2>
                            <span class="field-help" id="clienteEstado">Opcional</span>
                        </div>

                        <div id="clienteElegido" class="cliente-elegido d-none">
                            <div>
                                <div class="result-name" id="clienteElegidoNombre"></div>
                                <div class="result-detail" id="clienteElegidoDetalle"></div>
                            </div>
                            <button type="button" class="btn-text" id="clienteQuitar">Cambiar cliente</button>
                        </div>

                        <div id="clienteBuscador">
                            <label for="buscarCliente" class="field-label-app">Buscar cliente por nombre o teléfono</label>
                            <div class="d-flex flex-wrap gap-3">
                                <input type="search" id="buscarCliente" maxlength="60" autocomplete="off"
                                       class="form-control input-app flex-grow-1 buscador-venta" placeholder="Ej. María o 613 123">
                                <button type="button" class="btn-app btn-app-outline" id="consultarCliente">Consultar cliente</button>
                                <button type="button" class="btn-app btn-app-outline" data-bs-toggle="modal" data-bs-target="#modalClienteRapido">
                                    Registrar nuevo cliente
                                </button>
                            </div>
                            <div class="results-list mt-3 d-none" id="resultadosClientes" role="listbox" aria-label="Clientes encontrados"></div>
                            <p class="field-help m-0 mt-2">Si no eliges cliente, el pedido queda como «Público en general».</p>
                        </div>
                    </div>
                </section>

                {{-- ---------- Productos ---------- --}}
                <section class="panel">
                    <div class="panel-body d-flex flex-column gap-3">
                        <div class="d-flex align-items-center justify-content-between gap-3">
                            <h2 class="panel-title m-0">Productos</h2>
                            <span class="field-help" id="conteoProductos">Sin productos</span>
                        </div>

                        <div>
                            <label for="buscarProducto" class="field-label-app">Buscar refacción</label>
                            <div class="d-flex flex-wrap align-items-center gap-3">
                                <input type="search" id="buscarProducto" maxlength="60" autocomplete="off"
                                       class="form-control input-app flex-grow-1 buscador-venta" placeholder="Nombre, código o marca">
                                <button type="button" class="btn-app btn-app-outline" id="consultarProducto">Consultar producto</button>
                                <span class="field-help ms-auto">Precios sin IVA · MXN</span>
                            </div>
                            <div class="results-list mt-3 d-none" id="resultadosProductos" role="listbox" aria-label="Productos encontrados"></div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="data-table tabla-venta">
                            <thead>
                                <tr>
                                    <th>Código</th>
                                    <th>Imagen</th>
                                    <th>Producto</th>
                                    <th>Cantidad</th>
                                    <th class="text-end">Precio unitario</th>
                                    <th class="text-end">Subtotal</th>
                                    <th aria-label="Quitar"></th>
                                </tr>
                            </thead>
                            <tbody id="carrito">
                                <tr id="carritoVacio">
                                    <td colspan="7" class="text-center py-5 text-muted">
                                        Busca una refacción y haz clic en ella para agregarla.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>

            {{-- ---------- Resumen ---------- --}}
            <aside class="col-xl-4">
                <section class="panel resumen-venta">
                    <div class="panel-body d-flex flex-column gap-3">
                        <div class="pb-3 border-bottom">
                            <h2 class="panel-title m-0">Resumen del pedido</h2>
                            <p class="panel-text m-0 mt-1" id="resumenConteo">0 productos · 0 piezas</p>
                        </div>

                        <div>
                            <div class="d-flex align-items-center justify-content-between">
                                <label for="descuento" class="fw-semibold text-dark">Descuento sobre el total</label>
                                <span class="field-help">Necesita autorización</span>
                            </div>
                            <div class="d-flex gap-2 mt-2">
                                <div class="input-group">
                                    <input type="number" id="descuento" min="0" max="100" step="0.01" inputmode="decimal"
                                           value="{{ $descuentoAnterior ?: '' }}" class="form-control input-app" placeholder="0">
                                    <span class="input-group-text input-suffix">%</span>
                                </div>
                                <button type="button" class="btn-app btn-app-outline text-nowrap" id="aplicarDescuento">Aplicar</button>
                            </div>
                            <p class="field-help m-0 mt-1" id="descuentoAyuda">Porcentaje de 0 a 100, antes de IVA.</p>
                        </div>

                        <div class="d-flex flex-column gap-2 pt-3 border-top">
                            <div class="summary-line d-flex justify-content-between"><span>Subtotal</span><span id="resumenSubtotal">$0.00</span></div>
                            <div class="summary-line d-flex justify-content-between"><span>Descuento <span id="resumenPorcentaje"></span></span><span class="text-primary-app" id="resumenDescuento">−$0.00</span></div>
                            <div class="summary-line d-flex justify-content-between"><span>IVA</span><span id="resumenIva">$0.00</span></div>
                        </div>

                        <div class="d-flex align-items-center justify-content-between pt-3 border-top">
                            <span class="fw-bold text-dark fs-5">Total</span>
                            <span class="summary-total" id="resumenTotal">$0.00</span>
                        </div>

                        {{-- Descuento: autoriza un gerente o administrador --}}
                        <div class="{{ $errors->has('autorizacion') ? '' : 'd-none' }}" id="bloqueAutorizacion">
                            @include('cajero.autorizacion', [
                                'prefijo' => 'pedido',
                                'ayuda' => 'Este pedido tiene descuento: lo autoriza un gerente o administrador.',
                                'idAyuda' => 'ayudaAutorizacion',
                            ])
                        </div>

                        <div class="d-flex flex-column gap-2">
                            <button type="submit" class="btn-app btn-app-primary w-100" id="botonRegistrar" disabled>
                                {{ $pedido ? 'Guardar cambios' : 'Mandar al almacén' }}
                            </button>
                            @unless ($pedido)
                                <div class="d-flex flex-wrap gap-2">
                                    <button type="submit" class="btn-app btn-app-soft flex-fill botones-cotizacion" id="botonMostrarCotizacion" disabled
                                            formaction="{{ route('vendedor.ventas.cotizacion.vista') }}" formtarget="marcoImpresion">
                                        Mostrar cotización
                                    </button>
                                    <button type="submit" class="btn-app btn-app-soft flex-fill botones-cotizacion" id="botonConvertirCotizacion" disabled
                                            formaction="{{ route('vendedor.ventas.cotizacion.store') }}">
                                        Convertir a cotización
                                    </button>
                                </div>
                            @endunless
                            <p class="field-help text-center m-0 mt-1">El inventario se descuenta cuando la caja cobra el pedido. Una cotización no lo toca.</p>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </form>
@endsection

@push('modales')
    @include('administrador.ventas.modalClienteRapido')
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    {{-- pedido.js va ANTES de ventas.js: revisa la autorización del descuento antes de enviar --}}
    <script src="{{ asset('javascript/vendedor/pedido.js') }}"></script>
    <script src="{{ asset('javascript/administrador/ventas.js') }}"></script>
@endpush
