{{--
    "Ayuda" (botón de la barra de arriba). La misma pantalla para todos los roles; cada quien ve
    sus guías paso a paso, sus preguntas frecuentes y a quién acudir. Lo manda Ayuda\AyudaController.
    Los textos están en App\Support\Ayuda. El buscador filtra guías y preguntas (javascript/ayuda.js).
--}}
@extends($layout)

@section('titulo', 'Ayuda')
@section('menu', 'ayuda')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/ayuda.css') }}">
@endpush

@section('pagina')
    <div class="ayuda-contenedor">
        <a href="{{ route($yo->rutaInicio()) }}" class="btn-text d-inline-flex align-items-center gap-2 mb-3">← Volver a la pantalla principal</a>

        <div class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-4">
            <div>
                <h1 class="page-heading m-0">Ayuda</h1>
                <p class="page-description m-0 mt-1">{{ $ayuda['intro'] }}</p>
            </div>
            <span class="rol-chip">{{ $yo->rolTexto() }}</span>
        </div>

        <div class="mb-4">
            <label for="buscarAyuda" class="visually-hidden">Buscar en la ayuda</label>
            <input type="search" id="buscarAyuda" class="form-control input-app ayuda-buscador" placeholder="Busca: cobrar, descuento, corte, incidencia, contraseña…" autocomplete="off">
            <p class="field-help m-0 mt-2 d-none" id="ayudaSinResultados">No encontramos nada con esa palabra. Prueba con otra o pregúntale a tu gerente.</p>
        </div>

        <div class="row g-4">
            <div class="col-lg-8 d-flex flex-column gap-4">
                {{-- ---------- Guías ---------- --}}
                <section aria-labelledby="tituloGuias">
                    <h2 class="panel-title mb-3" id="tituloGuias">Guías paso a paso</h2>
                    <div class="row g-3">
                        @foreach ($ayuda['guias'] as $guia)
                            <div class="col-md-6" data-ayuda-bloque>
                                <article class="panel h-100">
                                    <div class="panel-body d-flex flex-column gap-2">
                                        <h3 class="ayuda-guia-titulo m-0">{{ $guia['titulo'] }}</h3>
                                        <p class="field-help m-0">{{ $guia['resumen'] }}</p>
                                        <ol class="ayuda-pasos m-0">
                                            @foreach ($guia['pasos'] as $paso)
                                                <li>{{ $paso }}</li>
                                            @endforeach
                                        </ol>
                                    </div>
                                </article>
                            </div>
                        @endforeach
                    </div>
                </section>

                {{-- ---------- Preguntas frecuentes ---------- --}}
                <section aria-labelledby="tituloPreguntas">
                    <h2 class="panel-title mb-3" id="tituloPreguntas">Preguntas frecuentes</h2>
                    <div class="panel ayuda-preguntas">
                        @foreach ($ayuda['preguntas'] as $i => $faq)
                            <details class="ayuda-pregunta" data-ayuda-bloque @if ($i === 0) open @endif>
                                <summary>{{ $faq['pregunta'] }}</summary>
                                <p class="m-0">{{ $faq['respuesta'] }}</p>
                            </details>
                        @endforeach
                    </div>
                </section>
            </div>

            {{-- ---------- Contacto ---------- --}}
            <aside class="col-lg-4" aria-labelledby="tituloContacto">
                <section class="panel ayuda-contacto">
                    <div class="panel-body d-flex flex-column gap-3">
                        <div>
                            <h2 class="panel-title m-0" id="tituloContacto">¿Necesitas a alguien?</h2>
                            <p class="panel-text m-0 mt-1">Para permisos, dudas o si algo no funciona, acude a un gerente o administrador.</p>
                        </div>

                        @forelse ($contactos as $contacto)
                            <div class="d-flex align-items-start gap-3">
                                <span class="ayuda-iniciales" aria-hidden="true">{{ $contacto->iniciales() }}</span>
                                <div class="small">
                                    <div class="fw-semibold text-dark">{{ $contacto->nombreCompleto() }}</div>
                                    <div class="text-muted">{{ $contacto->rolTexto() }}</div>
                                    @if ($contacto->telefono)
                                        <a href="tel:{{ preg_replace('/\D/', '', $contacto->telefono) }}" class="d-block btn-text">{{ $contacto->telefono }}</a>
                                    @endif
                                    <a href="mailto:{{ $contacto->correoElectronico }}" class="d-block btn-text text-break">{{ $contacto->correoElectronico }}</a>
                                </div>
                            </div>
                        @empty
                            <p class="field-help m-0">Todavía no hay otros gerentes o administradores registrados.</p>
                        @endforelse

                        @if ($tienda['telefono'] || $tienda['direccion'])
                            <div class="border-top pt-3 small">
                                <div class="fw-semibold text-dark">{{ $tienda['nombre'] }}</div>
                                @if ($tienda['direccion'])
                                    <div class="text-muted">{{ $tienda['direccion'] }}</div>
                                @endif
                                @if ($tienda['telefono'])
                                    <a href="tel:{{ preg_replace('/\D/', '', $tienda['telefono']) }}" class="btn-text">{{ $tienda['telefono'] }}</a>
                                @endif
                            </div>
                        @endif
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('javascript/ayuda.js') }}"></script>
@endpush
