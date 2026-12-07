{{-- Paso 3 de 3 · Crea una nueva contraseña (RecuperarContrasenaController@nueva) --}}
@extends('recuperar.marco')

@section('titulo', 'Crea una nueva contraseña')
@section('paso', 'Paso 3 de 3')
@section('icono')<img src="{{ asset('imagenes/lock.svg') }}" width="28" height="28" alt="">@endsection
@section('subtitulo', 'Tu nueva contraseña debe ser diferente a la que tenías.')

@section('formulario')
    <form action="{{ route('recuperar.guardar') }}" method="post" class="login-form d-flex flex-column" novalidate>
        @csrf
        @method('PUT')
        <div class="login-fields d-flex flex-column">
            @foreach ([['contrasena', 'Nueva contraseña'], ['contrasena_confirmation', 'Confirmar contraseña']] as [$campo, $etiqueta])
                <div>
                    <label for="{{ $campo }}" class="form-label login-label fw-medium mb-2">{{ $etiqueta }}</label>
                    <div class="position-relative">
                        <input type="password" id="{{ $campo }}" name="{{ $campo }}"
                               class="form-control login-input login-input-password @error('contrasena') is-invalid @enderror"
                               placeholder="••••••••" maxlength="255" autocomplete="new-password" required
                               @if ($loop->first) autofocus @endif>
                        <button type="button" class="btn-eye position-absolute top-50 translate-middle-y" data-ojo="{{ $campo }}" aria-label="Mostrar contraseña">
                            <img src="{{ asset('imagenes/eye.svg') }}" width="20" height="20" alt="">
                        </button>
                    </div>
                </div>
            @endforeach

            @error('contrasena')
                <div class="text-danger small" role="alert">{{ $message }}</div>
            @enderror

            {{-- Se palomean solas mientras escribe (recuperar.js) --}}
            <ul class="reglas-contrasena list-unstyled row row-cols-1 row-cols-sm-2 g-2 m-0" aria-live="polite">
                <li class="d-flex align-items-center gap-2" data-regla="largo"><span class="palomita" aria-hidden="true"></span>Mínimo 8 caracteres.</li>
                <li class="d-flex align-items-center gap-2" data-regla="mayuscula"><span class="palomita" aria-hidden="true"></span>Al menos una letra mayúscula.</li>
                <li class="d-flex align-items-center gap-2" data-regla="numero"><span class="palomita" aria-hidden="true"></span>Al menos un número.</li>
                <li class="d-flex align-items-center gap-2" data-regla="iguales"><span class="palomita" aria-hidden="true"></span>Las contraseñas coinciden.</li>
            </ul>
        </div>

        <div class="d-flex flex-column gap-3">
            <button type="submit" class="btn btn-login w-100 fw-semibold">Restablecer contraseña</button>
            @include('recuperar.volver')
        </div>
    </form>
@endsection

@push('scripts')
    <script src="{{ asset('javascript/recuperar.js') }}"></script>
@endpush
