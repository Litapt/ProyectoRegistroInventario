{{-- ¡Contraseña actualizada! (RecuperarContrasenaController@listo) --}}
@extends('recuperar.marco')

@section('titulo', '¡Contraseña actualizada!')
@section('icono')<img src="{{ asset('imagenes/icon-circle-check.svg') }}" width="28" height="28" alt="">@endsection
@section('subtitulo', 'Tu contraseña se actualizó correctamente. Ya puedes iniciar sesión con tus datos.')

@section('formulario')
    <a href="{{ route('login') }}" class="btn btn-login w-100 fw-semibold d-flex align-items-center justify-content-center">Ir a iniciar sesión</a>
@endsection
