{{--
    Ayuda para entrar: la abre el botón "Ayuda" de la pantalla de inicio de sesión.
    Es para quien todavía NO ha iniciado sesión, por eso no muestra nombres ni teléfonos.
    La ayuda completa de cada rol (guías paso a paso) está en /ayuda, ya con la sesión iniciada.
    Usa el mismo marco que "¿Olvidaste tu contraseña?" (recuperar/marco).
--}}
@extends('recuperar.marco')

@section('titulo', 'Ayuda para entrar')
@section('subtitulo', 'Respuestas rápidas para iniciar sesión en RADE.')

@section('icono')
    <img src="{{ asset('imagenes/icon-help.svg') }}" width="28" height="28" alt="">
@endsection

@push('estilos')
    <link rel="stylesheet" href="{{ asset('css/ayudaAcceso.css') }}">
@endpush

@section('formulario')
    <div class="acceso-preguntas">
        <details class="acceso-pregunta" open>
            <summary>¿Cómo entro?</summary>
            <p>Escribe el correo y la contraseña que te dio el administrador y presiona «Iniciar sesión».
               Todos los puestos entran por la misma pantalla y RADE te lleva a la tuya.</p>
        </details>

        <details class="acceso-pregunta">
            <summary>Olvidé mi contraseña</summary>
            <p>Usa <a href="{{ route('recuperar.correo') }}">¿Olvidaste tu contraseña?</a>
               Te llega un código de {{ \App\Support\CodigoRecuperacion::DIGITOS }} números a tu correo
               (revisa también la carpeta de spam). El código sirve {{ \App\Support\CodigoRecuperacion::MINUTOS_VIGENCIA }} minutos.</p>
        </details>

        <details class="acceso-pregunta">
            <summary>Dice que mis datos son incorrectos</summary>
            <p>Revisa que el correo esté bien escrito y que no esté activado Bloq Mayús: la contraseña
               distingue mayúsculas de minúsculas. Con el ojito puedes ver lo que escribiste.</p>
        </details>

        <details class="acceso-pregunta">
            <summary>Dice que hubo demasiados intentos</summary>
            <p>Por seguridad, después de varios intentos fallidos RADE pide esperar. Espera un minuto y vuelve a intentar.</p>
        </details>

        <details class="acceso-pregunta">
            <summary>No tengo cuenta o mi cuenta no entra</summary>
            <p>Las cuentas las crea y las activa el administrador de la tienda. Pídele que te dé de alta
               o que revise que tu cuenta esté activa.</p>
        </details>
    </div>

    @include('recuperar.volver')
@endsection
