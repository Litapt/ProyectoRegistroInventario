{{-- Paso 1 de 3 · ¿Olvidaste tu contraseña? (RecuperarContrasenaController@correo) --}}
@extends('recuperar.marco')

@section('titulo', '¿Olvidaste tu contraseña?')
@section('paso', 'Paso 1 de 3')
@section('icono')<img src="{{ asset('imagenes/lock.svg') }}" width="28" height="28" alt="">@endsection
@section('subtitulo', 'Ingresa el correo de tu cuenta y te enviaremos un código para restablecerla.')

@section('formulario')
    <form action="{{ route('recuperar.enviar') }}" method="post" class="login-form d-flex flex-column" novalidate>
        @csrf
        <div class="login-fields d-flex flex-column">
            <div>
                <label for="correo" class="form-label login-label fw-medium mb-2">Correo electrónico</label>
                <input type="email" id="correo" name="correoElectronico" value="{{ old('correoElectronico', $correo) }}"
                       class="form-control login-input @error('correoElectronico') is-invalid @enderror" placeholder="tu@email.com"
                       maxlength="120" autocomplete="username" required autofocus>
                @error('correoElectronico')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
        </div>

        <div class="d-flex flex-column gap-3">
            <button type="submit" class="btn btn-login w-100 fw-semibold">Enviar código</button>
            @include('recuperar.volver')
        </div>
    </form>
@endsection
