{{--
    Miniatura de la foto de un producto, para las tablas hechas en Blade.
    Uso: @include('compartido.fotoProducto', ['producto' => $producto])
    Con foto: cuadrito de 72 px; al picarle se ve en grande (javascript/fotoProducto.js).
    Sin foto: cajita gris con el ícono de paquete, para que la tabla no se vea chueca.
--}}
@php($urlFoto = $producto?->urlImagen())
@if ($urlFoto)
    <button type="button" class="foto-producto" data-foto-grande="{{ $urlFoto }}" data-foto-nombre="{{ $producto->nombre }}"
            aria-label="Ver foto de {{ $producto->nombre }}" title="Ver foto en grande">
        <img src="{{ $urlFoto }}" alt="" loading="lazy" class="foto-producto-img">
    </button>
@else
    <span class="foto-producto foto-vacia" title="Sin foto" aria-hidden="true"></span>
@endif
