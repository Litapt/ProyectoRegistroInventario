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
// · data-tope-mensaje="Sólo hay {max}…" → al llegar al máximo de una casilla de número, explica abajo por qué
//   ya no sube (por ejemplo, no se pueden reportar más piezas de las que hay en existencia).
// · data-formato="telefono"           → teléfono de cliente: se acomoda solo como (612) 123-4567 y debe
//   tener 10 dígitos (eso se revisa al salir de la casilla o al guardar, no mientras escriben).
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

  // ---------- Teléfono de cliente: (612) 123-4567 ----------

  function esTelefonoConFormato(campo) {
    return campo.dataset.formato === 'telefono';
  }

  function conFormato(digitos) {
    if (digitos.length === 0) { return ''; }
    if (digitos.length <= 3) { return '(' + digitos; }
    if (digitos.length <= 6) { return '(' + digitos.slice(0, 3) + ') ' + digitos.slice(3); }
    return '(' + digitos.slice(0, 3) + ') ' + digitos.slice(3, 6) + '-' + digitos.slice(6);
  }

  // Acomoda los números sin mover el cursor de lugar (cuenta cuántos dígitos había antes del cursor)
  function acomodarTelefono(campo) {
    if (new RegExp('[^' + TELEFONO.permitir + ']').test(campo.value)) { return; } // con letras: sólo se marca el error
    const digitos = campo.value.replace(/\D/g, '');
    const nuevo = conFormato(digitos);
    if (nuevo === campo.value) { return; }

    let cursor = null;
    try { cursor = campo.selectionStart; } catch (e) { /* sin cursor */ }
    const antesDelCursor = cursor === null ? digitos.length : campo.value.slice(0, cursor).replace(/\D/g, '').length;
    campo.value = nuevo;

    let posicion = nuevo.length;
    if (antesDelCursor < digitos.length) {
      let vistos = 0;
      for (posicion = 0; posicion < nuevo.length && vistos < antesDelCursor; posicion++) {
        if (/\d/.test(nuevo[posicion])) { vistos++; }
      }
    }
    try { campo.setSelectionRange(posicion, posicion); } catch (e) { /* nada */ }
  }

  // Borrar justo después de "(", ") " o "-" borra el número anterior (si no, el formato lo volvería a poner)
  document.addEventListener('keydown', function (e) {
    const campo = e.target;
    if (e.key !== 'Backspace' || !(campo instanceof HTMLInputElement) || !esTelefonoConFormato(campo)) { return; }
    const inicio = campo.selectionStart;
    if (inicio === null || inicio !== campo.selectionEnd || inicio === 0 || /\d/.test(campo.value[inicio - 1])) { return; }

    let i = inicio - 1;
    while (i >= 0 && !/\d/.test(campo.value[i])) { i--; }
    e.preventDefault();
    if (i < 0) { return; }
    campo.value = campo.value.slice(0, i) + campo.value.slice(i + 1);
    campo.setSelectionRange(i, i);
    revisar(campo);
  });

  // Regresa el mensaje de error, o '' si la casilla está bien (vacía también está bien: "obligatorio" lo revisa el servidor)
  function error(campo, completo) {
    if (esTelefonoConFormato(campo)) {
      if (campo.value === '') { return ''; }
      if (new RegExp('[^' + TELEFONO.permitir + ']').test(campo.value)) { return 'Sólo números: el teléfono se acomoda solo como (612) 123-4567.'; }
      const digitos = campo.value.replace(/\D/g, '').length;
      if (digitos > 10 || (completo && digitos !== 10)) { return 'El teléfono debe tener 10 dígitos, ej. (612) 123-4567.'; }
      return '';
    }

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

  // completo = true al salir de la casilla o al guardar (ahí sí se revisa que el teléfono tenga sus 10 dígitos)
  function revisar(campo, completo) {
    if (esTelefonoConFormato(campo)) { acomodarTelefono(campo); }
    if (campo.classList.contains('mayusculas') && campo.value !== campo.value.toUpperCase()) {
      let cursor = null;
      try { cursor = campo.selectionStart; } catch (e) { /* sin cursor */ }
      campo.value = campo.value.toUpperCase();
      if (cursor !== null) { try { campo.setSelectionRange(cursor, cursor); } catch (e) { /* nada */ } }
    }
    return mostrar(campo, error(campo, completo));
  }

  function aplica(campo) {
    return campo instanceof HTMLInputElement && (reglaTexto(campo) !== null || revisaNumeros(campo) || campo.classList.contains('mayusculas'));
  }

  document.addEventListener('input', function (e) {
    if (aplica(e.target) && !e.isComposing) { revisar(e.target); }
  });

  // ---------- Aviso al llegar al máximo (data-tope-mensaje) ----------

  function avisoTope(campo) {
    if (!campo.dataset.topeMensaje) { return; }
    const lugar = lugarDelMensaje(campo);
    let aviso = lugar.parentNode ? lugar.parentNode.querySelector('.aviso-tope') : null;
    const maximo = campo.max === '' ? null : Number(campo.max);
    const valor = Number(campo.value);
    const llego = maximo !== null && campo.value !== '' && Number.isFinite(valor) && valor >= maximo;

    if (!llego) {
      if (aviso) { aviso.remove(); }
      return;
    }
    if (!aviso) {
      aviso = document.createElement('div');
      aviso.className = 'aviso-tope small mt-1';
      aviso.setAttribute('role', 'status');
      lugar.after(aviso);
    }
    aviso.textContent = campo.dataset.topeMensaje.replace('{max}', String(maximo));
    aviso.classList.toggle('text-danger', valor > maximo); // más de lo que hay: es error
  }

  document.addEventListener('input', function (e) {
    if (e.target instanceof HTMLInputElement) { avisoTope(e.target); }
  });
  // La flechita de arriba (o la tecla ↑) ya no sube al llegar al máximo: también avisa
  document.addEventListener('keydown', function (e) {
    if (e.key === 'ArrowUp' && e.target instanceof HTMLInputElement) { setTimeout(function () { avisoTope(e.target); }, 0); }
  });
  document.addEventListener('mouseup', function (e) {
    if (e.target instanceof HTMLInputElement && e.target.type === 'number') { avisoTope(e.target); }
  });

  document.addEventListener('focusout', function (e) {
    if (e.target instanceof HTMLInputElement && esTelefonoConFormato(e.target)) { revisar(e.target, true); }
  });

  // Al enviar: si alguna casilla está mal, no se envía y el cursor va a la primera
  document.addEventListener('submit', function (e) {
    const form = e.target;
    let primera = null;
    form.querySelectorAll('input').forEach(function (campo) {
      if (aplica(campo) && !revisar(campo, true) && !primera) { primera = campo; }
    });
    if (primera) {
      e.preventDefault();
      e.stopImmediatePropagation();
      primera.focus();
    }
  }, true);

  // Para los scripts que envían con fetch (sin "submit") o llenan casillas a mano
  window.FiltrosEscritura = {
    revisar: function (campo) { return revisar(campo, true); },
    acomodar: function (campo) { if (esTelefonoConFormato(campo)) { acomodarTelefono(campo); } },
  };

  // Las ventanas que se reutilizan (registrar / editar) se abren limpias
  document.addEventListener('show.bs.modal', function (e) {
    e.target.querySelectorAll('[data-error-escritura]').forEach(function (campo) { mostrar(campo, ''); });
    e.target.querySelectorAll('.aviso-tope').forEach(function (aviso) { aviso.remove(); });
  });
})();
