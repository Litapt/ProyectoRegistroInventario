{{--
    Ventas del administrador · pestaña "Registrar venta" (Figma Page 2: "Ventas · Registrar venta").
    Todo lo manda Administrador\VentaController@index.

    La lista de productos y las cuentas las maneja javascript/administrador/ventas.js.
    Al guardar, el servidor vuelve a calcular todo (App\Support\RegistroVenta): la pantalla
    sólo manda qué productos, cuántos, el cliente, el % de descuento y el método de pago.
--}}
@extends('layouts.panel')

@section('titulo', 'Ventas')
@section('menu', 'ventas')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/ventas.css') }}">
@endpush

@section('pagina')
    @php
        $puedeRegistrarCliente = auth()->user()->puede('clientes.gestionar');
        $metodoElegido = (string) old('metodoPago', $metodosPago->first()?->idMetodoPago);
    @endphp

    <div class="mb-3">
        <h1 class="page-heading m-0">Ventas</h1>
        <p class="page-description m-0 mt-1">Registra una venta y actualiza tu inventario.</p>
    </div>

    @include('administrador.ventas.pestanas', ['activa' => 'registrar'])

    @if ($cotizacionGuardada)
        <div class="notice notice-ok d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="notice-title">Cotización {{ $cotizacionGuardada->folio }} · {{ \App\Models\Producto::formatoPrecio($cotizacionGuardada->total) }}</div>
                <div class="notice-text">{{ $cotizacionGuardada->cliente?->nombre() ?? 'Público en general' }} · válida hasta el {{ $cotizacionGuardada->vigencia->format('d/m/Y') }}</div>
            </div>
            <a href="{{ \App\Support\Ruta::a('ventas.cotizacion', $cotizacionGuardada) }}" class="btn-app btn-app-outline" data-imprimir>
                Imprimir cotización
            </a>
        </div>
    @endif

    @if ($pedidoACobrar)
        <div class="notice notice-warning mb-4">
            <div class="notice-title">Cobrando el pedido {{ $pedidoACobrar->folio }} de {{ $pedidoACobrar->trabajador?->nombreCompleto() }} ({{ \App\Models\Producto::formatoPrecio($pedidoACobrar->total) }})</div>
            <div class="notice-text">Se cobra con los precios de hoy. Al registrar la venta, el pedido queda «Cobrado».</div>
        </div>
    @endif

    @if ($cotizacion)
        <div class="notice notice-warning d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="notice-title">Cobrando la cotización {{ $cotizacion->folio }} (cotizada en {{ \App\Models\Producto::formatoPrecio($cotizacion->total) }})</div>
                <div class="notice-text">
                    Ya están sus productos, el cliente y el descuento. Los precios son los de hoy: revisa el total antes de registrar.
                    {{ $cotizacion->estaVigente() ? '' : 'Ojo: su vigencia terminó el ' . $cotizacion->vigencia?->format('d/m/Y') . '.' }}
                </div>
            </div>
            <a href="{{ \App\Support\Ruta::a('ventas.index') }}" class="btn-text">Empezar una venta nueva</a>
        </div>
    @endif

    @if ($ventaRegistrada)
        <div class="notice notice-ok d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div>
                <div class="notice-title">Venta {{ $ventaRegistrada->folio }} · {{ \App\Models\Producto::formatoPrecio($ventaRegistrada->total) }}</div>
                <div class="notice-text">
                    {{ $ventaRegistrada->nombreCliente() }} · {{ $ventaRegistrada->fechaVenta->format('d/m/Y h:i a') }}
                    @if ($ventaRegistrada->tieneSaldo())
                        · Pagó {{ \App\Models\Producto::formatoPrecio($ventaRegistrada->pagado()) }}, debe <strong>{{ \App\Models\Producto::formatoPrecio($ventaRegistrada->saldo()) }}</strong>
                    @endif
                </div>
            </div>
            {{-- Imprime directo, sin abrir otra pestaña (javascript/imprimir.js). El enlace es por si falla. --}}
            <a href="{{ \App\Support\Ruta::a('ventas.ticket', $ventaRegistrada) }}" class="btn-app btn-app-outline" data-imprimir>
                Imprimir ticket
            </a>
        </div>
    @endif

    @if ($errors->any())
        <div class="mb-4">@include('partials.errores')</div>
    @endif

    @php
        // Permisos de descuento: hasta cuánto da descuento sin pedir autorización (null = sin límite)
        $limite = \App\Support\LimiteDescuento::paraPantalla(auth()->user());
    @endphp
    <form method="post" action="{{ \App\Support\Ruta::a('ventas.store') }}" id="formVenta" novalidate
          data-buscar-clientes="{{ \App\Support\Ruta::a('ventas.buscarClientes') }}"
          data-buscar-productos="{{ \App\Support\Ruta::a('ventas.buscarProductos') }}"
          data-registrar-cliente="{{ $puedeRegistrarCliente ? \App\Support\Ruta::a('clientes.store') : '' }}"
          data-carrito="{{ json_encode($carritoAnterior) }}"
          data-cliente="{{ json_encode($clienteAnterior) }}"
          data-iva="{{ $iva }}"
          data-icono-quitar="{{ asset('imagenes/icon-trash.svg') }}"
          {{-- Permisos de descuento: el gerente tiene límite (el administrador no). Si cobra un pedido o
               una cotización con su descuento ya permitido, no se vuelve a pedir --}}
          data-es-venta="1"
          data-descuento-maximo="{{ $limite['maximo'] ?? '' }}"
          data-quien-autoriza="{{ $limite['quienAutoriza'] }}"
          data-descuento-autorizado="{{ $descuentoYaPermitido ?? '' }}">
        @csrf
        {{-- ventas.js llena aquí los campos ocultos (cliente, productos, descuento, total) --}}
        <div id="camposOcultos"></div>
        @if ($pedidoACobrar)
            <input type="hidden" name="pedido" value="{{ $pedidoACobrar->idPedido }}">
        @endif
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
                                @if ($puedeRegistrarCliente)
                                    <button type="button" class="btn-app btn-app-outline" data-bs-toggle="modal" data-bs-target="#modalClienteRapido">
                                        Registrar nuevo cliente
                                    </button>
                                @endif
                            </div>
                            <div class="results-list mt-3 d-none" id="resultadosClientes" role="listbox" aria-label="Clientes encontrados"></div>
                            <p class="field-help m-0 mt-2">Si no eliges cliente, la venta queda como «Público en general».</p>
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

            {{-- ---------- Resumen de venta ---------- --}}
            <aside class="col-xl-4">
                <section class="panel resumen-venta">
                    <div class="panel-body d-flex flex-column gap-3">
                        <div class="pb-3 border-bottom">
                            <h2 class="panel-title m-0">Resumen de venta</h2>
                            <p class="panel-text m-0 mt-1" id="resumenConteo">0 productos · 0 piezas</p>
                        </div>

                        <div>
                            <div class="d-flex align-items-center justify-content-between">
                                <label for="descuento" class="fw-semibold text-dark">Descuento sobre el total</label>
                                <span class="field-help">{{ $limite['maximo'] !== null ? 'Hasta ' . \App\Support\LimiteDescuento::formato($limite['maximo']) . ' sin autorización' : 'Antes de IVA' }}</span>
                            </div>
                            <div class="d-flex gap-2 mt-2">
                                <div class="input-group">
                                    <input type="number" id="descuento" min="0" max="100" step="0.01" inputmode="decimal"
                                           value="{{ $descuentoAnterior ?? '' }}" class="form-control input-app" placeholder="0">
                                    <span class="input-group-text input-suffix">%</span>
                                </div>
                                <button type="button" class="btn-app btn-app-outline text-nowrap" id="aplicarDescuento">Aplicar</button>
                            </div>
                            <p class="field-help m-0 mt-1" id="descuentoAyuda">Porcentaje de 0 a 100.</p>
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

                        @if ($limite['maximo'] !== null)
                            {{-- Descuento mayor al límite del gerente: lo autoriza un administrador (javascript/vendedor/pedido.js) --}}
                            <div class="{{ $errors->has('autorizacion') ? '' : 'd-none' }}" id="bloqueAutorizacion">
                                @include('cajero.autorizacion', [
                                    'prefijo' => 'pedido',
                                    'titulo' => 'Autorización de ' . $limite['quienAutoriza'],
                                    'ayuda' => 'Esta venta tiene un descuento mayor a tu límite: lo autoriza ' . $limite['quienAutoriza'] . '.',
                                    'idAyuda' => 'ayudaAutorizacion',
                                ])
                            </div>
                        @endif

                        <div>
                            <label for="metodoPago" class="field-label-app">Método de pago</label>
                            <select id="metodoPago" name="metodoPago" class="form-select input-app @error('metodoPago') is-invalid @enderror">
                                @foreach ($metodosPago as $metodo)
                                    <option value="{{ $metodo->idMetodoPago }}" @selected($metodoElegido === (string) $metodo->idMetodoPago)>{{ $metodo->nombre }}</option>
                                @endforeach
                            </select>
                            @include('compartido.datosTransferencia', ['metodosPago' => $metodosPago])
                        </div>

                        {{-- Pagar todo o dejar saldo pendiente (sólo con cliente registrado) --}}
                        @php
                            $condicion = old('condicion', 'CONTADO');
                        @endphp
                        <div class="d-flex flex-column gap-2" id="bloqueCondicion">
                            <label class="config-opcion m-0">
                                <input type="radio" name="condicionPago" value="CONTADO" @checked($condicion !== 'CREDITO')>
                                <span><span class="fw-semibold text-dark">Paga todo ahora</span></span>
                            </label>
                            <label class="config-opcion m-0" id="opcionCredito">
                                <input type="radio" name="condicionPago" value="CREDITO" @checked($condicion === 'CREDITO')>
                                <span>
                                    <span class="fw-semibold text-dark">Paga una parte</span>
                                    <span class="field-help d-block" id="ayudaCredito">El resto queda pendiente a cuenta del cliente.</span>
                                </span>
                            </label>
                            <div class="d-none" id="bloquePagoInicial">
                                <label for="pagoInicial" class="field-label-app">¿Cuánto paga ahora?</label>
                                <div class="input-group">
                                    <span class="input-group-text input-prefix">$</span>
                                    <input type="number" id="pagoInicial" min="0" step="0.01" inputmode="decimal"
                                           value="{{ old('pagoInicial', '') }}" class="form-control input-app @error('condicion') is-invalid @enderror" placeholder="0.00">
                                </div>
                                <p class="field-help m-0 mt-1" id="ayudaPagoInicial"></p>
                            </div>
                        </div>

                        <div class="d-flex flex-column gap-2">
                            <button type="submit" class="btn-app btn-app-primary w-100" id="botonRegistrar" disabled>Registrar venta</button>
                            {{-- Las cotizaciones se hacen en la pestaña «Cotizar» (sin límite de existencias) --}}
                            <p class="field-help text-center m-0 mt-1">El inventario se actualiza al registrar.</p>
                        </div>
                    </div>
                </section>
            </aside>
        </div>
    </form>
@endsection

@push('modales')
    @if ($puedeRegistrarCliente)
        @include('administrador.ventas.modalClienteRapido')
    @endif
@endpush

@push('scripts')
    <script src="{{ asset('javascript/imprimir.js') }}"></script>
    {{-- pedido.js va ANTES de ventas.js: si el descuento pasa del límite, pide la autorización antes de enviar --}}
    <script src="{{ asset('javascript/vendedor/pedido.js') }}"></script>
    <script src="{{ asset('javascript/administrador/ventas.js') }}"></script>
@endpush
