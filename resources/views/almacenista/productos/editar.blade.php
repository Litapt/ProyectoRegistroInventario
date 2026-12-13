{{--
    "Editar producto · 1 Editar / 2 Motivo / 3 Autorización" (Figma). Lo manda Almacenista\ProductoController@edit.
    Los 3 pasos están en la misma pantalla (javascript/almacenista/pasos.js los muestra uno por uno).
    Paso 3: "Autorizar cambios" (correo y contraseña de un gerente o administrador: se aplica ya)
    o "Guardar solicitud de cambios" (queda pendiente; no cambia nada todavía).
    Si el servidor regresa un error, abre el paso donde está (session('paso')).
--}}
@extends('layouts.barraSuperior')

@section('titulo', 'Editar producto')

@section('navegacion')
    @include('almacenista.menu', ['activo' => 'inventario'])
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/administrador/productos.css') }}">
    <link rel="stylesheet" href="{{ asset('css/almacenista/almacenista.css') }}">
@endpush

@section('pagina')
    @php
        $paso = (int) session('paso', 1);
    @endphp

    <div class="tarjeta-producto" data-pasos data-paso-inicial="{{ $paso }}">
        <nav class="field-help mb-2" aria-label="Ruta">
            <a href="{{ route('almacenista.inicio') }}" class="text-reset">Inventario</a> / Editar producto
        </nav>
        <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
            <h1 class="page-heading m-0">Editar producto</h1>
            <span class="field-help" data-paso-texto>Paso {{ $paso }} de 3</span>
        </div>

        @include('almacenista.pasos', ['pasos' => ['Editar', 'Motivo', 'Autorización']])

        <form method="post" action="{{ route('almacenista.productos.update', $producto) }}" enctype="multipart/form-data" class="panel" id="formProducto" data-validar novalidate autocomplete="off">
            @csrf
            @method('PUT')

            @if ($errors->any())
                <div class="panel-body pb-0">@include('partials.errores')</div>
            @endif

            {{-- ---------- Paso 1: Editar ---------- --}}
            <section data-paso="1">
                <div class="panel-body d-flex flex-column gap-4">
                    <div class="pb-3 border-bottom">
                        <h2 class="panel-title fs-5 m-0">Datos del producto</h2>
                        <p class="panel-text m-0 mt-1">Revisa y modifica la información antes de continuar.</p>
                    </div>
                    @include('almacenista.productos.campos', ['producto' => $producto])
                </div>
                <div class="panel-body border-top d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <span class="field-help">Precios en MXN · Los cambios necesitan autorización.</span>
                    <div class="d-flex gap-3">
                        <a href="{{ route('almacenista.inicio') }}" class="btn-app btn-app-outline">Cancelar</a>
                        <button type="button" class="btn-app btn-app-primary" data-ir-a="2">Continuar</button>
                    </div>
                </div>
            </section>

            {{-- ---------- Paso 2: Motivo ---------- --}}
            <section data-paso="2" hidden>
                <div class="panel-body d-flex flex-column gap-3">
                    <div>
                        <h2 class="panel-title fs-5 m-0">Especificar motivo</h2>
                        <p class="panel-text m-0 mt-1">Describe por qué necesitas modificar la información del producto.</p>
                    </div>
                    @include('almacenista.productos.tarjeta', ['producto' => $producto, 'nota' => 'Edición pendiente de autorización'])
                    @php
                        // Lista de motivos (Configuración → Catálogos → Motivos → Edición de producto) + "Otro motivo"
                        $motivoAnterior = (string) old('motivo', '');
                        $esDeLista = $motivoAnterior !== '' && $motivosEdicion->contains($motivoAnterior);
                        $esOtro = $motivosEdicion->isEmpty() || ($motivoAnterior !== '' && !$esDeLista);
                    @endphp
                    <div data-motivo-edicion>
                        @if ($motivosEdicion->isNotEmpty())
                            <label for="motivoLista" class="field-label-app">Motivo de la modificación *</label>
                            <select id="motivoLista" required class="form-select input-app @error('motivo') is-invalid @enderror" data-motivo-lista>
                                <option value="">Elige un motivo</option>
                                @foreach ($motivosEdicion as $nombreMotivo)
                                    <option value="{{ $nombreMotivo }}" @selected($esDeLista && $motivoAnterior === $nombreMotivo)>{{ $nombreMotivo }}</option>
                                @endforeach
                                <option value="__otro" @selected($esOtro)>Otro motivo (escribirlo)</option>
                            </select>
                        @endif
                        {{-- Lo que se envía es esta casilla: con un motivo de la lista se llena sola y se oculta --}}
                        <div class="{{ $esOtro ? '' : 'd-none' }} {{ $motivosEdicion->isNotEmpty() ? 'mt-3' : '' }}" data-motivo-otro>
                            <div class="d-flex justify-content-between align-items-end">
                                <label for="motivo" class="field-label-app">{{ $motivosEdicion->isNotEmpty() ? 'Escribe el motivo' : 'Motivo de la modificación *' }}</label>
                                <button type="button" class="btn-text border-0 bg-transparent p-0 mb-2" data-limpiar="motivo">Limpiar</button>
                            </div>
                            <textarea id="motivo" name="motivo" rows="3" maxlength="500" data-requerido
                                      class="form-control input-app @error('motivo') is-invalid @enderror"
                                      placeholder="Ej. El proveedor cambió el precio de compra">{{ $motivoAnterior }}</textarea>
                        </div>
                        <p class="field-help m-0 mt-1">Obligatorio · Queda guardado en el historial del producto.</p>
                    </div>
                </div>
                <div class="panel-body border-top d-flex justify-content-between gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-ir-a="1">Atrás</button>
                    <button type="button" class="btn-app btn-app-primary" data-ir-a="3">Confirmar motivo</button>
                </div>
            </section>

            {{-- ---------- Paso 3: Autorización ---------- --}}
            <section data-paso="3" hidden>
                <div class="panel-body d-flex flex-column gap-3">
                    <div>
                        <h2 class="panel-title fs-5 m-0">Datos del gerente</h2>
                        <p class="panel-text m-0 mt-1">Autoriza ahora o guarda la solicitud para que el gerente la revise después.</p>
                    </div>
                    <div class="notice notice-info m-0">
                        <div class="notice-title">Se requiere autorización para aplicar este cambio</div>
                    </div>
                    @include('almacenista.productos.tarjeta', ['producto' => $producto, 'nota' => 'Edición pendiente de autorización'])
                    @include('cajero.autorizacion', ['prefijo' => 'editar', 'titulo' => 'Correo y contraseña del gerente o administrador'])
                    <div>
                        <div class="field-help">Motivo confirmado</div>
                        <p class="text-dark m-0 texto-motivo" data-motivo-confirmado></p>
                    </div>
                    <p class="field-help m-0 pt-2 border-top">Guardar la solicitud no aplica los cambios ni necesita los datos del gerente.</p>
                </div>
                <div class="panel-body border-top d-flex flex-wrap justify-content-between gap-3">
                    <button type="button" class="btn-app btn-app-outline" data-ir-a="2">Atrás</button>
                    <div class="d-flex flex-wrap justify-content-end gap-2">
                        <button type="submit" name="accion" value="solicitud" class="btn-app btn-app-soft" data-enviar>Guardar solicitud de cambios</button>
                        <a href="{{ route('almacenista.inicio') }}" class="btn-app btn-app-outline">Cancelar</a>
                        <button type="submit" name="accion" value="autorizar" class="btn-app btn-app-primary" data-enviar data-pide-autorizacion id="productoGuardar">Autorizar cambios</button>
                    </div>
                </div>
            </section>
        </form>

        <div class="d-flex justify-content-between field-help mt-3 px-1">
            <span>{{ $producto->nombre }}</span>
            <span>{{ $producto->codigoInterno }}</span>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('javascript/almacenista/producto.js') }}"></script>
    <script src="{{ asset('javascript/almacenista/pasos.js') }}"></script>
    <script src="{{ asset('javascript/almacenista/motivoEdicion.js') }}"></script>
@endpush
