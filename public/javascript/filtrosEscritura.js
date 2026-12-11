// Revisión al escribir (todas las pantallas). Se carga en layouts/base.
// No cambia lo que la persona escribe: si algo no es válido, la casilla se pone en rojo con un mensaje
// abajo, y el formulario no se envía hasta que lo corrijan. El servidor sigue revisando todo al guardar.
//
// · input type="tel"                  → sólo números, espacios, + ( ) y guiones.
// · data-permitir="A-Z0-9-"           → sólo esos caracteres (lo de adentro de [ ] en una expresión regular).
//   data-mensaje="..."                → el mensaje para esa casilla (si no, uno general).
// · class="mayusculas"                → lo escrito se convierte a MAYÚSCULAS (eso no es error, sólo comodidad).
// · input type="number" dentro de un <form data-validar> → sólo números, sin pasarse del mínimo,
//   del máximo ni de los decimales permitidos.
(function () {
  const TELEFONO = { permitir: '0-9 +()\\-', mensaje: 'Sólo números, espacios, guiones, paréntesis y +.' };

  function reglaTexto(campo) {
    if (campo.dataset.permitir) {
      return { permitir: campo.dataset.permitir, mensaje: campo.dataset.mensaje || 'Tiene caracteres que no se permiten.' };
    }
    if (campo.type === 'tel') { return TELEFONO; }
    return null;
  }

  function revisaNumeros(campo) {
    return campo.type === 'number' && campo.form && campo.form.hasAttribute('data-validar');
  }

  function decimales(paso) {
    const partes = String(paso).split('.');
    return partes.length > 1 ? partes[1].length : 0;
  }

  // Regresa el mensaje de error, o '' si la casilla está bien (vacía también está bien: "obligatorio" lo revisa el servidor)
  function error(campo) {
    const regla = reglaTexto(campo);
    if (regla) {
      if (campo.value !== '' && new RegExp('[^' + regla.permitir + ']').test(campo.value)) { return regla.mensaje; }
      return '';
    }

    if (revisaNumeros(campo)) {
      const v = campo.validity;
      if (v.badInput || /[eE+]/.test(campo.value)) { return 'Escribe sólo números.'; }
      if (campo.value === '') { return ''; }
      if (v.rangeUnderflow) { return Number(campo.min) === 0 ? 'No puede ser negativo.' : 'El mínimo es ' + campo.min + '.'; }
      if (v.rangeOverflow) { return 'El máximo es ' + campo.max + '.'; }
      if (v.stepMismatch) {
        const d = decimales(campo.step || 1);
        return d === 0 ? 'Sin decimales: escribe un número entero.' : 'Máximo ' + d + ' decimales.';
      }
    }
    return '';
  }

  // Dónde va el mensaje: debajo de la casilla (o debajo del grupo si tiene "piezas", "$", etc.)
  function lugarDelMensaje(campo) {
    return campo.closest('.input-group') || campo;
  }

  function mostrar(campo, mensaje) {
    const lugar = lugarDelMensaje(campo);
    let aviso = lugar.nextElementSibling;
    if (!aviso || !aviso.classList.contains('error-escritura')) { aviso = null; }

    if (mensaje) {
      campo.classList.add('is-invalid');
      campo.setAttribute('aria-invalid', 'true');
      if (!aviso) {
        aviso = document.createElement('div');
        aviso.className = 'error-escritura small text-danger mt-1';
        aviso.setAttribute('role', 'alert');
        lugar.after(aviso);
      }
      aviso.textContent = mensaje;
    } else if (campo.dataset.errorEscritura) {
      // Sólo quita el rojo que puso este script (el del servidor se va al corregir y guardar)
      campo.classList.remove('is-invalid');
      campo.removeAttribute('aria-invalid');
      if (aviso) { aviso.remove(); }
    }

    if (mensaje) { campo.dataset.errorEscritura = '1'; } else { delete campo.dataset.errorEscritura; }
    return !mensaje;
  }

  function revisar(campo) {
    if (campo.classList.contains('mayusculas') && campo.value !== campo.value.toUpperCase()) {
      let cursor = null;
      try { cursor = campo.selectionStart; } catch (e) { /* sin cursor */ }
      campo.value = campo.value.toUpperCase();
      if (cursor !== null) { try { campo.setSelectionRange(cursor, cursor); } catch (e) { /* nada */ } }
    }
    return mostrar(campo, error(campo));
  }

  function aplica(campo) {
    return campo instanceof HTMLInputElement && (reglaTexto(campo) !== null || revisaNumeros(campo) || campo.classList.contains('mayusculas'));
  }

  document.addEventListener('input', function (e) {
    if (aplica(e.target) && !e.isComposing) { revisar(e.target); }
  });

  // Al enviar: si alguna casilla está mal, no se envía y el cursor va a la primera
  document.addEventListener('submit', function (e) {
    const form = e.target;
    let primera = null;
    form.querySelectorAll('input').forEach(function (campo) {
      if (aplica(campo) && !revisar(campo) && !primera) { primera = campo; }
    });
    if (primera) {
      e.preventDefault();
      e.stopImmediatePropagation();
      primera.focus();
    }
  }, true);

  // Las ventanas que se reutilizan (registrar / editar) se abren limpias
  document.addEventListener('show.bs.modal', function (e) {
    e.target.querySelectorAll('[data-error-escritura]').forEach(function (campo) { mostrar(campo, ''); });
  });
})();
