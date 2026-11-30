{{--
    "Detalle de la solicitud" de inventario (edición o eliminación de un producto).
    El botón trae data-solicitud = Solicitud::datosDetalleInventario() en JSON;
    javascript/solicitudesInventario.js llena la ventana (con textContent: nada de HTML).
--}}
<div class="modal fade modal-app" id="modalDetalleSolicitud" tabindex="-1" aria-labelledby="detalleSolicitudTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-body d-flex flex-column gap-3">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    <div>
                        <h2 class="modal-app-title m-0" id="detalleSolicitudTitulo">Detalle de la solicitud</h2>
                        <p class="panel-text m-0 mt-1"><span data-detalle="tipo"></span> · <span data-detalle="folio"></span></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="tarjeta-gris">
                    <div class="fw-semibold text-dark" data-detalle="producto"></div>
                    <div class="small text-muted" data-detalle="codigo"></div>
                </div>
                <div class="row g-3 small">
                    <div class="col-sm-6"><div class="field-help">Pidió</div><div class="text-dark" data-detalle="solicito"></div><div class="text-muted" data-detalle="fecha"></div></div>
                    <div class="col-sm-6"><div class="field-help">Motivo</div><div class="text-dark texto-motivo" data-detalle="motivo"></div></div>
                </div>
                <div id="detalleCambios">
                    <div class="field-label-app">Cambios que se piden</div>
                    <div class="table-responsive">
                        <table class="data-table tabla-cambios">
                            <thead><tr><th>Campo</th><th>Antes</th><th>Después</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
                <p class="notice notice-danger m-0 d-none" id="detalleEliminar">Se pide eliminar (desactivar) este producto del inventario.</p>
                <div class="small d-none" id="detalleResuelta">
                    <div class="field-help">Resolvió</div>
                    <div class="text-dark"><span data-detalle="responsable"></span> · <span data-detalle="fechaResolucion"></span></div>
                    <div class="text-muted" data-detalle="respuesta"></div>
                </div>
                <div class="d-flex justify-content-end pt-3 border-top">
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>
</div>
