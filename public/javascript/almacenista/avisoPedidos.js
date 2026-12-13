// Aviso de "nuevo pedido para atender" (todas las pantallas del almacenista; lo carga almacenista/menu).
// Cada 20 segundos pregunta al servidor cuántos pedidos esperan y cuál es el más nuevo:
//   · actualiza el número de "Pedidos" en el menú y el botón grande del inicio;
//   · si llegó uno nuevo, muestra una ventanita en la esquina con el folio y un botón para verlo.
// Se acuerda (en este navegador) del último pedido que ya avisó, para no repetir el aviso al cambiar de pantalla.
(function () {
  const script = document.currentScript;
  if (!script || !window.fetch) { return; }

  const URL = script.dataset.url;
  const URL_PEDIDOS = script.dataset.urlPedidos;
  const CLAVE = 'rade.ultimoPedidoAvisado.' + (script.dataset.usuario || '');
  const CADA = 20000;

  function leer() { try { return Number(localStorage.getItem(CLAVE)) || null; } catch (e) { return null; } }
  function guardar(id) { try { localStorage.setItem(CLAVE, String(id)); } catch (e) { /* sin memoria: no pasa nada */ } }

  // ---------- Números en el menú y en el botón grande ----------

  function pintarConteo(total) {
    document.querySelectorAll('[data-pedidos-conteo]').forEach(function (n) {
      n.textContent = total;
      n.classList.toggle('d-none', total === 0);
    });
    document.querySelectorAll('[data-boton-pedidos]').forEach(function (b) {
      b.classList.toggle('hay-pedidos', total > 0);
      const numero = b.querySelector('[data-boton-pedidos-numero]');
      const texto = b.querySelector('[data-boton-pedidos-texto]');
      if (numero) { numero.textContent = total; }
      if (texto) { texto.textContent = total === 1 ? 'pedido pendiente' : 'pedidos pendientes'; }
    });
  }

  // ---------- La ventanita ----------

  function avisar(pedido, total) {
    const anterior = document.getElementById('avisoNuevoPedido');
    if (anterior) { anterior.remove(); }

    const caja = document.createElement('div');
    caja.id = 'avisoNuevoPedido';
    caja.className = 'aviso-pedido';
    caja.setAttribute('role', 'alert');

    const icono = document.createElement('span');
    icono.className = 'aviso-pedido-icono';
    icono.setAttribute('aria-hidden', 'true');

    const textos = document.createElement('div');
    textos.className = 'flex-grow-1';
    const titulo = document.createElement('div');
    titulo.className = 'aviso-pedido-titulo';
    titulo.textContent = 'Hay un nuevo pedido para atender';
    const detalle = document.createElement('div');
    detalle.className = 'aviso-pedido-detalle';
    detalle.textContent = pedido.folio + ' · ' + pedido.cliente + (total > 1 ? ' · ' + total + ' pendientes en total' : '');
    const ver = document.createElement('a');
    ver.href = URL_PEDIDOS;
    ver.className = 'btn-app btn-app-primary btn-app-sm mt-2';
    ver.textContent = 'Ver pedidos';
    textos.append(titulo, detalle, ver);

    const cerrar = document.createElement('button');
    cerrar.type = 'button';
    cerrar.className = 'aviso-pedido-cerrar';
    cerrar.setAttribute('aria-label', 'Cerrar aviso');
    cerrar.textContent = '×';
    cerrar.addEventListener('click', function () { caja.remove(); });

    caja.append(icono, textos, cerrar);
    document.body.appendChild(caja);
  }

  // ---------- Preguntar ----------

  let parar = false;

  function revisar() {
    if (parar || document.hidden) { return; }
    fetch(URL, { headers: { Accept: 'application/json', 'X-Sondeo': '1' }, credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 401 || r.status === 419) { parar = true; window.location.reload(); return null; } // se cerró la sesión
        return r.ok ? r.json() : null;
      })
      .then(function (datos) {
        if (!datos) { return; }
        pintarConteo(datos.total);

        const ultimo = datos.ultimo;
        if (!ultimo) { return; }
        const visto = leer();
        if (visto === null) { guardar(ultimo.id); return; } // primera vez en este navegador: no avisa lo que ya había
        if (ultimo.id > visto) {
          guardar(ultimo.id);
          // En la lista de pedidos ya se ve: sólo avisa en las demás pantallas
          if (window.location.href.split('?')[0] !== URL_PEDIDOS) { avisar(ultimo, datos.total); }
        }
      })
      .catch(function () { /* sin internet un momento: se vuelve a intentar */ });
  }

  revisar();
  setInterval(revisar, CADA);
  // Al regresar a la pestaña, revisa de inmediato
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { revisar(); } });
})();
