{{--
    Ventana "Solicitar devolución" del VENDEDOR (cambios del sistema, parte seis).
    Ve los productos del pedido, marca los que el cliente regresa y a cada uno le pone piezas y motivo.
    No se registra aquí: se MANDA A CAJA, donde el cajero recibe las piezas y regresa el dinero
    (con la autorización de un gerente o administrador).
    La llena javascript/vendedor/devolucion.js con los datos del botón (Venta::datosParaDevolucion(true)).
    Si el servidor regresa un error, se vuelve a abrir con lo que se había marcado.
--}}
@php
    $reabrir = $ventaADevolver && !$ventaADevolver->estaCancelada();
    // Motivos de piezas que no se deben volver a vender (quitan la palomita de "buen estado")
    $noRevender = ['dañad', 'defectuos', 'falla', 'garantía', 'garantia', 'incomplet'];
@endphp

<div class="modal fade modal-app" id="modalSolicitarDevolucion" tabindex="-1" aria-labelledby="solicitarDevolucionTitulo" aria-hidden="true"
     @if ($reabrir)
         data-reabrir="{{ json_encode([
             'url' => route('vendedor.ventas.devolucion', $ventaADevolver),
             'datos' => $ventaADevolver->datosParaDevolucion(true),
             'productos' => old('productos', []),
         ]) }}"
     @endif>
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form method="post" action="" class="modal-content" id="formSolicitarDevolucion" autocomplete="off" novalidate>
            @csrf
            <div class="modal-body d-flex flex-column gap-3">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    <div>
                        <h2 class="modal-app-title m-0" id="solicitarDevolucionTitulo">Solicitar devolución</h2>
                        <p class="panel-text fs-6 m-0 mt-1" id="solicitarDevolucionSubtitulo"></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                @if ($reabrir && $errors->has('devolucion'))
                    <div class="alert alert-danger mb-0" role="alert" id="solicitarDevolucionErrores">
                        @foreach ($errors->get('devolucion') as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                @endif

                <p class="panel-text m-0">Marca los productos que el cliente regresa y ponle a cada uno sus piezas y el motivo.</p>

                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="text-center">Devolver</th>
                                <th>Producto</th>
                                <th class="text-end">Piezas</th>
                                <th>Motivo</th>
                                <th class="text-center">Buen estado</th>
                            </tr>
                        </thead>
                        <tbody id="solicitarDevolucionRenglones"></tbody>
                    </table>
                </div>
                <p class="field-help m-0">«Buen estado»: las piezas regresan al inventario. Si llegaron dañadas, quita la palomita. El cajero lo revisa al recibirlas.</p>

                <div>
                    <label for="solicitarDevolucionComentario" class="field-label-app">Comentario <span class="field-help">(opcional)</span></label>
                    <textarea id="solicitarDevolucionComentario" name="comentario" rows="2" maxlength="500" class="form-control input-app"
                              placeholder="Ej. era para Jetta 2015, no 2018">{{ $reabrir ? old('comentario') : '' }}</textarea>
                </div>

                <div class="tarjeta-gris d-flex align-items-center justify-content-between">
                    <span class="fw-semibold text-dark">Reembolso al cliente (aprox.)</span>
                    <span class="summary-total fs-4" id="solicitarDevolucionReembolso">$0.00</span>
                </div>

                <p class="field-help m-0">La solicitud se manda a caja: el cajero recibe las piezas y regresa el dinero con la autorización de un gerente o administrador.</p>
            </div>

            <div class="modal-footer justify-content-end gap-3">
                <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-app btn-app-primary" id="solicitarDevolucionBoton" disabled>Mandar a caja</button>
            </div>
        </form>
    </div>
</div>

{{-- Lista de motivos que el javascript copia en cada producto --}}
<template id="plantillaMotivoDevolucion">
    <select class="form-select input-app" aria-label="Motivo de la devolución">
        <option value="">Selecciona el motivo</option>
        @foreach ($motivosDevolucion as $motivo)
            <option value="{{ $motivo->idMotivo }}"
                    data-danado="{{ \Illuminate\Support\Str::contains(mb_strtolower($motivo->nombre), $noRevender) ? '1' : '' }}">{{ $motivo->nombre }}</option>
        @endforeach
    </select>
</template>
