{{--
    "Registrar cliente" desde Ventas, Cotizar y Registrar pedido.
    Igual que la ventana de la pestaña Clientes (administrador/clientes/modalCliente): mismo título,
    mismos campos, mismo acomodo en dos columnas y mismo botón (cambios del sistema, parte 40).
    Se guarda sin salir de la venta (ventas.js lo manda a Administrador\ClienteController@store
    en JSON, con las mismas reglas) y el cliente queda elegido.
--}}
<div class="modal fade modal-app" id="modalClienteRapido" tabindex="-1" aria-labelledby="clienteRapidoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form class="modal-content" id="formClienteRapido" novalidate>
            <div class="modal-body d-flex flex-column gap-3">
                <div class="d-flex align-items-start justify-content-between gap-3 pb-3 border-bottom">
                    <div>
                        <h2 class="modal-app-title m-0" id="clienteRapidoTitulo">Registrar cliente</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                <div class="alert alert-danger mb-0 d-none" id="clienteRapidoErrores" role="alert"></div>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="clienteRapidoNombre" class="field-label-app">Nombre completo</label>
                        <input type="text" id="clienteRapidoNombre" name="nombre" maxlength="80" required
                               class="form-control input-app" placeholder="Nombre y apellidos">
                    </div>
                    <div class="col-md-6">
                        <label for="clienteRapidoTelefono" class="field-label-app">Teléfono</label>
                        <input type="tel" id="clienteRapidoTelefono" name="telefono" maxlength="20" required
                               data-formato="telefono" inputmode="numeric" autocomplete="off"
                               class="form-control input-app" placeholder="(612) 123-4567">
                    </div>
                    <div class="col-md-6">
                        <label for="clienteRapidoCorreo" class="field-label-app">Correo <span class="field-help">(opcional)</span></label>
                        <input type="email" id="clienteRapidoCorreo" name="correo" maxlength="120"
                               class="form-control input-app" placeholder="nombre@correo.com">
                    </div>
                    <div class="col-md-6">
                        <label for="clienteRapidoRfc" class="field-label-app">RFC <span class="field-help">(opcional)</span></label>
                        <input type="text" id="clienteRapidoRfc" name="rfc" maxlength="13"
                               class="form-control input-app mayusculas" placeholder="Ingresa el RFC">
                    </div>
                    <div class="col-md-6">
                        <label for="clienteRapidoDireccion" class="field-label-app">Dirección <span class="field-help">(opcional)</span></label>
                        <textarea id="clienteRapidoDireccion" name="direccion" rows="3" maxlength="255"
                                  class="form-control input-app" placeholder="Calle, número, colonia, ciudad y C.P."></textarea>
                    </div>
                    <div class="col-md-6">
                        <label for="clienteRapidoNotas" class="field-label-app">Notas <span class="field-help">(opcional)</span></label>
                        <textarea id="clienteRapidoNotas" name="notas" rows="3" maxlength="500"
                                  class="form-control input-app" placeholder="Agrega información relevante del cliente."></textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer justify-content-end gap-3">
                <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn-app btn-app-primary" id="clienteRapidoGuardar">Guardar</button>
            </div>
        </form>
    </div>
</div>
