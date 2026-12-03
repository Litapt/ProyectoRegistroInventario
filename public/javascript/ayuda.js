// Ayuda: el buscador deja sólo las guías y preguntas que tienen la palabra (sin importar acentos).
(function () {
  const buscador = document.getElementById('buscarAyuda');
  if (!buscador) {
    return;
  }
  const sinAcentos = (t) => t.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
  const bloques = Array.from(document.querySelectorAll('[data-ayuda-bloque]'));
  const vacio = document.getElementById('ayudaSinResultados');

  buscador.addEventListener('input', function () {
    const palabra = sinAcentos(buscador.value.trim());
    let visibles = 0;
    bloques.forEach(function (b) {
      const coincide = palabra === '' || sinAcentos(b.textContent).includes(palabra);
      b.classList.toggle('d-none', !coincide);
      if (coincide) {
        visibles++;
        // Si la palabra está en la respuesta, se abre la pregunta
        if (palabra !== '' && b.tagName === 'DETAILS') {
          b.open = true;
        }
      }
    });
    vacio.classList.toggle('d-none', visibles > 0);
  });
})();
