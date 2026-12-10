// Fotos de los productos (todas las pantallas). Se carga en layouts/base, antes que los demás scripts.
//
// · FotoProducto.celda(url, nombre) arma la celda de la columna "Imagen" en las tablas que llena JavaScript.
//   FotoProducto.miniatura() es sólo el cuadrito (lo usa el buscador de ventas, que no tiene columnas).
//   Las tablas hechas en Blade usan resources/views/compartido/fotoProducto.blade.php (mismo resultado).
// · Al picarle a una miniatura (cualquier elemento con data-foto-grande) se abre la foto en grande.
//   Se cierra con la X, con Esc o picando fuera de la foto.
(function () {
  // ---------- Miniatura ----------

  // opciones.chica: 56 px en vez de 72 (listas de resultados del buscador)
  // opciones.sinZoom: sólo se ve (para cuando ya está dentro de un botón, como en el buscador de ventas)
  function miniatura(url, nombre, opciones) {
    opciones = opciones || {};
    const clase = 'foto-producto' + (opciones.chica ? ' foto-producto-sm' : '');

    if (!url) {
      const vacia = document.createElement('span');
      vacia.className = clase + ' foto-vacia';
      vacia.title = 'Sin foto';
      vacia.setAttribute('aria-hidden', 'true');
      return vacia;
    }

    const marco = document.createElement(opciones.sinZoom ? 'span' : 'button');
    marco.className = clase;
    if (!opciones.sinZoom) {
      marco.type = 'button';
      marco.dataset.fotoGrande = url;
      marco.dataset.fotoNombre = nombre || '';
      marco.setAttribute('aria-label', 'Ver foto de ' + (nombre || 'el producto'));
      marco.title = 'Ver foto en grande';
    }
    const img = document.createElement('img');
    img.className = 'foto-producto-img';
    img.src = url;
    img.alt = '';
    img.loading = 'lazy';
    marco.appendChild(img);
    return marco;
  }

  // Celda <td> de la columna "Imagen" de una tabla
  function celda(url, nombre) {
    const td = document.createElement('td');
    td.className = 'celda-foto';
    td.appendChild(miniatura(url, nombre));
    return td;
  }

  // Pone la miniatura a la izquierda de lo que ya tiene el contenedor (nombre, detalle...)
  function alLado(contenedor, url, nombre, opciones) {
    const textos = document.createElement('div');
    textos.append(...contenedor.childNodes);
    const fila = document.createElement('div');
    fila.className = 'producto-con-foto';
    fila.append(miniatura(url, nombre, opciones), textos);
    contenedor.appendChild(fila);
    return contenedor;
  }

  // Si el archivo de la foto ya no existe, se pone el cuadrito "Sin foto" en lugar de una imagen rota
  document.addEventListener('error', function (e) {
    const img = e.target;
    if (!(img instanceof HTMLImageElement) || !img.classList.contains('foto-producto-img')) { return; }
    const marco = img.closest('.foto-producto');
    if (!marco) { return; }
    marco.replaceWith(miniatura(null, '', { chica: marco.classList.contains('foto-producto-sm') }));
  }, true);

  // ---------- Foto en grande ----------

  let visor = null;
  let antes = null; // lo que tenía el foco antes de abrir, para regresarlo al cerrar

  function cerrar() {
    if (!visor) { return; }
    visor.remove();
    visor = null;
    if (antes && document.contains(antes)) { antes.focus(); }
  }

  function abrir(url, nombre) {
    cerrar();
    antes = document.activeElement;

    visor = document.createElement('div');
    visor.className = 'foto-visor';
    visor.setAttribute('role', 'dialog');
    visor.setAttribute('aria-modal', 'true');
    visor.setAttribute('aria-label', 'Foto de ' + (nombre || 'el producto'));

    const figura = document.createElement('figure');
    figura.className = 'foto-visor-figura m-0';

    const x = document.createElement('button');
    x.type = 'button';
    x.className = 'foto-visor-cerrar';
    x.setAttribute('aria-label', 'Cerrar foto');
    x.textContent = '×';

    const img = document.createElement('img');
    img.className = 'foto-visor-img';
    img.src = url;
    img.alt = nombre || '';
    img.addEventListener('error', function () {
      const aviso = document.createElement('p');
      aviso.className = 'foto-visor-aviso m-0';
      aviso.textContent = 'No se pudo cargar la foto.';
      img.replaceWith(aviso);
    });

    const pie = document.createElement('figcaption');
    pie.className = 'foto-visor-pie';
    pie.textContent = nombre || '';

    figura.append(x, img, pie);
    visor.appendChild(figura);

    // Picar fuera de la foto (en lo oscuro) o en la X la cierra
    visor.addEventListener('click', function (e) {
      if (e.target === visor || e.target === x) { cerrar(); }
    });

    // Si hay una ventana de Bootstrap abierta, el visor va dentro de ella: así la ventana no le quita el foco
    const ventanaAbierta = document.querySelector('.modal.show');
    (ventanaAbierta || document.body).appendChild(visor);
    x.focus();
  }

  // Esc cierra sólo la foto, no la ventana que está detrás
  window.addEventListener('keydown', function (e) {
    if (visor && e.key === 'Escape') {
      e.preventDefault();
      e.stopPropagation();
      cerrar();
    }
  }, true);

  // Cualquier miniatura (de Blade o de JavaScript) abre la foto en grande
  document.addEventListener('click', function (e) {
    const boton = e.target.closest ? e.target.closest('[data-foto-grande]') : null;
    if (!boton) { return; }
    e.preventDefault();
    e.stopPropagation();
    abrir(boton.dataset.fotoGrande, boton.dataset.fotoNombre);
  });

  window.FotoProducto = { miniatura: miniatura, celda: celda, alLado: alLado, abrir: abrir, cerrar: cerrar };
})();
