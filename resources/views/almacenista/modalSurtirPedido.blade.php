{{--
    "Detalles del pedido" del almacenista: qué piezas juntar, cuántas hay y dónde están.
    El botón "Ver detalles del pedido" trae data-pedido (JSON); javascript/almacenista/pedidos.js
    lo llena con textContent. "Entregar a caja" sólo aparece si alcanzan todas las piezas.
--}}
<div class="modal fade modal-app" id="modalSurtirPedido" tabindex="-1" aria-labelledby="surtirTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-body d-flex flex-column gap-3">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    <div>
                        <h2 class="modal-app-title m-0" id="surtirTitulo">Detalles del pedido</h2>
                        <p class="panel-text m-0 mt-1" id="surtirSubtitulo"></p>
                    </div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge-estado badge-primary" id="surtirFolio"></span>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                </div>
                <div class="row g-3 small">
                    <div class="col-sm-6"><div class="field-help">Cliente</div><div class="text-dark fw-semibold" id="surtirCliente"></div><div class="text-muted" id="surtirClienteDatos"></div></div>
                    <div class="col-sm-6"><div class="field-help">Lo mandó</div><div class="text-dark" id="surtirTrabajador"></div></div>
                </div>
                <div>
                    <div class="field-label-app">Productos</div>
                    <div class="table-responsive">
                        <table class="data-table">
                            <thead>
                                <tr><th>Código</th><th>Imagen</th><th>Producto</th><th class="text-end">Cantidad</th><th class="text-end">Existencias</th><th>Dónde está</th></tr>
                            </thead>
                            <tbody id="surtirRenglones"></tbody>
                        </table>
                    </div>
                </div>
                <p class="notice notice-danger m-0 d-none" id="surtirFaltan">No alcanzan las piezas de este pedido: avísale al vendedor o cancélalo.</p>
                <div class="d-flex justify-content-end gap-3 pt-3 border-top">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Regresar</button>
                    <form method="post" action="" class="m-0 d-none" id="surtirFormulario">
                        @csrf
                        @method('PATCH')
                        <button type="submit" class="btn-app btn-app-primary">Entregar a caja</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
