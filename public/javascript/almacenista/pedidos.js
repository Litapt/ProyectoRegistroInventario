// Almacenista · Pedidos por surtir: llena "Detalles del pedido" (qué juntar y dónde está).
// La ventana de cancelar la llena javascript/vendedor/inicio.js (es la misma ventana).
(function () {
  const modal = document.getElementById('modalSurtirPedido');
  if (!modal) {
    return;
  }
  const $ = (id) => document.getElementById(id);

  modal.addEventListener('show.bs.modal', function (event) {
    const boton = event.relatedTarget;
    if (!boton) {
      return;
    }
    const p = JSON.parse(boton.dataset.pedido || '{}');

    $('surtirFolio').textContent = p.folio;
    $('surtirSubtitulo').textContent = 'Llegó el ' + p.fecha;
    $('surtirCliente').textContent = p.cliente;
    $('surtirClienteDatos').textContent = p.datosCliente || '';
    $('surtirTrabajador').textContent = p.trabajador || '';

    const cuerpo = $('surtirRenglones');
    cuerpo.innerHTML = '';
    (p.productos || []).forEach(function (r) {
      const fila = document.createElement('tr');
      const falta = r.cantidad > r.hay;
      const u = ' ' + (r.unidad || 'pza');
      [[r.codigo || '', 'text-muted small text-nowrap'], [r.nombre, 'cell-main'], [r.cantidad + u, 'text-end fw-semibold text-dark text-nowrap'],
       [r.hay + u, 'text-end text-nowrap' + (falta ? ' text-danger fw-semibold' : '')], [r.lugar || 'Sin asignar', 'text-nowrap']].forEach(function (par, i) {
        const celda = document.createElement('td');
        celda.textContent = par[0];
        celda.className = par[1];
        fila.appendChild(celda);
        // Después del código (columna 0) va la foto, para saber qué pieza buscar en el estante
        if (i === 0) { fila.appendChild(FotoProducto.celda(r.imagen, r.nombre)); }
      });
      cuerpo.appendChild(fila);
    });

    $('surtirFaltan').classList.toggle('d-none', !p.faltan);
    const form = $('surtirFormulario');
    form.classList.toggle('d-none', !p.surtir);
    form.action = p.surtir || '';
  });
})();
