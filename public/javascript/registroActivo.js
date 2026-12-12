// "Tienes un registro activo, ¿Seguro que desea salir?" (todas las pantallas con sesión iniciada).
// Se carga en layouts/base.
//
// Hay un registro activo cuando:
//   · alguien escribió o eligió algo en un formulario que guarda (method="post"): registrar o editar un
//     cliente, producto, usuario, la configuración, el perfil, una incidencia...;
//   · el formulario regresó del servidor con errores (trae lo que se había escrito);
//   · un script lo marca con form.dataset.registroActivo = '1' (la venta / el pedido con productos o cliente).
// No cuentan: los buscadores y filtros (method="get") ni los formularios con data-sin-aviso.
//
// Pregunta antes de: ir a otra pantalla (menú, botones, enlaces), cerrar sesión, cerrar una ventana
// (Cancelar, X, Esc o clic afuera) y cerrar o recargar la pestaña (ahí el navegador usa su propio mensaje).
// Si aceptan: se borra lo escrito y se sale. Si no: se quedan donde estaban, con todo lo escrito.
(function () {
  const MENSAJE = 'Tienes un registro activo, ¿Seguro que desea salir?';
  let saliendo = false; // ya aceptaron (o se está guardando): no volver a preguntar

  // ---------- ¿Qué formularios cuentan? ----------

  function cuenta(form) {
    return form instanceof HTMLFormElement
      && (form.getAttribute('method') || 'get').toLowerCase() === 'post'
      && !form.hasAttribute('data-sin-aviso');
  }

  // Sólo las casillas "de datos": con nombre, y no buscadores, ocultas ni botones
  function esDato(campo) {
    return campo.name && !['hidden', 'search', 'submit', 'button'].includes(campo.type);
  }

  function activo(form) {
    if (!cuenta(form) || form.dataset.enviado === '1') { return false; }
    return form.dataset.registroActivo === '1' || form.dataset.modificado === '1';
  }

  function activosEn(raiz) {
    return Array.from(raiz.querySelectorAll('form')).filter(activo);
  }

  // Los de la pantalla (no cuentan los de ventanas cerradas)
  function activosVisibles() {
    return activosEn(document).filter(function (form) {
      const ventana = form.closest('.modal');
      return !ventana || ventana.classList.contains('show');
    });
  }

  // Borra lo escrito (lo que pide el requerimiento al aceptar salir)
  function limpiar(form) {
    form.reset();
    delete form.dataset.modificado;
    delete form.dataset.registroActivo;
    form.querySelectorAll('.is-invalid').forEach(function (c) { c.classList.remove('is-invalid'); });
    form.querySelectorAll('.error-escritura').forEach(function (a) { a.remove(); });
  }

  document.addEventListener('input', marcar, true);
  document.addEventListener('change', marcar, true);
  function marcar(e) {
    const campo = e.target;
    if (!e.isTrusted || !campo.form || !esDato(campo) || !cuenta(campo.form)) { return; }
    campo.form.dataset.modificado = '1';
    delete campo.form.dataset.enviado;
  }

  // Si el servidor regresó errores, el formulario trae lo que se había escrito: también es un registro activo
  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('form').forEach(function (form) {
      if (!cuenta(form)) { return; }
      const ventana = form.closest('.modal');
      if (form.querySelector('.is-invalid, .alert-danger') || (ventana && ventana.dataset.reabrir)) {
        form.dataset.modificado = '1';
      }
    });
  });

  // Guardar no es "salir": el formulario que se envía deja de contar
  // (fase de captura: va después de filtrosEscritura.js, que detiene el envío si hay errores)
  document.addEventListener('submit', function (e) {
    const form = e.target;
    const otros = activosVisibles().filter(function (f) { return f !== form && !form.contains(f); });

    // Cerrar sesión o un buscador de otra pantalla con un registro a medias: preguntar
    if (otros.length && !saliendo && sale(form)) {
      e.preventDefault();
      e.stopImmediatePropagation();
      preguntar(function () {
        otros.forEach(limpiar);
        saliendo = true;
        HTMLFormElement.prototype.submit.call(form);
      });
      return;
    }

    // "Mostrar cotización" se abre en el marco de impresión: la pantalla no cambia y el registro sigue activo
    const destino = (e.submitter && e.submitter.getAttribute('formtarget')) || form.getAttribute('target') || '';
    if (destino && destino !== '_self') { return; }

    form.dataset.enviado = '1';
  }, true);

  // Los formularios que llevan a otro lado: cerrar sesión y los buscadores (method="get") fuera de ventanas
  function sale(form) {
    const accion = form.getAttribute('action') || '';
    return /\/logout$/.test(accion) || (!cuenta(form) && !form.closest('.modal'));
  }

  // ---------- Ir a otra pantalla ----------

  document.addEventListener('click', function (e) {
    const enlace = e.target.closest ? e.target.closest('a[href]') : null;
    if (!enlace || saliendo || e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) { return; }

    const href = enlace.getAttribute('href');
    if (!href || href.startsWith('#') || href.startsWith('javascript:') || enlace.target === '_blank'
        || enlace.hasAttribute('download') || enlace.hasAttribute('data-imprimir') || enlace.hasAttribute('data-sin-aviso')) { return; }

    const pendientes = activosVisibles();
    if (!pendientes.length) { return; }

    e.preventDefault();
    preguntar(function () {
      pendientes.forEach(limpiar);
      saliendo = true;
      window.location.href = enlace.href;
    });
  }, true);

  // ---------- Cerrar una ventana (Cancelar, X, Esc, clic afuera) ----------

  document.addEventListener('hide.bs.modal', function (e) {
    const ventana = e.target;
    if (saliendo || ventana.dataset.confirmado === '1') { delete ventana.dataset.confirmado; return; }

    const pendientes = activosEn(ventana);
    if (!pendientes.length) { return; }

    e.preventDefault();
    preguntar(function () {
      pendientes.forEach(limpiar);
      ventana.dataset.reabrir = ''; // lo que regresó con errores ya se descartó
      ventana.dataset.confirmado = '1';
      bootstrap.Modal.getOrCreateInstance(ventana).hide();
    });
  });

  // Al abrir una ventana empieza sin cambios (las de registrar / editar se reutilizan)
  document.addEventListener('show.bs.modal', function (e) {
    e.target.querySelectorAll('form').forEach(function (form) {
      if (e.target.dataset.reabrir) { return; } // regresó con errores: sigue activo
      delete form.dataset.modificado;
      delete form.dataset.enviado;
    });
  });

  // ---------- Cerrar o recargar la pestaña (el navegador pone su propio mensaje) ----------

  window.addEventListener('beforeunload', function (e) {
    if (saliendo || !activosVisibles().length) { return; }
    e.preventDefault();
    e.returnValue = MENSAJE;
  });

  // ---------- La pregunta ----------

  let abierta = null;

  function preguntar(alAceptar) {
    if (abierta) { return; }

    const fondo = document.createElement('div');
    fondo.className = 'aviso-salir';
    fondo.setAttribute('role', 'alertdialog');
    fondo.setAttribute('aria-modal', 'true');
    fondo.setAttribute('aria-labelledby', 'avisoSalirTexto');

    const caja = document.createElement('div');
    caja.className = 'aviso-salir-caja';

    const icono = document.createElement('div');
    icono.className = 'aviso-salir-icono';
    icono.setAttribute('aria-hidden', 'true');

    const texto = document.createElement('p');
    texto.id = 'avisoSalirTexto';
    texto.className = 'aviso-salir-texto m-0';
    texto.textContent = MENSAJE;

    const botones = document.createElement('div');
    botones.className = 'd-flex gap-2 justify-content-end';
    const quedarme = document.createElement('button');
    quedarme.type = 'button';
    quedarme.className = 'btn-app btn-app-outline';
    quedarme.textContent = 'No, quedarme';
    const salir = document.createElement('button');
    salir.type = 'button';
    salir.className = 'btn-app btn-app-danger';
    salir.textContent = 'Sí, salir';
    botones.append(quedarme, salir);

    caja.append(icono, texto, botones);
    fondo.appendChild(caja);

    const antes = document.activeElement;
    function cerrar() {
      fondo.remove();
      abierta = null;
      document.removeEventListener('keydown', teclas, true);
    }
    function teclas(e) {
      if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); cerrar(); if (antes) { antes.focus(); } }
    }

    quedarme.addEventListener('click', function () { cerrar(); if (antes) { antes.focus(); } });
    salir.addEventListener('click', function () { cerrar(); alAceptar(); });
    document.addEventListener('keydown', teclas, true);

    // Dentro de la ventana abierta (si hay), para que Bootstrap no le quite el foco
    (document.querySelector('.modal.show') || document.body).appendChild(fondo);
    abierta = fondo;
    quedarme.focus();
  }

  window.RegistroActivo = { preguntar: preguntar };
})();
