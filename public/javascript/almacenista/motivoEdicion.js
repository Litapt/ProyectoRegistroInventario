// Editar producto · paso 2 "Motivo": se elige de la lista (Configuración → Catálogos → Motivos →
// Edición de producto) o "Otro motivo" para escribirlo. Lo que se envía siempre es la casilla "motivo":
// con un motivo de la lista se llena sola y se oculta.
(function () {
  const caja = document.querySelector('[data-motivo-edicion]');
  const lista = caja ? caja.querySelector('[data-motivo-lista]') : null;
  if (!lista) { return; }
  const otro = caja.querySelector('[data-motivo-otro]');
  const texto = caja.querySelector('textarea[name="motivo"]');

  lista.addEventListener('change', function () {
    lista.classList.remove('is-invalid');
    if (lista.value === '__otro') {
      otro.classList.remove('d-none');
      if (Array.from(lista.options).some(function (o) { return o.value === texto.value && o.value !== '__otro'; })) { texto.value = ''; }
      texto.focus();
    } else {
      otro.classList.add('d-none');
      texto.value = lista.value; // vacío si eligió "Elige un motivo"
      texto.classList.remove('is-invalid');
    }
  });
})();
