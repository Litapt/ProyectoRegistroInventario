{{--
    Campos del producto del almacenista: los usan "Registrar nuevo producto" y "Editar producto · 1 Editar".
        @include('almacenista.productos.campos', ['producto' => null])        ← registrar
        @include('almacenista.productos.campos', ['producto' => $producto])   ← editar (vienen llenos)
    Si el servidor regresó errores, se usa lo que se había escrito (old()).
    Vehículos e imagen: javascript/almacenista/producto.js
--}}
@php
    $editando = $producto !== null;
    $conEscrito = session()->hasOldInput();
    // Lo escrito si hubo error; si no, lo que tiene el producto
    $valor = fn (string $campo, $delProducto = null) => $conEscrito ? old($campo) : $delProducto;

    $ubicacion = $producto?->ubicacion;
    $partes = $ubicacion && ($ubicacion->pasillo !== null || $ubicacion->anaquel !== null || $ubicacion->rack !== null);

    // id del modelo → "Nissan Versa" (para dibujar los vehículos)
    $nombresModelos = [];
    foreach ($marcasVehiculo as $marcaVehiculo) {
        foreach ($marcaVehiculo->modelos as $modeloVehiculo) {
            $nombresModelos[$modeloVehiculo->idModeloVehiculo] = $marcaVehiculo->nombre . ' ' . $modeloVehiculo->nombre;
        }
    }
    $vehiculos = $conEscrito
        ? old('vehiculos', [])
        : ($producto?->compatibilidades->map(fn ($c) => ['modelo' => $c->fk_idModeloVehiculo, 'desde' => $c->anioDesde, 'hasta' => $c->anioHasta])->all() ?? []);
    $imagenActual = $producto?->urlImagen();
@endphp

