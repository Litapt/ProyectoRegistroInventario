{{--
    Pantalla "Cotizar" (administrador/gerente, cajero y vendedor): cliente, productos, descuento y
    los botones "Mostrar cotización" (sólo imprime) y "Convertir a cotización" (la guarda con folio).

    A diferencia de vender, NO hay límite de existencias: se pueden cotizar más piezas de las que hay
    y también productos agotados (data-modo="cotizar" en javascript/administrador/ventas.js).
    Una cotización no aparta mercancía ni toca el inventario.

    La incluyen administrador/ventas/cotizar, cajero/cotizar y vendedor/cotizar con:
      $rutas = ['buscarClientes', 'buscarProductos', 'registrarCliente' (o null), 'vista', 'guardar' (o null)]
      $imprimir = fn (Pedido $cotizacion) => URL para imprimir la cotización guardada
      $conAutorizacion = true si quien cotiza tiene límite de descuento (vendedor y gerente): si lo pasa,
                         lo autoriza un gerente o administrador (al gerente, un administrador)
--}}
@php
    $dinero = fn ($n) => \App\Models\Producto::formatoPrecio($n);
    // Permisos de descuento (Configuración → Ventas): hasta cuánto da descuento sin pedir permiso
    $limite = \App\Support\LimiteDescuento::paraPantalla(auth()->user());
    $conAutorizacion = $conAutorizacion && $limite['maximo'] !== null;
@endphp

@if ($cotizacionGuardada)
    <div class="notice notice-ok d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
        <div>
            <div class="notice-title">Cotización {{ $cotizacionGuardada->folio }} · {{ $dinero($cotizacionGuardada->total) }}</div>
            <div class="notice-text">{{ $cotizacionGuardada->cliente?->nombre() ?? 'Público en general' }} · válida hasta el {{ $cotizacionGuardada->vigencia->format('d/m/Y') }}</div>
        </div>
        {{-- Imprime directo, sin abrir otra pestaña (javascript/imprimir.js). El enlace es por si falla. --}}
        <a href="{{ $imprimir($cotizacionGuardada) }}" class="btn-app btn-app-outline" data-imprimir>Imprimir cotización</a>
    </div>
@endif

@if ($errors->any())
    <div class="mb-4">@include('partials.errores')</div>
@endif

<form method="post" action="{{ $rutas['guardar'] ?? $rutas['vista'] }}" id="formVenta" novalidate autocomplete="off"
      data-modo="cotizar"
      data-buscar-clientes="{{ $rutas['buscarClientes'] }}"
      data-buscar-productos="{{ $rutas['buscarProductos'] }}"
      data-registrar-cliente="{{ $rutas['registrarCliente'] ?? '' }}"
      data-carrito="{{ json_encode($carritoAnterior) }}"
      data-cliente="{{ json_encode($clienteAnterior) }}"
      data-iva="{{ $iva }}"
      data-icono-quitar="{{ asset('imagenes/icon-trash.svg') }}"
      data-descuento-autorizado=""
      data-descuento-maximo="{{ $limite['maximo'] ?? '' }}"
      data-quien-autoriza="{{ $limite['quienAutoriza'] }}">
    @csrf
    {{-- ventas.js llena aquí los campos ocultos (cliente, productos, descuento, total) --}}
    <div id="camposOcultos"></div>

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
                            @if (!empty($rutas['registrarCliente']))
                                <button type="button" class="btn-app btn-app-outline" data-bs-toggle="modal" data-bs-target="#modalClienteRapido">
                                    Registrar nuevo cliente
                                </button>
                            @endif
                        </div>
                        <div class="results-list mt-3 d-none" id="resultadosClientes" role="listbox" aria-label="Clientes encontrados"></div>
                        <p class="field-help m-0 mt-2">Si no eliges cliente, la cotización queda como «Público en general».</p>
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
                        <h2 class="panel-title m-0">Resumen de la cotización</h2>
                        <p class="panel-text m-0 mt-1" id="resumenConteo">0 productos · 0 piezas</p>
                    </div>

                    <div>
                        <div class="d-flex align-items-center justify-content-between">
                            <label for="descuento" class="fw-semibold text-dark">Descuento sobre el total</label>
                            <span class="field-help">{{ $conAutorizacion ? 'Hasta ' . \App\Support\LimiteDescuento::formato($limite['maximo']) . ' sin autorización' : 'Antes de IVA' }}</span>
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

                    @if ($conAutorizacion)
                        {{-- Descuento mayor al límite: lo autoriza un gerente o administrador (javascript/vendedor/pedido.js) --}}
                        <div class="{{ $errors->has('autorizacion') ? '' : 'd-none' }}" id="bloqueAutorizacion">
                            @include('cajero.autorizacion', [
                                'prefijo' => 'pedido',
                                'titulo' => 'Autorización de ' . $limite['quienAutoriza'],
                                'ayuda' => 'Esta cotización tiene un descuento mayor a tu límite: lo autoriza ' . $limite['quienAutoriza'] . '.',
                                'idAyuda' => 'ayudaAutorizacion',
                            ])
                        </div>
                    @endif

                    <div class="d-flex flex-column gap-2">
                        <div class="d-flex flex-wrap gap-2">
                            <button type="submit" class="btn-app btn-app-primary flex-fill botones-cotizacion" id="botonMostrarCotizacion" disabled
                                    formaction="{{ $rutas['vista'] }}" formtarget="marcoImpresion">
                                Mostrar cotización
                            </button>
                            @if (!empty($rutas['guardar']))
                                <button type="submit" class="btn-app btn-app-soft flex-fill botones-cotizacion" id="botonConvertirCotizacion" disabled
                                        formaction="{{ $rutas['guardar'] }}">
                                    Convertir a cotización
                                </button>
                            @endif
                        </div>
                        <p class="field-help text-center m-0 mt-1">
                            Puedes cotizar más piezas de las que hay. Una cotización no aparta mercancía ni toca el inventario.
                        </p>
                    </div>
                </div>
            </section>
        </aside>
    </div>
</form>
