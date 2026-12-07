{{--
    Marco de las pantallas de "¿Olvidaste tu contraseña?": la misma barra y la misma tarjeta
    del inicio de sesión. Cada paso llena:
        @section('paso')       "Paso 1 de 3" (vacío en la pantalla final)
        @section('icono')      la imagen del cuadro de arriba
        @section('titulo')     título de la pestaña y de la tarjeta
        @section('subtitulo')  el texto gris de abajo del título
        @section('formulario') los campos y botones
--}}
@extends('layouts.base')

@section('clase-body', 'd-flex flex-column min-vh-100 bg-white')

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/index.css') }}">
    <link rel="stylesheet" href="{{ asset('css/recuperar.css') }}">
@endpush

@section('contenido')
    <header class="app-header d-flex align-items-center justify-content-between px-4 py-3 bg-white">
        <a href="{{ route('login') }}" class="d-flex align-items-center gap-12 text-decoration-none">
            <span class="logo-box d-flex align-items-center justify-content-center">
                <img src="{{ \App\Support\Tienda::logo() }}" width="20" height="20" alt="" class="logo-tienda">
            </span>
            <span class="brand-name fw-bold">{{ \App\Support\Tienda::nombre() }}</span>
        </a>
    </header>

    <main class="login-main flex-grow-1 d-flex align-items-center justify-content-center">
        <div class="login-card bg-white d-flex flex-column">

            <div class="d-flex flex-column align-items-center gap-12 text-center">
                <span class="login-icon d-flex align-items-center justify-content-center">
                    @yield('icono')
                </span>
                @hasSection('paso')
                    <span class="paso-recuperar">@yield('paso')</span>
                @endif
                <div class="d-flex flex-column gap-2">
                    <h1 class="login-title fw-bold m-0">@yield('titulo')</h1>
                    <p class="login-subtitle m-0">@yield('subtitulo')</p>
                </div>
            </div>

            @yield('formulario')

        </div>
    </main>
@endsection
