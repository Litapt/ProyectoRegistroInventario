// Inventario del almacenista: llena la ventana "Eliminar producto" con la pieza del renglón,
// la regresa al paso 1 cada vez que se abre y abre sola la ventana "Solicitud guardada".
(function () {
  const modal = document.getElementById('modalEliminarProducto');
  if (modal) {
    const form = modal.querySelector('form');
    modal.addEventListener('show.bs.modal', function (event) {
      const boton = event.relatedTarget;
      if (!boton) {
        return;
      }
      form.action = boton.dataset.url;
      form.reset();
      form.querySelectorAll('.is-invalid').forEach(function (c) { c.classList.remove('is-invalid'); });
      form.querySelectorAll('[data-enviar]').forEach(function (b) { b.disabled = false; });
      document.getElementById('eliminarNombre').textContent = boton.dataset.nombre;
      document.getElementById('eliminarCodigo').textContent = boton.dataset.codigo;
      form.querySelectorAll('[data-eliminar-nombre]').forEach(function (e) { e.textContent = boton.dataset.nombre; });
      form.querySelectorAll('[data-eliminar-codigo]').forEach(function (e) { e.textContent = boton.dataset.codigo; });
      if (form.irAlPaso) {
        form.irAlPaso(1);
      }
    });
  }

  // Ventana "Registrar incidencia" de la pieza
  const incidencia = document.getElementById('modalIncidenciaPieza');
  if (incidencia) {
    const form = incidencia.querySelector('form');
    incidencia.addEventListener('show.bs.modal', function (event) {
      const boton = event.relatedTarget;
      if (!boton) {
        return;
      }
      form.action = boton.dataset.url;
      form.reset();
      form.querySelectorAll('.is-invalid').forEach(function (c) { c.classList.remove('is-invalid'); });
      form.querySelectorAll('[data-enviar]').forEach(function (b) { b.disabled = false; });
      form.querySelectorAll('[data-pieza-nombre]').forEach(function (e) { e.textContent = boton.dataset.nombre; });
      form.querySelectorAll('[data-pieza-codigo]').forEach(function (e) { e.textContent = boton.dataset.codigo; });
      form.querySelectorAll('[data-pieza-existencia]').forEach(function (e) { e.textContent = boton.dataset.existencia; });
      // No se pueden dar de baja más piezas de las que hay
      const cantidad = form.querySelector('[name="cantidad"]');
      cantidad.max = Math.max(1, +boton.dataset.existencia);
      if (form.irAlPaso) {
        form.irAlPaso(1);
      }
    });
  }

  const guardada = document.getElementById('modalSolicitudGuardada');
  if (guardada && window.bootstrap) {
    bootstrap.Modal.getOrCreateInstance(guardada).show();
  }
})();
