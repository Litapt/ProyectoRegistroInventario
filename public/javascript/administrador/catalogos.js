// Catálogos: llena la ventana "Editar" con el elemento del renglón.
(function () {
  const modal = document.getElementById('modalEditarCatalogo');
  if (!modal) {
    return;
  }
  modal.addEventListener('show.bs.modal', function (event) {
    const boton = event.relatedTarget;
    if (!boton) {
      return;
    }
    const form = modal.querySelector('form');
    const conDescripcion = boton.dataset.conDescripcion === '1';
    form.action = boton.dataset.url;
    document.getElementById('editarNombre').value = boton.dataset.nombre || '';
    document.getElementById('editarDescripcion').value = boton.dataset.descripcion || '';
    // Las marcas y modelos de vehículo no llevan descripción
    document.getElementById('editarDescripcionCampo').classList.toggle('d-none', !conDescripcion);
    document.getElementById('editarDescripcion').disabled = !conDescripcion;
  });
  modal.addEventListener('shown.bs.modal', function () {
    document.getElementById('editarNombre').focus();
  });
})();
