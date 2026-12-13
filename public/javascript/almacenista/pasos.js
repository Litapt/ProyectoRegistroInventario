// Pasos (Figma: "1 Editar · 2 Motivo · 3 Autorización" y "1 Confirmar · 2 Motivo · 3 Autorización").
// Un contenedor [data-pasos] con secciones [data-paso="n"]; los botones [data-ir-a="n"] cambian de paso.
// Antes de avanzar revisa los campos obligatorios del paso. El botón [data-pide-autorizacion]
// exige correo y contraseña; "Guardar solicitud" no.
(function () {
  function iniciar(contenedor) {
    const secciones = contenedor.querySelectorAll('[data-paso]');
    const total = secciones.length;
    const texto = contenedor.querySelector('[data-paso-texto]');
    let actual = 1;

    function campoMotivo() {
      // El texto que se repite en el último paso ("Motivo confirmado")
      return contenedor.querySelector('[data-motivo]') || contenedor.querySelector('[name="motivo"]');
    }

    function ir(paso) {
      actual = paso;
      secciones.forEach(function (s) {
        s.hidden = +s.dataset.paso !== paso;
      });
      contenedor.querySelectorAll('[data-paso-indicador]').forEach(function (li) {
        const n = +li.dataset.pasoIndicador;
        li.classList.toggle('is-actual', n === paso);
        li.classList.toggle('is-hecho', n < paso);
        if (n === paso) {
          li.setAttribute('aria-current', 'step');
        } else {
          li.removeAttribute('aria-current');
        }
      });
      if (texto) {
        texto.textContent = 'Paso ' + paso + ' de ' + total;
      }
      const motivo = campoMotivo();
      const confirmado = contenedor.querySelector('[data-motivo-confirmado]');
      if (confirmado && motivo) {
        confirmado.textContent = motivo.value.trim() || 'Sin descripción';
      }
    }

    // ¿Están bien los campos obligatorios del paso que se deja?
    function pasoValido(paso) {
      const seccion = contenedor.querySelector('[data-paso="' + paso + '"]');
      const campos = seccion.querySelectorAll('input[required], select[required], textarea[required], [data-requerido]');
      for (const campo of campos) {
        if (campo.disabled) {
          continue;
        }
        if (campo.hasAttribute('data-requerido') && campo.value.trim() === '') {
          campo.classList.add('is-invalid');
          campo.focus();
          return false;
        }
        if (!campo.checkValidity()) {
          campo.reportValidity();
          return false;
        }
        campo.classList.remove('is-invalid');
      }
      return true;
    }

    contenedor.addEventListener('click', function (event) {
      const boton = event.target.closest('[data-ir-a]');
      if (boton) {
        const destino = +boton.dataset.irA;
        if (destino > actual && !pasoValido(actual)) {
          return;
        }
        ir(destino);
        const primero = contenedor.querySelector('[data-paso="' + destino + '"] input:not([type=hidden]):not([disabled]), [data-paso="' + destino + '"] textarea');
        if (primero && destino !== 1) {
          primero.focus();
        }
        return;
      }
      const limpiar = event.target.closest('[data-limpiar]');
      if (limpiar) {
        const campo = contenedor.querySelector('[name="' + limpiar.dataset.limpiar + '"]');
        campo.value = '';
        campo.focus();
      }
    });

    // "Autorizar" necesita correo y contraseña; "Guardar solicitud" no
    const form = contenedor.querySelector('form') || contenedor.closest('form');
    if (form) {
      form.addEventListener('submit', function (event) {
        const boton = event.submitter;
        if (boton && boton.hasAttribute('data-pide-autorizacion')) {
          const correo = form.querySelector('[name="correo_autoriza"]');
          const contrasena = form.querySelector('[name="contrasena_autoriza"]');
          const vacio = [correo, contrasena].find(function (c) { return c && c.value.trim() === ''; });
          if (vacio) {
            event.preventDefault();
            vacio.classList.add('is-invalid');
            vacio.focus();
            return;
          }
        }
        form.querySelectorAll('[data-enviar]').forEach(function (b) {
          // Se desactivan después de enviarse (así sí viaja el valor de "accion")
          setTimeout(function () { b.disabled = true; }, 0);
        });
      });
    }

    contenedor.irAlPaso = ir;
    ir(+contenedor.dataset.pasoInicial || 1);
  }

  document.querySelectorAll('[data-pasos]').forEach(iniciar);
})();
