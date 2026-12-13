{{--
    "Registrar incidencia" desde el inventario (Figma: Confirmar → Autorización).
    1 Confirmar · 2 Detalles (tipo, piezas, prioridad y descripción) · 3 Autorización:
      "Autorizar"        → se registra y esas piezas se dan de baja del inventario ya;
      "Guardar solicitud" → queda abierta en Alertas y el gerente decide después.
    javascript/almacenista/inventario.js pone el producto; pasos.js cambia de paso.
--}}
<div class="modal fade modal-app" id="modalIncidenciaPieza" tabindex="-1" aria-labelledby="incidenciaPiezaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="" class="modal-content" id="formIncidenciaPieza" data-pasos autocomplete="off" novalidate>
            @csrf
            <div class="modal-body d-flex flex-column gap-3">
                <div class="d-flex align-items-start justify-content-between gap-3">
                    @include('almacenista.pasos', ['pasos' => ['Confirmar', 'Detalles', 'Autorización']])
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>

                {{-- Paso 1 --}}
                <section data-paso="1" class="d-flex flex-column gap-3">
                    <h2 class="modal-app-title m-0" id="incidenciaPiezaTitulo">Registrar incidencia</h2>
                    <p class="fs-5 fw-semibold text-dark m-0">¿Seguro que deseas registrar una incidencia?</p>
                    <p class="panel-text m-0">Quedará registrada en el historial y la recibirán el gerente y el administrador.</p>
                    <div class="tarjeta-gris">
                        <div class="fw-semibold text-dark" data-pieza-nombre></div>
                        <div class="small text-muted"><span data-pieza-codigo></span> · <span data-pieza-existencia></span> en existencia</div>
                    </div>
                    <div class="notice notice-info m-0">Antes de registrarla, deberás indicar el problema y obtener la autorización de un gerente o administrador (o guardarla como solicitud).</div>
                    <div class="d-flex justify-content-end gap-3 pt-3 border-top">
                        <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn-app btn-app-primary" data-ir-a="2">Continuar</button>
                    </div>
                </section>

                {{-- Paso 2 --}}
                <section data-paso="2" class="d-flex flex-column gap-3" hidden>
                    <h2 class="modal-app-title m-0">¿Qué le pasa a la pieza?</h2>
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="incTipoPieza" class="field-label-app">Tipo de incidencia</label>
                            <select id="incTipoPieza" name="tipo" required class="form-select input-app">
                                <option value="">Selecciona el tipo</option>
                                @foreach ($tiposIncidencia as $tipo)
                                    <option value="{{ $tipo->idMotivo }}">{{ $tipo->nombre }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label for="incCantidadPieza" class="field-label-app">Piezas</label>
                            <input type="number" id="incCantidadPieza" name="cantidad" min="1" step="1" value="1" required class="form-control input-app"
                                   data-tope-mensaje="Sólo hay {max} en existencia: no puedes reportar más piezas de las que hay.">
                        </div>
                        <div class="col-6">
                            <label for="incPrioridadPieza" class="field-label-app">Prioridad</label>
                            <select id="incPrioridadPieza" name="prioridad" required class="form-select input-app">
                                @foreach (\App\Models\Solicitud::PRIORIDADES as $clave => $texto)
                                    <option value="{{ $clave }}" @selected($clave === 'MEDIA')>{{ $texto }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label for="incDescripcionPieza" class="field-label-app">Descripción <span class="field-help">(opcional)</span></label>
                            <textarea id="incDescripcionPieza" name="descripcion" rows="3" maxlength="500" data-motivo
                                      class="form-control input-app" placeholder="Ej. 2 juegos llegaron con el material fracturado"></textarea>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between gap-3 pt-3 border-top">
                        <button type="button" class="btn-app btn-app-outline" data-ir-a="1">Atrás</button>
                        <button type="button" class="btn-app btn-app-primary" data-ir-a="3">Continuar</button>
                    </div>
                </section>

                {{-- Paso 3 --}}
                <section data-paso="3" class="d-flex flex-column gap-3" hidden>
                    <h2 class="modal-app-title m-0">Datos del gerente</h2>
                    <p class="text-danger m-0">Se requiere autorización para enviar este reporte.</p>
                    <div class="tarjeta-gris">
                        <div class="fw-semibold text-dark" data-pieza-nombre></div>
                        <div class="small text-muted" data-pieza-codigo></div>
                    </div>
                    @include('cajero.autorizacion', ['prefijo' => 'incidencia', 'reabrir' => false, 'titulo' => 'Correo y contraseña del gerente o administrador'])
                    <div>
                        <div class="field-help">Problema confirmado</div>
                        <p class="text-dark m-0 texto-motivo" data-motivo-confirmado></p>
                    </div>
                    <p class="field-help m-0">«Autorizar» da de baja esas piezas del inventario en ese momento. «Guardar solicitud» la deja abierta para que el gerente decida.</p>
                    <div class="d-flex flex-wrap justify-content-between gap-2 pt-3 border-top">
                        <button type="button" class="btn-app btn-app-outline" data-ir-a="2">Atrás</button>
                        <div class="d-flex flex-wrap justify-content-end gap-2">
                            <button type="submit" name="accion" value="solicitud" class="btn-app btn-app-soft" data-enviar>Guardar solicitud</button>
                            <button type="submit" name="accion" value="autorizar" class="btn-app btn-app-danger" data-enviar data-pide-autorizacion>Autorizar</button>
                        </div>
                    </div>
                </section>
            </div>
        </form>
    </div>
</div>
