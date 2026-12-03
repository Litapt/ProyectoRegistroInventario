// Solicitudes de inventario (almacenista y panel): llena "Detalle de la solicitud" y
// pone la dirección correcta en las ventanas "Autorizar" y "Rechazar".
(function () {
  const detalle = document.getElementById('modalDetalleSolicitud');
  if (detalle) {
    detalle.addEventListener('show.bs.modal', function (event) {
      const boton = event.relatedTarget;
      if (!boton) {
        return;
      }
      const datos = JSON.parse(boton.dataset.solicitud || '{}');
      detalle.querySelectorAll('[data-detalle]').forEach(function (e) {
        e.textContent = datos[e.dataset.detalle] || (e.dataset.detalle === 'respuesta' ? '' : '—');
      });
      if (datos.respuesta) {
        detalle.querySelector('[data-detalle="respuesta"]').textContent = '«' + datos.respuesta + '»';
      }
      const cuerpo = detalle.querySelector('#detalleCambios tbody');
      cuerpo.innerHTML = '';
      (datos.cambios || []).forEach(function (c) {
        const fila = document.createElement('tr');
        [['campo', ''], ['antes', 'antes'], ['despues', 'text-dark fw-semibold']].forEach(function (par) {
          const celda = document.createElement('td');
          celda.textContent = c[par[0]];
          if (par[1]) {
            celda.className = par[1];
          }
          fila.appendChild(celda);
        });
        cuerpo.appendChild(fila);
      });
      const esEdicion = !datos.aviso;
      detalle.querySelector('#detalleCambios').classList.toggle('d-none', !esEdicion);
      const aviso = detalle.querySelector('#detalleEliminar');
      aviso.textContent = datos.aviso || '';
      aviso.classList.toggle('d-none', esEdicion);
      detalle.querySelector('#detalleResuelta').classList.toggle('d-none', !datos.responsable);
    });
  }

  // Ventanas con formulario: el botón trae data-url, data-folio y data-producto
  ['modalAutorizarSolicitud', 'modalRechazarSolicitud', 'modalResolverIncidencia'].forEach(function (id) {
    const modal = document.getElementById(id);
    if (!modal) {
      return;
    }
    modal.addEventListener('show.bs.modal', function (event) {
      const boton = event.relatedTarget;
      if (!boton) {
        return;
      }
      const form = modal.querySelector('form');
      form.action = boton.dataset.url;
      form.reset();
      modal.querySelectorAll('[data-folio]').forEach(function (e) { e.textContent = boton.dataset.folio; });
      modal.querySelectorAll('[data-producto]').forEach(function (e) { e.textContent = boton.dataset.producto; });
      modal.querySelectorAll('[data-tipo]').forEach(function (e) { e.textContent = boton.dataset.tipo; });
      // Resolver incidencia: de entrada, las piezas reportadas (sin pasar de las que hay)
      const baja = modal.querySelector('[name="piezasDeBaja"]');
      if (baja && boton.dataset.piezas !== undefined) {
        const hay = +boton.dataset.existencia;
        baja.max = hay;
        baja.value = Math.min(+boton.dataset.piezas, hay);
        modal.querySelector('#resolverBajaAyuda').textContent = 'Pon 0 si las piezas siguen sirviendo. Hay ' + hay + ' en inventario.';
      }
    });
    modal.querySelector('form').addEventListener('submit', function (event) {
      const comentario = this.querySelector('[name="comentario"][required]');
      if (comentario && comentario.value.trim().length < 5) {
        event.preventDefault();
        comentario.classList.add('is-invalid');
        comentario.focus();
        return;
      }
      const vacio = Array.from(this.querySelectorAll('[name="correo_autoriza"], [name="contrasena_autoriza"]')).find(function (c) { return c.value.trim() === ''; });
      if (vacio) {
        event.preventDefault();
        vacio.classList.add('is-invalid');
        vacio.focus();
        return;
      }
      this.querySelector('[type=submit]').disabled = true;
    });
  });
})();
