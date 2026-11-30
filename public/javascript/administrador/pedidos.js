// Ventas · Pedidos (administrador y gerente): llena la ventana de detalles y la de cancelar.
// (Las mismas ventanas que el cajero y el vendedor: compartido/modalDetallePedido.)

(function () {
  const $ = (id) => document.getElementById(id);

  // ---------- Detalles del pedido ----------
  const modalDetalle = $('modalDetallePedido');
  if (modalDetalle) {
    modalDetalle.addEventListener('show.bs.modal', function (e) {
      const boton = e.relatedTarget;
      if (!boton) { return; }
      const p = JSON.parse(boton.dataset.pedido);

      $('pedidoFolio').textContent = p.folio;
      $('pedidoSubtitulo').textContent = 'Registrado el ' + p.fecha;
      $('pedidoCliente').textContent = p.cliente;
      $('pedidoClienteDatos').textContent = p.codigoCliente ? p.codigoCliente + ' · ' + (p.telefono || '') : '';
      $('pedidoTrabajador').textContent = p.trabajador || '';

      const cuerpo = $('pedidoRenglones');
      cuerpo.innerHTML = '';
      p.productos.forEach(function (r) {
        const fila = document.createElement('tr');
        [r.codigo, r.nombre, r.cantidad, r.precio, r.subtotal].forEach(function (valor, i) {
          const celda = document.createElement('td');
          celda.textContent = valor === null ? '' : valor;
          if (i >= 2) { celda.className = 'text-end text-nowrap'; }
          fila.appendChild(celda);
        });
        cuerpo.appendChild(fila);
      });

      $('pedidoSubtotal').textContent = p.subtotal;
      $('pedidoDescuentoFila').classList.toggle('d-none', !p.descuento);
      $('pedidoDescuento').textContent = p.descuento || '';
      $('pedidoIva').textContent = p.iva;
      $('pedidoTotal').textContent = p.total;

      [['pedidoCobrar', boton.dataset.cobrar], ['pedidoEditar', boton.dataset.editar]].forEach(function (par) {
        $(par[0]).classList.toggle('d-none', !par[1]);
        $(par[0]).href = par[1] || '#';
      });
    });
  }

  // ---------- Cancelar pedido ----------
  const modalCancelar = $('modalCancelarPedido');
  if (modalCancelar) {
    function preparar(datos) {
      $('formCancelarPedido').action = datos.url;
      $('cancelarPedidoFolio').textContent = datos.folio;
      $('cancelarPedidoDetalle').textContent = datos.detalle;
    }
    modalCancelar.addEventListener('show.bs.modal', function (e) {
      if (e.relatedTarget) { preparar(e.relatedTarget.dataset); }
    });
    // Si hubo un error, se vuelve a abrir sola
    if (modalCancelar.dataset.reabrir) {
      preparar(modalCancelar.dataset);
      bootstrap.Modal.getOrCreateInstance(modalCancelar).show();
    }
    $('formCancelarPedido').addEventListener('submit', function (e) {
      const boton = e.submitter;
      if (boton) { boton.disabled = true; boton.textContent = 'Cancelando…'; }
    });
  }
})();
