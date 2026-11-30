{{--
    "Eliminar producto · 1 Confirmación / 2 Motivo / 3 Autorización" (Figma).
    El producto NO se borra: se desactiva (un administrador lo puede reactivar).
    Paso 3: "Autorizar" (correo y contraseña de un gerente o administrador) o "Guardar solicitud".
    javascript/almacenista/inventario.js pone el producto; pasos.js cambia de paso.
--}}
<div class="modal fade modal-app" id="modalEliminarProducto" tabindex="-1" aria-labelledby="eliminarTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="" class="modal-content" id="formEliminarProducto" data-pasos autocomplete="off" novalidate>
            @csrf
            @method('PATCH')
            <div class="modal-body d-flex flex-column gap-3">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    @include('almacenista.pasos', ['pasos' => ['Confirmar', 'Motivo', 'Autorización']])
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                {{-- Paso 1 --}}
                <section data-paso="1" class="d-flex flex-column gap-3">
                    <div class="d-flex align-items-center gap-3">
                        <span class="modal-app-icon d-flex align-items-center justify-content-center">
                            <span class="icono" style="--icono: url('{{ asset('imagenes/icon-triangle-alert-md.svg') }}')"></span>
                        </span>
                        <h2 class="modal-app-title m-0" id="eliminarTitulo">Eliminar producto</h2>
                    </div>
                    <p class="fs-5 fw-semibold text-dark m-0">¿Seguro que deseas eliminar <span data-eliminar-nombre></span>?</p>
                    <p class="panel-text m-0">Sale del inventario y ya no se puede vender. Un administrador lo puede reactivar después.</p>
                    @include('almacenista.productos.tarjeta', ['producto' => null, 'idNombre' => 'eliminarNombre', 'idCodigo' => 'eliminarCodigo'])
                    <div class="notice notice-danger m-0">Antes de eliminar, deberás indicar el motivo y obtener la autorización de un gerente o administrador.</div>
                    <div class="d-flex justify-content-end gap-3 pt-3 border-top">
                        <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn-app btn-app-primary" data-ir-a="2">Continuar</button>
                    </div>
                </section>

                {{-- Paso 2 --}}
                <section data-paso="2" class="d-flex flex-column gap-3" hidden>
                    <h2 class="modal-app-title m-0">Especificar motivo</h2>
                    <div class="tarjeta-gris">
                        <div class="fw-semibold text-dark" data-eliminar-nombre></div>
                        <div class="small text-muted" data-eliminar-codigo></div>
                    </div>
                    <div>
                        <div class="d-flex justify-content-between align-items-end">
                            <label for="eliminarMotivo" class="field-label-app">Motivo de la eliminación *</label>
                            <button type="button" class="btn-text border-0 bg-transparent p-0 mb-2" data-limpiar="motivo">Limpiar</button>
                        </div>
                        <textarea id="eliminarMotivo" name="motivo" rows="4" maxlength="500" data-requerido
                                  class="form-control input-app" placeholder="Escribe por qué necesitas eliminar este producto…"></textarea>
                        <p class="field-help m-0 mt-1">Obligatorio · Queda guardado en el historial del producto.</p>
                    </div>
                    <div class="d-flex justify-content-between gap-3 pt-3 border-top">
                        <button type="button" class="btn-app btn-app-outline" data-ir-a="1">Atrás</button>
                        <button type="button" class="btn-app btn-app-primary" data-ir-a="3">Confirmar motivo</button>
                    </div>
                </section>

                {{-- Paso 3 --}}
                <section data-paso="3" class="d-flex flex-column gap-3" hidden>
                    <h2 class="modal-app-title m-0">Datos del gerente</h2>
                    <p class="text-danger m-0">Se requiere autorización para eliminar este producto.</p>
                    <div class="tarjeta-gris">
                        <div class="fw-semibold text-dark" data-eliminar-nombre></div>
                        <div class="small text-muted" data-eliminar-codigo></div>
                    </div>
                    @include('cajero.autorizacion', ['prefijo' => 'eliminar', 'reabrir' => false, 'titulo' => 'Correo y contraseña del gerente o administrador'])
                    <div>
                        <div class="field-help">Motivo confirmado</div>
                        <p class="text-dark m-0 texto-motivo" data-motivo-confirmado></p>
                    </div>
                    <p class="field-help m-0">«Guardar solicitud» no elimina nada todavía: el gerente la autoriza después.</p>
                    <div class="d-flex flex-wrap justify-content-between gap-2 pt-3 border-top">
                        <button type="button" class="btn-app btn-app-outline" data-ir-a="2">Atrás</button>
                        <div class="d-flex flex-wrap justify-content-end gap-2">
                            <button type="submit" name="accion" value="solicitud" class="btn-app btn-app-soft" data-enviar>Guardar solicitud</button>
                            <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                            <button type="submit" name="accion" value="autorizar" class="btn-app btn-app-danger" data-enviar data-pide-autorizacion>Autorizar</button>
                        </div>
                    </div>
                </section>
            </div>
        </form>
    </div>
</div>
