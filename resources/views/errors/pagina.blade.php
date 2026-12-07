{{--
    Página de error en español (Laravel busca errors/404.blade.php, errors/500.blade.php...).
    Cada una incluye esta con:
        'codigo'  el número del error
        'titulo'  lo que pasó, en corto
        'texto'   qué puede hacer la persona
    Es sencilla a propósito: si el error fue de la base de datos, esta página no la necesita.
--}}
@php
    // Botón de regreso: a su pantalla si ya inició sesión; si no, al inicio de sesión
    try {
        $rutaInicio = auth()->user()?->rutaInicio();
    } catch (\Throwable) {
        $rutaInicio = null;
    }
    $regresar = $rutaInicio ? route($rutaInicio) : route('login');
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex">
    <title>{{ $titulo }} | {{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('imagenes/logo.svg') }}" type="image/svg+xml">
    <style>
        * { box-sizing: border-box; }
        body {
            margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
            padding: 24px 16px; background: #F9FAFB; color: #374151;
            font-family: Inter, system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif;
        }
        .tarjeta {
            width: 480px; max-width: 100%; padding: 48px 40px; text-align: center; background: #FFFFFF;
            border-radius: 24px; box-shadow: 0 12px 16px rgba(0, 0, 0, 0.08);
        }
        .codigo {
            display: inline-block; margin-bottom: 16px; padding: 4px 12px; color: #4F46E5;
            font-size: 13px; font-weight: 600; background: #EEF2FF; border-radius: 999px;
        }
        h1 { margin: 0 0 8px; color: #111827; font-size: 26px; line-height: 1.25; }
        p { margin: 0 0 32px; color: #6B7280; font-size: 15px; line-height: 1.5; }
        .boton {
            display: block; padding: 14px; color: #FFFFFF; font-size: 16px; font-weight: 600;
            text-decoration: none; background: #4F46E5; border-radius: 12px;
        }
        .boton:hover, .boton:focus-visible { background: #4338CA; }
        .atras {
            display: inline-block; margin-top: 16px; padding: 0; color: #6B7280; font: inherit; font-size: 14px;
            background: none; border: 0; cursor: pointer;
        }
        .atras:hover { color: #111827; }
        @media (max-width: 575.98px) { .tarjeta { padding: 32px 24px; } }
    </style>
</head>
<body>
    <main class="tarjeta">
        <span class="codigo">Error {{ $codigo }}</span>
        <h1>{{ $titulo }}</h1>
        <p>{{ $texto }}</p>
        <a href="{{ $regresar }}" class="boton">{{ $rutaInicio ? 'Ir a mi pantalla de inicio' : 'Ir a iniciar sesión' }}</a>
        <button type="button" class="atras" onclick="history.back()">← Regresar a la página anterior</button>
    </main>
</body>
</html>
