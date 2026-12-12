// Datos para transferencia (compartido/datosTransferencia.blade.php):
// se muestran debajo de "Método de pago" sólo cuando está elegida «Transferencia».
(function () {
  const aviso = document.getElementById('avisoTransferencia');
  const metodo = document.getElementById('metodoPago');
  if (!aviso || !metodo) { return; }

  function pintar() {
    aviso.classList.toggle('d-none', metodo.value !== aviso.dataset.metodo);
  }

  metodo.addEventListener('change', pintar);
  pintar();
})();
