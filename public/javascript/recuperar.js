// Pantallas de "¿Olvidaste tu contraseña?" (resources/views/recuperar)

// ---------- Paso 2: el código ----------
const campoCodigo = document.getElementById('codigo');
if (campoCodigo) {
  // Sólo números (si pegan "123 4567" quedan 1234567)
  campoCodigo.addEventListener('input', function () {
    campoCodigo.value = campoCodigo.value.replace(/\D/g, '').slice(0, campoCodigo.maxLength);
  });
}

// "Reenviar en 00:45": cuenta hacia atrás y luego se puede apretar
const botonReenviar = document.getElementById('botonReenviar');
if (botonReenviar) {
  const cuenta = document.getElementById('cuentaReenviar');
  let segundos = parseInt(botonReenviar.dataset.esperar, 10) || 0;

  const pintar = function () {
    if (segundos <= 0) {
      botonReenviar.disabled = false;
      cuenta.textContent = '';
      return;
    }
    const mm = String(Math.floor(segundos / 60)).padStart(2, '0');
    const ss = String(segundos % 60).padStart(2, '0');
    cuenta.textContent = ' en ' + mm + ':' + ss;
    segundos--;
    setTimeout(pintar, 1000);
  };
  pintar();

  // Evita que lo aprieten dos veces seguidas
  document.getElementById('formReenviar').addEventListener('submit', function () {
    botonReenviar.disabled = true;
  });
}

// ---------- Paso 3: la nueva contraseña ----------
// Ojos: muestran u ocultan cada contraseña
document.querySelectorAll('[data-ojo]').forEach(function (boton) {
  const campo = document.getElementById(boton.dataset.ojo);
  boton.addEventListener('click', function () {
    const oculta = campo.type === 'password';
    campo.type = oculta ? 'text' : 'password';
    boton.setAttribute('aria-label', oculta ? 'Ocultar contraseña' : 'Mostrar contraseña');
  });
});

// Palomitas: se marcan mientras escribe (el servidor vuelve a revisar todo)
const nueva = document.getElementById('contrasena');
const confirmar = document.getElementById('contrasena_confirmation');
if (nueva && confirmar) {
  const reglas = {
    largo: function (v) { return v.length >= 8; },
    mayuscula: function (v) { return /[A-Z]/.test(v); },
    numero: function (v) { return /[0-9]/.test(v); },
    iguales: function (v) { return v !== '' && v === confirmar.value; },
  };

  const revisar = function () {
    Object.keys(reglas).forEach(function (nombre) {
      const renglon = document.querySelector('[data-regla="' + nombre + '"]');
      renglon.classList.toggle('cumple', reglas[nombre](nueva.value));
    });
  };

  nueva.addEventListener('input', revisar);
  confirmar.addEventListener('input', revisar);
  revisar();
}
