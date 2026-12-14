// Vendedor · ventana "Solicitar devolución" (cambios del sistema, parte seis).
// Muestra los productos del pedido: marca los que se devuelven, con sus piezas y su motivo.
// La solicitud se manda a caja (ahí el cajero regresa el dinero).
(function () {
  const modal = document.getElementById('modalSolicitarDevolucion');
  if (!modal) {
    return;
  }

  const $ = function (id) { return document.getElementById(id); };
  const form = $('formSolicitarDevolucion');
  const cuerpo = $('solicitarDevolucionRenglones');
  const boton = $('solicitarDevolucionBoton');
  const plantilla = $('plantillaMotivoDevolucion');

  function dinero(n) {
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function celda(hijo, clase) {
    const td = document.createElement('td');
    if (clase) { td.className = clase; }
    if (hijo) { td.appendChild(hijo); }
    return td;
  }

  // Lo que el cliente recibiría y si se puede mandar (al menos un producto marcado con todo bien)
  function actualizar() {
    let centavos = 0;
    let marcados = 0;
    let completos = true;
    cuerpo.querySelectorAll('tr').forEach(function (tr) {
      const marcar = tr.querySelector('[data-devolver]');
      const cantidad = tr.querySelector('[data-cantidad]');
      const motivo = tr.querySelector('select');
      const activo = marcar.checked;
      cantidad.disabled = !activo;
      motivo.disabled = !activo;
      tr.querySelector('[data-inventario]').disabled = !activo;
      tr.classList.toggle('text-muted', !activo);
      if (!activo) {
        cantidad.classList.remove('is-invalid');
        motivo.classList.remove('is-invalid');
        return;
      }
      marcados++;
      const max = parseInt(cantidad.max, 10);
      const n = /^\d+$/.test(cantidad.value) ? parseInt(cantidad.value, 10) : 0;
      const piezasBien = n >= 1 && n <= max;
      cantidad.classList.toggle('is-invalid', !piezasBien);
      if (!piezasBien || !motivo.value) { completos = false; }
      if (piezasBien) { centavos += Math.round(parseFloat(tr.dataset.porPieza) * 100) * n; }
    });
    $('solicitarDevolucionReembolso').textContent = dinero(centavos / 100);
    boton.disabled = marcados === 0;
    return marcados > 0 && completos;
  }

  function renglon(r, antes) {
    const tr = document.createElement('tr');
    tr.dataset.porPieza = r.porPieza;
    const nombre = 'productos[' + r.id + ']';

    const marcar = document.createElement('input');
    marcar.type = 'checkbox';
    marcar.className = 'form-check-input';
    marcar.name = nombre + '[devolver]';
    marcar.value = '1';
    marcar.dataset.devolver = '1';
    marcar.setAttribute('aria-label', 'Devolver ' + r.nombre);
    marcar.checked = !!(antes && antes.devolver);

    const producto = document.createElement('div');
    const titulo = document.createElement('div');
    titulo.className = 'cell-main';
    titulo.textContent = r.nombre;
    const sub = document.createElement('div');
    sub.className = 'cell-sub';
    sub.textContent = (r.codigo || '') + ' · se vendieron ' + r.vendidas + ' · puedes devolver ' + r.disponibles;
    producto.appendChild(titulo);
    producto.appendChild(sub);

    const cantidad = document.createElement('input');
    cantidad.type = 'number';
    cantidad.className = 'form-control input-app text-end';
    cantidad.style.maxWidth = '6rem';
    cantidad.min = '1';
    cantidad.max = String(r.disponibles);
    cantidad.step = '1';
    cantidad.name = nombre + '[cantidad]';
    cantidad.dataset.cantidad = '1';
    cantidad.setAttribute('aria-label', 'Piezas de ' + r.nombre);
    cantidad.value = antes && antes.cantidad ? antes.cantidad : '1';
    const cajaCantidad = document.createElement('div');
    cajaCantidad.className = 'd-flex justify-content-end';
    cajaCantidad.appendChild(cantidad);

    const motivo = plantilla.content.firstElementChild.cloneNode(true);
    motivo.name = nombre + '[motivo]';
    motivo.value = antes && antes.motivo ? String(antes.motivo) : '';

    const inventario = document.createElement('input');
    inventario.type = 'checkbox';
    inventario.className = 'form-check-input';
    inventario.name = nombre + '[regresaInventario]';
    inventario.value = '1';
    inventario.dataset.inventario = '1';
    inventario.setAttribute('aria-label', 'Piezas de ' + r.nombre + ' en buen estado');
    inventario.checked = antes ? !!antes.regresaInventario : true;

    // Un motivo de pieza dañada quita la palomita de "buen estado" (se puede volver a poner)
    motivo.addEventListener('change', function () {
      const opcion = motivo.options[motivo.selectedIndex];
      if (opcion && opcion.value) { inventario.checked = !opcion.dataset.danado; }
      motivo.classList.remove('is-invalid');
      actualizar();
    });
    marcar.addEventListener('change', actualizar);
    cantidad.addEventListener('input', actualizar);

    tr.appendChild(celda(marcar, 'text-center'));
    tr.appendChild(celda(producto));
    tr.appendChild(celda(cajaCantidad));
    tr.appendChild(celda(motivo));
    tr.appendChild(celda(inventario, 'text-center'));
    return tr;
  }

  function cargar(url, datos, anteriores) {
    form.action = url;
    $('solicitarDevolucionSubtitulo').textContent = 'Venta ' + datos.folio + ' · ' + datos.cliente;
    cuerpo.replaceChildren();
    datos.renglones.forEach(function (r) {
      cuerpo.appendChild(renglon(r, anteriores ? anteriores[r.id] : null));
    });
    // Si sólo hay un producto, ya va marcado
    if (datos.renglones.length === 1 && !anteriores) {
      cuerpo.querySelector('[data-devolver]').checked = true;
    }
    boton.textContent = 'Mandar a caja';
    actualizar();
  }

  modal.addEventListener('show.bs.modal', function (event) {
    const origen = event.relatedTarget;
    if (!origen || !origen.dataset.devolucion) { return; }
    cargar(origen.dataset.url, JSON.parse(origen.dataset.devolucion), null);
    $('solicitarDevolucionComentario').value = '';
    const errores = $('solicitarDevolucionErrores');
    if (errores) { errores.remove(); }
  });

  form.addEventListener('submit', function (event) {
    if (!actualizar()) {
      event.preventDefault();
      // Marca lo que falta: motivo vacío o piezas fuera de rango
      let primero = null;
      cuerpo.querySelectorAll('tr').forEach(function (tr) {
        if (!tr.querySelector('[data-devolver]').checked) { return; }
        const motivo = tr.querySelector('select');
        if (!motivo.value) {
          motivo.classList.add('is-invalid');
          primero = primero || motivo;
        }
        const cantidad = tr.querySelector('[data-cantidad]');
        if (cantidad.classList.contains('is-invalid')) { primero = primero || cantidad; }
      });
      if (primero) { primero.focus(); }
      return;
    }
    boton.disabled = true;
    boton.textContent = 'Mandando…';
  });

  if (modal.dataset.reabrir) {
    const r = JSON.parse(modal.dataset.reabrir);
    cargar(r.url, r.datos, Array.isArray(r.productos) ? null : r.productos);
    bootstrap.Modal.getOrCreateInstance(modal).show();
  }
})();
