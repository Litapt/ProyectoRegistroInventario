// Vendedor · Registrar / editar pedido: el descuento lo autoriza un gerente o administrador.
// Las cuentas las avisa javascript/administrador/ventas.js con el evento "venta:cuentas".
// Este archivo se carga ANTES que ventas.js para revisar la autorización antes de enviar.
// Si el pedido ya tenía su descuento autorizado y no cambia, no se vuelve a pedir. El servidor revisa todo.

(function () {
  const $ = (id) => document.getElementById(id);
  const form = $('formVenta');
  if (!form) { return; }

  const yaAutorizado = form.dataset.descuentoAutorizado === '' ? null : Number(form.dataset.descuentoAutorizado);
  const pedidaPorServidor = !$('bloqueAutorizacion').classList.contains('d-none');
  let descuento = 0;

  const necesita = () => descuento > 0 && !(yaAutorizado !== null && Math.abs(descuento - yaAutorizado) < 0.005);

  function pintar() {
    $('bloqueAutorizacion').classList.toggle('d-none', !necesita() && !pedidaPorServidor);
    if (necesita()) {
      const que = form.dataset.modo === 'cotizar' ? 'Esta cotización tiene ' : 'Este pedido tiene ';
      $('ayudaAutorizacion').textContent = que + descuento + ' % de descuento: lo autoriza un gerente o administrador.';
    }
  }

  form.addEventListener('venta:cuentas', function (e) { descuento = e.detail.descuento; pintar(); });

  form.addEventListener('submit', function (e) {
    if (!necesita()) { return; }
    for (const id of ['pedidoCorreo', 'pedidoContrasena']) {
      if ($(id).value.trim() === '') {
        e.preventDefault();
        e.stopImmediatePropagation();
        $(id).classList.add('is-invalid');
        $(id).focus();
        // "Mostrar cotización" usa el marco invisible: imprimir.js ya puso "Preparando…"
        setTimeout(function () {
          const mostrar = $('botonMostrarCotizacion');
          if (mostrar) { mostrar.textContent = 'Mostrar cotización'; }
        }, 10);
        return;
      }
    }
  });

  ['pedidoCorreo', 'pedidoContrasena'].forEach(function (id) {
    $(id).addEventListener('input', function () { $(id).classList.remove('is-invalid'); });
  });
})();
