<?php

use App\Http\Middleware\CierreSesionPorInactividad;
use App\Http\Middleware\RequierePermiso;
use App\Http\Middleware\RequiereRol;
use App\Http\Middleware\RequiereTurnoAbierto;
use App\Http\Middleware\SesionUnica;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Illuminate\Support\Facades\Auth;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Nombres cortos para las rutas:
        //   ->middleware('rol:ADMINISTRADOR')          quién entra a una sección
        //   ->middleware('permiso:ventas.cancelar')    quién puede hacer una acción
        //   ->middleware('turno')                      el cajero ya abrió su turno de caja
        $middleware->alias([
            'rol' => RequiereRol::class,
            'permiso' => RequierePermiso::class,
            'turno' => RequiereTurnoAbierto::class,
        ]);

        // Cierra la sesión si no se usa en X minutos (Configuración → Seguridad)
        // y una cuenta sólo puede estar abierta en un dispositivo a la vez (la última que entró)
        $middleware->web(append: [CierreSesionPorInactividad::class, SesionUnica::class]);

        // Sin sesión, cualquier página protegida manda al inicio de sesión
        $middleware->redirectGuestsTo(fn () => route('login'));

        // Si alguien con la sesión abierta entra al inicio de sesión, lo manda a su pantalla
        $middleware->redirectUsersTo(function (Request $request) {
            $rutaInicio = Auth::user()?->rutaInicio();

            if ($rutaInicio !== null) {
                return route($rutaInicio);
            }

            // Su rol no tiene pantalla: se cierra la sesión para que vea el inicio de sesión
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return route('login');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Cuando un formulario regresa con errores, estas contraseñas NUNCA se guardan en la sesión
        $exceptions->dontFlash([
            'contrasena', 'contrasena_confirmation', 'contrasena_autoriza',
            'contrasenaActual', 'contrasenaNueva', 'contrasenaNueva_confirmation', 'contrasenaConfirmar',
            'codigo',
        ]);

        /*
            Error 419 "la página caducó": pasa cuando la página estuvo abierta mucho tiempo (o se cerró
            la sesión) y luego mandan el formulario. En vez de una pantalla de error, se regresa a la
            misma página con un aviso y con lo que habían escrito (menos las contraseñas).
        */
        // (Laravel ya lo convirtió en un HttpException 419 cuando llega aquí)
        $exceptions->render(function (HttpException $e, Request $request) {
            if (!$e->getPrevious() instanceof TokenMismatchException || $request->expectsJson()) {
                return null;   // otros errores, y las consultas de JavaScript, siguen normal
            }

            $anterior = url()->previous();
            $destino = $anterior && $anterior !== $request->fullUrl() ? $anterior : route('login');

            return redirect()->to($destino)
                ->withInput($request->except(['_token', '_method', 'contrasena', 'contrasena_confirmation',
                    'contrasena_autoriza', 'contrasenaActual', 'contrasenaNueva', 'contrasenaNueva_confirmation',
                    'contrasenaConfirmar', 'codigo']))
                ->with('alerta', ['warning', 'La página estuvo abierta mucho tiempo y no se guardó nada. Revisa los datos y vuelve a intentarlo.']);
        });
    })->create();
