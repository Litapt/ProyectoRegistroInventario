// Almacenista · Registrar (y después Editar) producto: vehículos compatibles e imagen.
// Es lo mismo que la ventana del administrador (javascript/administrador/productos.js), pero en una pantalla.
(function () {
  const form = document.getElementById('formProducto');
  if (!form) {
    return;
  }

  function campo(id) {
    return document.getElementById(id);
  }

  // ---------- Vehículos: marca → modelos de esa marca ----------
  const lista = campo('listaVehiculos');
  const vacio = campo('vehiculosVacio');
  const errorVehiculo = campo('vehiculoError');
  const selMarca = campo('vehiculoMarca');
  const selModelo = campo('vehiculoModelo');
  const modelosPorMarca = JSON.parse(campo('modelosPorMarca').textContent || '{}');
  let siguiente = lista.children.length; // índice para vehiculos[n][...]

  function actualizarVacio() {
    vacio.classList.toggle('d-none', lista.children.length > 0);
  }

  function llenarModelos() {
    const modelos = modelosPorMarca[selMarca.value] || [];
    selModelo.innerHTML = '';
    const primera = document.createElement('option');
    primera.value = '';
    primera.textContent = selMarca.value ? 'Elige el modelo' : 'Primero la marca';
    selModelo.appendChild(primera);
    modelos.forEach(function (m) {
      const opcion = document.createElement('option');
      opcion.value = m.id;
      opcion.textContent = m.nombre;
      selModelo.appendChild(opcion);
    });
    selModelo.disabled = !selMarca.value;
  }

  selMarca.addEventListener('change', llenarModelos);

  // Un "chip" con el vehículo y sus 3 campos ocultos (con textContent: nada de HTML del usuario)
  function agregarChip(vehiculo) {
    const chip = document.createElement('span');
    chip.className = 'chip-vehiculo';
    const anios = vehiculo.desde + (vehiculo.hasta ? '–' + vehiculo.hasta : '');
    chip.appendChild(document.createTextNode(vehiculo.texto + ' · ' + anios + ' '));

    ['modelo', 'desde', 'hasta'].forEach(function (parte) {
      const oculto = document.createElement('input');
      oculto.type = 'hidden';
      oculto.name = 'vehiculos[' + siguiente + '][' + parte + ']';
      oculto.value = vehiculo[parte] === null || vehiculo[parte] === undefined ? '' : vehiculo[parte];
      chip.appendChild(oculto);
    });

    const quitar = document.createElement('button');
    quitar.type = 'button';
    quitar.className = 'chip-quitar';
    quitar.textContent = '×';
    quitar.setAttribute('aria-label', 'Quitar vehículo');
    chip.appendChild(quitar);

    lista.appendChild(chip);
    siguiente++;
    actualizarVacio();
  }

  lista.addEventListener('click', function (event) {
    if (event.target.classList.contains('chip-quitar')) {
      event.target.closest('.chip-vehiculo').remove();
      actualizarVacio();
    }
  });

  campo('botonAgregarVehiculo').addEventListener('click', function () {
    const desde = campo('vehiculoDesde').value.trim();
    const hasta = campo('vehiculoHasta').value.trim();
    const anioMax = new Date().getFullYear() + 1;
    let error = '';

    if (!selMarca.value || !selModelo.value || !desde) {
      error = 'Elige la marca y el modelo, y escribe el año inicial del vehículo.';
    } else if (+desde < 1950 || +desde > anioMax || (hasta && (+hasta < 1950 || +hasta > anioMax))) {
      error = 'Los años deben estar entre 1950 y ' + anioMax + '.';
    } else if (hasta && +hasta < +desde) {
      error = 'El año final no puede ser menor que el inicial.';
    }

    errorVehiculo.textContent = error;
    errorVehiculo.classList.toggle('d-none', !error);
    if (error) {
      return;
    }

    agregarChip({
      modelo: selModelo.value,
      texto: selMarca.options[selMarca.selectedIndex].text + ' ' + selModelo.options[selModelo.selectedIndex].text,
      desde: desde,
      hasta: hasta
    });
    selModelo.value = '';
    campo('vehiculoDesde').value = '';
    campo('vehiculoHasta').value = '';
    selModelo.focus();
  });

  // Enter dentro de los campos del vehículo agrega el vehículo en vez de enviar el formulario
  campo('nuevoVehiculo').addEventListener('keydown', function (event) {
    if (event.key === 'Enter') {
      event.preventDefault();
      campo('botonAgregarVehiculo').click();
    }
  });

  // ---------- Imagen: vista previa, arrastrar y soltar ----------
  const inputImagen = campo('productoImagen');
  const vista = campo('imagenVista');
  const indicaciones = campo('imagenIndicaciones');
  const cambiar = campo('imagenCambiar');
  const maxBytes = 5 * 1024 * 1024;

  function mostrarImagen(url) {
    // Sin foto se quita el src (un src vacío hace que el navegador vuelva a pedir la página)
    if (url) {
      vista.src = url;
    } else {
      vista.removeAttribute('src');
    }
    vista.classList.toggle('d-none', !url);
    indicaciones.classList.toggle('d-none', !!url);
    cambiar.classList.toggle('d-none', !url);
  }

  function avisoImagen(error) {
    const ayuda = campo('imagenAyuda');
    ayuda.textContent = error || 'PNG o JPG · Hasta 5 MB';
    ayuda.classList.toggle('text-danger', !!error);
  }

  inputImagen.addEventListener('change', function () {
    const archivo = inputImagen.files[0];
    if (!archivo) {
      return;
    }
    if (!['image/png', 'image/jpeg'].includes(archivo.type) || archivo.size > maxBytes) {
      inputImagen.value = '';
      avisoImagen('Sólo se aceptan imágenes PNG o JPG de hasta 5 MB.');
      return;
    }
    avisoImagen('');
    mostrarImagen(URL.createObjectURL(archivo));
  });

  const zona = document.querySelector('.zona-imagen');
  ['dragenter', 'dragover'].forEach(function (evento) {
    zona.addEventListener(evento, function (event) {
      event.preventDefault();
      zona.classList.add('is-dragging');
    });
  });
  ['dragleave', 'drop'].forEach(function (evento) {
    zona.addEventListener(evento, function () {
      zona.classList.remove('is-dragging');
    });
  });
  zona.addEventListener('drop', function (event) {
    event.preventDefault();
    if (event.dataTransfer.files.length) {
      inputImagen.files = event.dataTransfer.files;
      inputImagen.dispatchEvent(new Event('change'));
    }
  });

  // Evita enviar dos veces con doble clic
  form.addEventListener('submit', function () {
    campo('productoGuardar').disabled = true;
  });

  actualizarVacio();
})();
