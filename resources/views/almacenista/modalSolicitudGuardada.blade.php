{{--
    "Confirmación · Solicitud de cambios guardada" (Figma). Se abre sola al regresar al inventario
    después de "Guardar solicitud" (session('solicitudGuardada'): folio, producto y tipo).
--}}
<div class="modal fade modal-app" id="modalSolicitudGuardada" tabindex="-1" aria-labelledby="guardadaTitulo" aria-hidden="true" data-abrir-solo>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-body d-flex flex-column gap-3">
                <h2 class="modal-app-title m-0" id="guardadaTitulo">Solicitud guardada</h2>
                <span class="badge-estado badge-warning align-self-start">Pendiente de autorización</span>
                <p class="panel-text m-0">El gerente podrá revisarla y aceptarla después. Los cambios aún no se han aplicado.</p>
                <div>
                    <div class="fw-semibold text-dark">{{ $guardada['producto'] }}</div>
                    <div class="small text-muted">{{ $guardada['tipo'] }} · {{ $guardada['folio'] }}</div>
                </div>
                <div class="d-flex justify-content-between align-items-center gap-3">
                    <a href="{{ route('almacenista.solicitudes.index', ['estado' => 'pendientes']) }}" class="btn-text">Ver mis solicitudes</a>
                    <button type="button" class="btn-app btn-app-outline" data-bs-dismiss="modal">Entendido</button>
                </div>
            </div>
        </div>
    </div>
</div>
