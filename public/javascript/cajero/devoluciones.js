// Cajero · Pedidos → Devoluciones (cambios del sistema, parte seis).
// "Revisar": llena la ventana con los productos que manda el vendedor; el cajero dice cuáles
// llegaron bien y un gerente o administrador autoriza. "Rechazar": pide el porqué.
(function () {
  const $ = function (id) { return document.getElementById(id); };

  function dinero(n) {
    return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function celda(contenido, clase) {
    const td = document.createElement('td');
    if (clase) { td.className = clase; }
    if (contenido instanceof Node) { td.appendChild(contenido); } else { td.textContent = contenido; }
    return td;
  }

  // ---------- Revisar ----------
  const modal = $('modalDevolucionCaja');
  if (modal) {
    const form = $('formDevolucionCaja');
    const cuerpo = $('devolucionCajaRenglones');

    const cargar = function (url, datos) {
      form.action = url;
      $('devolucionCajaSubtitulo').textContent = datos.folio + ' · Venta ' + datos.venta + ' · ' + datos.cliente
        + (datos.vendedor ? ' · Pidió ' + datos.vendedor : '');
      const comentario = $('devolucionCajaComentario');
      comentario.textContent = datos.comentario ? 'Comentario del vendedor: «' + datos.comentario + '»' : '';
      comentario.classList.toggle('d-none', !datos.comentario);

      cuerpo.replaceChildren();
      let centavos = 0;
      datos.productos.forEach(function (p) {
        const tr = document.createElement('tr');
        const nombre = document.createElement('div');
        const titulo = document.createElement('div');
        titulo.className = 'cell-main';
        titulo.textContent = p.nombre;
        const codigo = document.createElement('div');
        codigo.className = 'cell-sub';
        codigo.textContent = p.codigo || '';
        nombre.appendChild(titulo);
        nombre.appendChild(codigo);

        const bien = document.createElement('input');
        bien.type = 'checkbox';
        bien.className = 'form-check-input';
        bien.name = 'regresa[' + p.id + ']';
        bien.value = '1';
        bien.checked = !!p.regresaInventario;
        bien.setAttribute('aria-label', p.nombre + ' en buen estado');

        tr.appendChild(celda(nombre));
        tr.appendChild(celda(String(p.cantidad), 'text-end'));
        tr.appendChild(celda(p.motivo || '—'));
        tr.appendChild(celda(bien, 'text-center'));
        tr.appendChild(celda(dinero(p.reembolso), 'text-end text-nowrap'));
        cuerpo.appendChild(tr);
        centavos += Math.round(p.reembolso * 100);
      });
      $('devolucionCajaTotal').textContent = dinero(centavos / 100);
      $('devolucionCajaBoton').disabled = false;
      $('devolucionCajaBoton').textContent = 'Registrar devolución';
    };

    modal.addEventListener('show.bs.modal', function (event) {
      const boton = event.relatedTarget;
      if (!boton || !boton.dataset.lote) { return; }
      cargar(boton.dataset.url, JSON.parse(boton.dataset.lote));
      $('devolucionCajaCorreo').value = '';
      $('devolucionCajaContrasena').value = '';
      const errores = $('devolucionCajaErrores');
      if (errores) { errores.remove(); }
    });

    form.addEventListener('submit', function (event) {
      const correo = $('devolucionCajaCorreo');
      const contrasena = $('devolucionCajaContrasena');
      correo.classList.toggle('is-invalid', correo.value.trim() === '');
      contrasena.classList.toggle('is-invalid', contrasena.value === '');
      if (correo.value.trim() === '' || contrasena.value === '') {
        event.preventDefault();
        (correo.value.trim() === '' ? correo : contrasena).focus();
        return;
      }
      $('devolucionCajaBoton').disabled = true;
      $('devolucionCajaBoton').textContent = 'Guardando…';
    });

    if (modal.dataset.reabrir) {
      const r = JSON.parse(modal.dataset.reabrir);
      cargar(r.url, r.datos);
      bootstrap.Modal.getOrCreateInstance(modal).show();
    }
  }

  // ---------- Rechazar ----------
  const rechazar = $('modalRechazarDevolucion');
  if (rechazar) {
    rechazar.addEventListener('show.bs.modal', function (event) {
      const boton = event.relatedTarget;
      if (!boton) { return; }
      $('formRechazarDevolucion').action = boton.dataset.url;
      $('rechazarDevolucionFolio').textContent = boton.dataset.folio;
      $('rechazarDevolucionRespuesta').value = '';
      $('rechazarDevolucionRespuesta').classList.remove('is-invalid');
      $('rechazarDevolucionBoton').disabled = false;
    });

    $('formRechazarDevolucion').addEventListener('submit', function (event) {
      const respuesta = $('rechazarDevolucionRespuesta');
      if (respuesta.value.trim() === '') {
        event.preventDefault();
        respuesta.classList.add('is-invalid');
        respuesta.focus();
        return;
      }
      $('rechazarDevolucionBoton').disabled = true;
    });
  }
})();
