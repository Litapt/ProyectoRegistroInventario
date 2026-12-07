{{-- Paso 2 de 3 · Revisa tu correo (RecuperarContrasenaController@codigo) --}}
@extends('recuperar.marco')

@section('titulo', 'Revisa tu correo')
@section('paso', 'Paso 2 de 3')
@section('icono')<img src="{{ asset('imagenes/lock.svg') }}" width="28" height="28" alt="">@endsection
@section('subtitulo')
    Enviamos un código de {{ \App\Support\CodigoRecuperacion::DIGITOS }} dígitos a
    <strong class="text-break">{{ $correo }}</strong>. Ingrésalo para continuar.
@endsection

@section('formulario')
    <form action="{{ route('recuperar.verificar') }}" method="post" class="login-form d-flex flex-column" novalidate>
        @csrf
        <div class="login-fields d-flex flex-column">
            <div>
                <label for="codigo" class="form-label login-label fw-medium mb-2">Código de verificación</label>
                {{-- one-time-code: en el celular el teclado ofrece pegar el código que llegó --}}
                <input type="text" id="codigo" name="codigo" inputmode="numeric" pattern="[0-9]*"
                       maxlength="{{ \App\Support\CodigoRecuperacion::DIGITOS }}" autocomplete="one-time-code"
                       class="form-control login-input input-codigo @error('codigo') is-invalid @enderror"
                       placeholder="{{ str_repeat('0', \App\Support\CodigoRecuperacion::DIGITOS) }}" required autofocus
                       aria-describedby="codigoAyuda">
                @error('codigo')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
                <p id="codigoAyuda" class="login-help mt-2 mb-0">El código expira en {{ \App\Support\CodigoRecuperacion::MINUTOS_VIGENCIA }} minutos.</p>
            </div>
        </div>

        <div class="d-flex flex-column gap-3">
            <button type="submit" class="btn btn-login w-100 fw-semibold">Verificar código</button>

            <p class="login-register text-center m-0">
                ¿No recibiste el código?
                {{-- El botón está en otro formulario (form="formReenviar") para no mandar el código escrito --}}
                <button type="submit" form="formReenviar" id="botonReenviar"
                        class="login-link btn btn-link p-0 fw-medium text-decoration-none align-baseline"
                        data-esperar="{{ $esperar }}" @disabled($esperar > 0)>
                    Reenviar<span id="cuentaReenviar">@if ($esperar > 0) en {{ sprintf('%02d:%02d', intdiv($esperar, 60), $esperar % 60) }}@endif</span>
                </button>
            </p>

            @include('recuperar.volver')
        </div>
    </form>

    <form action="{{ route('recuperar.reenviar') }}" method="post" id="formReenviar" class="d-none">
        @csrf
    </form>
@endsection

@push('scripts')
    <script src="{{ asset('javascript/recuperar.js') }}"></script>
@endpush
