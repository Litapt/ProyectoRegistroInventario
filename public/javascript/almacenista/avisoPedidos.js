// Aviso de "nuevo pedido para atender" (todas las pantallas del almacenista; lo carga almacenista/menu).
// Funciona EN TODO MOMENTO mientras la sesión esté abierta, aunque el pedido se haga en otra computadora:
// cada 20 segundos pregunta al servidor cuántos pedidos esperan y cuál es el más nuevo, y
//   · actualiza el número de "Pedidos" en el menú, el botón grande (naranja) del inicio y el título de la pestaña;
//   · si llegó uno nuevo, muestra una ventanita en la esquina con el folio, suena un "ding" y, si el navegador
//     lo permite, manda también un aviso del sistema (se ve aunque esté en otra pestaña o ventana).
// Sigue preguntando aunque la pestaña esté en segundo plano (el navegador lo hace un poco más lento).
// Se acuerda (en este navegador) del último pedido que ya avisó, para no repetir el aviso al cambiar de pantalla.
(function () {
  const script = document.currentScript;
  if (!script || !window.fetch) { return; }

  const URL = script.dataset.url;
  const URL_PEDIDOS = script.dataset.urlPedidos;
  const CLAVE = 'rade.ultimoPedidoAvisado.' + (script.dataset.usuario || '');
  const CADA = 20000;

  // null = nunca ha preguntado en este navegador · 0 = no había pedidos · n = id del último pedido avisado
  function leer() {
    try {
      const v = localStorage.getItem(CLAVE);
      return v === null ? null : (Number(v) || 0);
    } catch (e) { return null; }
  }
  function guardar(id) { try { localStorage.setItem(CLAVE, String(id)); } catch (e) { /* sin memoria: no pasa nada */ } }

  // ---------- Números en el menú y en el botón grande ----------

  const TITULO = document.title.replace(/^\(\d+\)\s*/, '');

  function pintarConteo(total) {
    // El número también en la pestaña del navegador: "(2) Inicio · RADE"
    document.title = total > 0 ? '(' + total + ') ' + TITULO : TITULO;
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
    // En la lista de pedidos el botón la actualiza (la lista no se recarga sola)
    const enLaLista = window.location.href.split(/[?#]/)[0] === URL_PEDIDOS;
    const ver = document.createElement('a');
    ver.href = URL_PEDIDOS;
    ver.className = 'btn-app btn-app-primary btn-app-sm mt-2';
    ver.textContent = enLaLista ? 'Actualizar la lista' : 'Ver pedidos';
    if (enLaLista) {
      ver.addEventListener('click', function (e) { e.preventDefault(); window.location.reload(); });
    }
    textos.append(titulo, detalle, ver);

    const cerrar = document.createElement('button');
    cerrar.type = 'button';
    cerrar.className = 'aviso-pedido-cerrar';
    cerrar.setAttribute('aria-label', 'Cerrar aviso');
    cerrar.textContent = '×';
    cerrar.addEventListener('click', function () { caja.remove(); });

    caja.append(icono, textos, cerrar);
    document.body.appendChild(caja);

    sonar();
    avisoDelSistema(pedido, total);
  }

  // ---------- Sonido y aviso del sistema ----------
  // Los navegadores sólo dejan sonar y pedir permiso después de que la persona pica algo en la página.

  let audio = null;
  document.addEventListener('click', function primeraVez() {
    try { audio = audio || new (window.AudioContext || window.webkitAudioContext)(); } catch (e) { audio = null; }
    if ('Notification' in window && Notification.permission === 'default') {
      try { Notification.requestPermission(); } catch (e) { /* navegador viejo */ }
    }
    document.removeEventListener('click', primeraVez);
  });

  function sonar() {
    if (!audio) { return; }
    try {
      if (audio.state === 'suspended') { audio.resume(); }
      [0, 0.18].forEach(function (retraso) {
        const tono = audio.createOscillator();
        const volumen = audio.createGain();
        tono.frequency.value = 880;
        volumen.gain.setValueAtTime(0.15, audio.currentTime + retraso);
        volumen.gain.exponentialRampToValueAtTime(0.001, audio.currentTime + retraso + 0.15);
        tono.connect(volumen).connect(audio.destination);
        tono.start(audio.currentTime + retraso);
        tono.stop(audio.currentTime + retraso + 0.16);
      });
    } catch (e) { /* sin sonido: no pasa nada */ }
  }

  function avisoDelSistema(pedido, total) {
    if (!('Notification' in window) || Notification.permission !== 'granted') { return; }
    try {
      const aviso = new Notification('Hay un nuevo pedido para atender', {
        body: pedido.folio + ' · ' + pedido.cliente + (total > 1 ? ' · ' + total + ' pendientes' : ''),
        tag: 'rade-pedido-' + pedido.id,
      });
      aviso.onclick = function () { window.focus(); window.location.href = URL_PEDIDOS; aviso.close(); };
    } catch (e) { /* algunos navegadores sólo permiten avisos con service worker: queda la ventanita */ }
  }

  // ---------- Preguntar ----------

  let parar = false;

  function revisar() {
    if (parar) { return; }
    fetch(URL, { headers: { Accept: 'application/json', 'X-Sondeo': '1' }, credentials: 'same-origin' })
      .then(function (r) {
        if (r.status === 401 || r.status === 419) { parar = true; window.location.reload(); return null; } // se cerró la sesión
        return r.ok ? r.json() : null;
      })
      .then(function (datos) {
        if (!datos) { return; }
        pintarConteo(datos.total);

        const ultimo = datos.ultimo;
        const visto = leer();
        // Primera vez en este navegador: no avisa lo que ya había (pero se acuerda, aunque no hubiera ninguno)
        if (visto === null) { guardar(ultimo ? ultimo.id : 0); return; }
        if (ultimo && ultimo.id > visto) {
          guardar(ultimo.id);
          avisar(ultimo, datos.total);
        }
      })
      .catch(function () { /* sin internet un momento: se vuelve a intentar */ });
  }

  revisar();
  setInterval(revisar, CADA);
  // Al regresar a la pestaña, revisa de inmediato
  document.addEventListener('visibilitychange', function () { if (!document.hidden) { revisar(); } });
})();
