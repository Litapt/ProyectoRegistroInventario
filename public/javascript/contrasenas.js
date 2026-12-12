// Contraseñas en formularios (se carga en layouts/base).
//
// · Ojo (data-ver-contrasena="idDeLaCasilla"): muestra u oculta lo que se escribe, igual que en el inicio de sesión.
// · Generar (data-generar-contrasena="idCasilla,idConfirmar"): pone una contraseña al azar de 12 caracteres con
//   mayúsculas, minúsculas, números y signos comunes, en las dos casillas, y la deja a la vista para copiarla.
(function () {
  const MAYUSCULAS = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // sin I ni O (se confunden con 1 y 0)
  const MINUSCULAS = 'abcdefghijkmnopqrstuvwxyz'; // sin l
  const NUMEROS = '23456789';                    // sin 0 ni 1
  const SIGNOS = '!@#$%&*?-_.+';
  const LARGO = 12;

  // Número al azar seguro (crypto), sin sesgo
  function azar(maximo) {
    const limite = Math.floor(0x100000000 / maximo) * maximo;
    const caja = new Uint32Array(1);
    do { crypto.getRandomValues(caja); } while (caja[0] >= limite);
    return caja[0] % maximo;
  }

  function generar() {
    const todos = MAYUSCULAS + MINUSCULAS + NUMEROS + SIGNOS;
    // Por lo menos uno de cada tipo; el resto de cualquiera
    const letras = [MAYUSCULAS, MINUSCULAS, NUMEROS, SIGNOS].map(function (g) { return g[azar(g.length)]; });
    while (letras.length < LARGO) { letras.push(todos[azar(todos.length)]); }
    // Revolver (Fisher-Yates) para que el orden no sea siempre mayúscula, minúscula, número, signo
    for (let i = letras.length - 1; i > 0; i--) {
      const j = azar(i + 1);
      const t = letras[i]; letras[i] = letras[j]; letras[j] = t;
    }
    return letras.join('');
  }

  function mostrar(casilla, visible) {
    casilla.type = visible ? 'text' : 'password';
    document.querySelectorAll('[data-ver-contrasena="' + casilla.id + '"]').forEach(function (ojo) {
      ojo.setAttribute('aria-label', visible ? 'Ocultar contraseña' : 'Mostrar contraseña');
      ojo.setAttribute('aria-pressed', visible ? 'true' : 'false');
    });
  }

  document.addEventListener('click', function (e) {
    const ojo = e.target.closest ? e.target.closest('[data-ver-contrasena]') : null;
    if (ojo) {
      const casilla = document.getElementById(ojo.dataset.verContrasena);
      if (casilla) { mostrar(casilla, casilla.type === 'password'); casilla.focus(); }
      return;
    }

    const boton = e.target.closest ? e.target.closest('[data-generar-contrasena]') : null;
    if (!boton) { return; }
    const nueva = generar();
    boton.dataset.generarContrasena.split(',').forEach(function (id) {
      const casilla = document.getElementById(id.trim());
      if (!casilla) { return; }
      casilla.value = nueva;
      mostrar(casilla, true);
      casilla.classList.remove('is-invalid');
      // Cuenta como algo escrito (para el aviso de "registro activo")
      if (casilla.form) { casilla.form.dataset.modificado = '1'; }
    });
    const primera = document.getElementById(boton.dataset.generarContrasena.split(',')[0].trim());
    if (primera) { primera.focus(); primera.select(); }
  });

  // Las ventanas que se reutilizan se abren con las contraseñas ocultas otra vez
  document.addEventListener('show.bs.modal', function (e) {
    e.target.querySelectorAll('input[data-contrasena]').forEach(function (c) { mostrar(c, false); });
  });

  window.Contrasenas = { generar: generar };
})();