<div class="row g-3">
    <div class="col-md-4">
        <label for="productoCodigo" class="field-label-app">Código / SKU</label>
        <input type="text" id="productoCodigo" name="codigo" value="{{ $valor('codigo', $producto?->codigoInterno) }}" maxlength="30" required data-permitir="A-Z0-9-" data-mensaje="Sólo letras, números y guiones (sin espacios, ñ ni acentos)." autocomplete="off"
               class="form-control input-app mayusculas @error('codigo') is-invalid @enderror" placeholder="Ej. FR-BOS-045">
    </div>
    <div class="col-md-4">
        <label for="productoNombre" class="field-label-app">Nombre</label>
        <input type="text" id="productoNombre" name="nombre" value="{{ $valor('nombre', $producto?->nombre) }}" maxlength="150" required
               class="form-control input-app @error('nombre') is-invalid @enderror" placeholder="Ej. Balatas delanteras">
    </div>
    <div class="col-md-4">
        <label for="productoCategoria" class="field-label-app">Categoría</label>
        <select id="productoCategoria" name="categoria" required class="form-select input-app @error('categoria') is-invalid @enderror">
            <option value="">Selecciona una categoría</option>
            @foreach ($categorias as $categoria)
                <option value="{{ $categoria->idCategoria }}" @selected((string) $valor('categoria', $producto?->fk_idCategoria) === (string) $categoria->idCategoria)>{{ $categoria->nombre }}</option>
            @endforeach
        </select>
    </div>

    <div class="col-md-4">
        <label for="productoMarca" class="field-label-app">Marca</label>
        <select id="productoMarca" name="marca" required class="form-select input-app @error('marca') is-invalid @enderror">
            <option value="">Selecciona una marca</option>
            @foreach ($marcas as $marca)
                <option value="{{ $marca->idMarca }}" @selected((string) $valor('marca', $producto?->fk_idMarca) === (string) $marca->idMarca)>{{ $marca->nombre }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label for="productoPrecioCompra" class="field-label-app">Precio de compra</label>
        <div class="input-group">
            <span class="input-group-text input-prefix">MXN</span>
            <input type="number" id="productoPrecioCompra" name="precioCompra" value="{{ $valor('precioCompra', $producto?->precioCompraActual) }}" min="0" max="9999999.99" step="0.01" required
                   class="form-control input-app @error('precioCompra') is-invalid @enderror" placeholder="0.00">
        </div>
    </div>
    <div class="col-md-4">
        <label for="productoPrecioVenta" class="field-label-app">Precio de venta</label>
        <div class="input-group">
            <span class="input-group-text input-prefix">MXN</span>
            <input type="number" id="productoPrecioVenta" name="precioVenta" value="{{ $valor('precioVenta', $producto?->precioVentaActual) }}" min="0" max="9999999.99" step="0.01" required
                   class="form-control input-app @error('precioVenta') is-invalid @enderror" placeholder="0.00">
        </div>
    </div>

    <div class="col-md-4">
        @if ($editando)
            {{-- Al editar el stock sólo se muestra: cambia con "Ajustar stock" --}}
            <label for="productoStock" class="field-label-app">Stock actual</label>
            <div class="input-group">
                <input type="number" id="productoStock" value="{{ $producto->existencia }}" disabled class="form-control input-app">
                <span class="input-group-text input-suffix">piezas</span>
            </div>
            {{-- Si ya se editó algo, avisa antes de salir (javascript/registroActivo.js) --}}
            <p class="field-help m-0 mt-1">Para cambiarlo usa <a href="{{ route('almacenista.productos.ajuste', $producto) }}" class="enlace-app">Ajustar stock</a>.</p>
        @else
            <label for="productoStock" class="field-label-app">Stock inicial</label>
            <div class="input-group">
                <input type="number" id="productoStock" name="stockInicial" value="{{ old('stockInicial') }}" min="0" max="999999" step="1" required
                       class="form-control input-app @error('stockInicial') is-invalid @enderror" placeholder="0">
                <span class="input-group-text input-suffix">piezas</span>
            </div>
        @endif
    </div>
    <div class="col-md-4">
        @php $pieza = $unidades->firstWhere('nombre', \App\Models\UnidadMedida::PIEZA); @endphp
        <label for="productoUnidad" class="field-label-app">Unidad de medida</label>
        <select id="productoUnidad" name="unidad" class="form-select input-app @error('unidad') is-invalid @enderror">
            @foreach ($unidades as $unidad)
                <option value="{{ $unidad->idUnidadMedida }}" @selected((string) $valor('unidad', $producto?->fk_idUnidadMedida ?? $pieza?->idUnidadMedida) === (string) $unidad->idUnidadMedida)>{{ $unidad->nombre }} ({{ $unidad->abreviatura }})</option>
            @endforeach
        </select>
    </div>
    <div class="col-md-4">
        <label for="productoStockMinimo" class="field-label-app">Stock mínimo</label>
        <div class="input-group">
            <input type="number" id="productoStockMinimo" name="stockMinimo" value="{{ $valor('stockMinimo', $producto?->stockMinimo) }}" min="0" max="999999" step="1"
                   class="form-control input-app @error('stockMinimo') is-invalid @enderror"
                   placeholder="{{ \App\Models\Producto::stockMinimoPorDefecto() }}">
            <span class="input-group-text input-suffix">piezas</span>
        </div>
        <p class="field-help m-0 mt-1">Vacío = {{ \App\Models\Producto::stockMinimoPorDefecto() }} (el general de la tienda).</p>
    </div>
    <div class="col-md-4">
        <span class="field-label-app d-block">Ubicación en almacén</span>
        <div class="row g-2">
            <div class="col-12">
                <label for="productoZona" class="visually-hidden">Zona</label>
                {{-- La lista sugiere las zonas que ya existen; también se puede escribir una nueva --}}
                <input type="text" id="productoZona" name="zona" value="{{ $valor('zona', $partes ? $ubicacion->pasillo : $ubicacion?->texto()) }}" maxlength="16" list="zonasExistentes"
                       class="form-control input-app @error('zona') is-invalid @enderror" placeholder="Zona (ej. Zona A · Frenos)">
                <datalist id="zonasExistentes">
                    @foreach ($zonas as $zona)
                        <option value="{{ $zona }}"></option>
                    @endforeach
                </datalist>
            </div>
            <div class="col-6">
                <label for="productoAnaquel" class="visually-hidden">Anaquel</label>
                <input type="text" id="productoAnaquel" name="anaquel" value="{{ $valor('anaquel', $ubicacion?->anaquel) }}" maxlength="9" data-permitir="A-Z0-9-" data-mensaje="Sólo letras, números y guiones (sin espacios, ñ ni acentos)."
                       class="form-control input-app mayusculas @error('anaquel') is-invalid @enderror" placeholder="Anaquel A-02">
            </div>
            <div class="col-6">
                <label for="productoRack" class="visually-hidden">Rack</label>
                <input type="text" id="productoRack" name="rack" value="{{ $valor('rack', $ubicacion?->rack) }}" maxlength="9" data-permitir="A-Z0-9-" data-mensaje="Sólo letras, números y guiones (sin espacios, ñ ni acentos)."
                       class="form-control input-app mayusculas @error('rack') is-invalid @enderror" placeholder="Rack R-01">
            </div>
        </div>
    </div>

    <div class="col-12">
        <label for="productoDescripcion" class="field-label-app">Descripción <span class="field-help">(opcional)</span></label>
        <textarea id="productoDescripcion" name="descripcion" rows="2" maxlength="500"
                  class="form-control input-app @error('descripcion') is-invalid @enderror" placeholder="Ej. Juego delantero para Nissan Versa">{{ $valor('descripcion', $producto?->descripcion) }}</textarea>
    </div>

    {{-- Vehículos compatibles: cada uno se agrega como "chip" con sus campos ocultos --}}
    <div class="col-lg-8">
        <span class="field-label-app d-block">Vehículos compatibles</span>
        <div class="row g-2 align-items-end" id="nuevoVehiculo">
            <div class="col-6 col-md-3">
                <label for="vehiculoMarca" class="field-help d-block mb-1">Marca</label>
                <select id="vehiculoMarca" class="form-select input-app">
                    <option value="">Elige la marca</option>
                    @foreach ($marcasVehiculo as $marcaVehiculo)
                        <option value="{{ $marcaVehiculo->idMarcaVehiculo }}">{{ $marcaVehiculo->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label for="vehiculoModelo" class="field-help d-block mb-1">Modelo</label>
                <select id="vehiculoModelo" class="form-select input-app" disabled>
                    <option value="">Primero la marca</option>
                </select>
            </div>
            <div class="col-4 col-md-2">
                <label for="vehiculoDesde" class="field-help d-block mb-1">Año desde</label>
                <input type="number" id="vehiculoDesde" min="1950" max="{{ now()->year + 1 }}" class="form-control input-app" placeholder="2012">
            </div>
            <div class="col-4 col-md-2">
                <label for="vehiculoHasta" class="field-help d-block mb-1">Año hasta</label>
                <input type="number" id="vehiculoHasta" min="1950" max="{{ now()->year + 1 }}" class="form-control input-app" placeholder="2019">
            </div>
            <div class="col-4 col-md-2">
                <button type="button" class="btn-app btn-app-outline w-100" id="botonAgregarVehiculo">Agregar</button>
            </div>
        </div>
        <p class="field-help text-danger m-0 mt-1 d-none" id="vehiculoError"></p>

        <script type="application/json" id="modelosPorMarca">@json($marcasVehiculo->mapWithKeys(fn ($m) => [$m->idMarcaVehiculo => $m->modelos->map(fn ($x) => ['id' => $x->idModeloVehiculo, 'nombre' => $x->nombre])->values()]))</script>

        <div class="d-flex flex-wrap gap-2 mt-3" id="listaVehiculos">
            @foreach (array_values(is_array($vehiculos) ? $vehiculos : []) as $i => $vehiculo)
                @if (is_array($vehiculo) && isset($nombresModelos[(int) ($vehiculo['modelo'] ?? 0)]))
                    <span class="chip-vehiculo">
                        {{ $nombresModelos[(int) $vehiculo['modelo']] }} · {{ $vehiculo['desde'] ?? '' }}{{ !empty($vehiculo['hasta']) ? '–' . $vehiculo['hasta'] : '' }}
                        <input type="hidden" name="vehiculos[{{ $i }}][modelo]" value="{{ $vehiculo['modelo'] }}">
                        <input type="hidden" name="vehiculos[{{ $i }}][desde]" value="{{ $vehiculo['desde'] ?? '' }}">
                        <input type="hidden" name="vehiculos[{{ $i }}][hasta]" value="{{ $vehiculo['hasta'] ?? '' }}">
                        <button type="button" class="chip-quitar" aria-label="Quitar vehículo">&times;</button>
                    </span>
                @endif
            @endforeach
        </div>
        <p class="field-help m-0 mt-2" id="vehiculosVacio">Puedes agregar o quitar vehículos de la lista. Sin vehículos, la pieza se muestra como «Universal».</p>
    </div>

    {{-- Imagen: el <label> hace que toda la caja abra el selector de archivos --}}
    <div class="col-lg-4">
        <span class="field-label-app d-block">Imagen del producto</span>
        <label for="productoImagen" class="zona-imagen d-flex flex-column align-items-center justify-content-center text-center @error('imagen') is-invalid @enderror">
            <img @if ($imagenActual) src="{{ $imagenActual }}" @endif alt="" id="imagenVista" class="imagen-vista {{ $imagenActual ? '' : 'd-none' }}">
            <span id="imagenIndicaciones" class="{{ $imagenActual ? 'd-none' : '' }}">
                <span class="icono icono-lg d-block mx-auto mb-2" style="--icono: url('{{ asset('imagenes/icon-download.svg') }}'); transform: rotate(180deg)"></span>
                <span class="d-block text-muted small">Arrastra una imagen aquí</span>
                <span class="d-block btn-text">o selecciona una imagen</span>
            </span>
        </label>
        <input type="file" id="productoImagen" name="imagen" accept="image/png,image/jpeg" class="visually-hidden">
        <div class="d-flex justify-content-between mt-2">
            <span class="field-help" id="imagenAyuda">PNG o JPG · Hasta 5 MB</span>
            <label for="productoImagen" class="btn-text {{ $imagenActual ? '' : 'd-none' }}" id="imagenCambiar">Cambiar imagen</label>
        </div>
        @if ($errors->any())
            <p class="field-help m-0 mt-1">Si habías elegido una imagen nueva, vuelve a seleccionarla.</p>
        @endif
    </div>
</div>
