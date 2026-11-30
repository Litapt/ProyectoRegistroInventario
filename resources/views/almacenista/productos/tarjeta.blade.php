{{-- Cuadro gris con el producto: @include('almacenista.productos.tarjeta', ['producto' => $p, 'nota' => '...']) --}}
<div class="tarjeta-gris d-flex flex-wrap align-items-center justify-content-between gap-2">
    <div>
        <div class="fw-semibold text-dark" @isset($idNombre) id="{{ $idNombre }}" @endisset>{{ $producto?->nombre }}</div>
        <div class="small text-muted" @isset($idCodigo) id="{{ $idCodigo }}" @endisset>{{ $producto?->codigoInterno }}</div>
    </div>
    @if (!empty($nota))
        <span class="small text-muted">{{ $nota }}</span>
    @endif
</div>
