<?php

namespace App\Http\Middleware;

use App\Support\SesionUnica as Sesiones;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/*
    Una cuenta, un dispositivo a la vez (App\Support\SesionUnica).
    Si alguien inició sesión con esta cuenta en otro dispositivo, aquí se cierra y regresa
    al inicio de sesión con un aviso.
*/
class SesionUnica
{
    public const MENSAJE = 'Se inició sesión con tu cuenta en otro dispositivo, por eso se cerró aquí. Si no fuiste tú, cambia tu contraseña.';

    public function handle(Request $request, Closure $next): Response
    {
        if (Sesiones::vigente($request)) {
            return $next($request);
        }

        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $request->expectsJson()
            ? response()->json(['message' => self::MENSAJE], 401)
            : redirect()->route('login')->with('alerta', ['warning', self::MENSAJE]);
    }
}
