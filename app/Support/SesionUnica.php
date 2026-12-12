<?php

namespace App\Support;

use App\Models\Trabajador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
    Una cuenta, un dispositivo a la vez.
    Si alguien entra con una cuenta que ya tenía la sesión abierta en otro dispositivo, entra el
    nuevo y el otro sale al inicio de sesión con un aviso (App\Http\Middleware\SesionUnica).

    Cómo se sabe cuál es la sesión buena:
      - al iniciar sesión se crea una "marca" al azar; se guarda en la sesión y en la caché
        (clave "sesion-unica-{id}"). La sesión cuya marca no coincide, es la vieja;
      - también se borran de la tabla "sessions" las otras sesiones de esa cuenta;
      - y se cambia el "Recordarme" (rememberToken), para que otro dispositivo no vuelva a entrar solo.
    Si la caché se limpia (al actualizar RADE), la primera sesión que se use vuelve a quedar como la buena.
*/
class SesionUnica
{
    private const CAMPO_SESION = 'sesionUnica';

    /* Lo llama LoginController antes de Auth::login() */
    public static function antesDeEntrar(Trabajador $trabajador): void
    {
        // El "Recordarme" de otros dispositivos deja de servir
        $trabajador->setRememberToken(Str::random(60));
        $trabajador->save();
    }

    /* Lo llama LoginController después de Auth::login() y de regenerar la sesión */
    public static function alEntrar(Request $request, Trabajador $trabajador): void
    {
        $marca = Str::random(40);
        $request->session()->put(self::CAMPO_SESION, $marca);
        Cache::forever(self::clave($trabajador), $marca);

        // Con sesiones en la base de datos (así está en el servidor), las otras se borran de una vez
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $trabajador->getAuthIdentifier())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }
    }

    /* ¿Esta sesión sigue siendo la buena? */
    public static function vigente(Request $request): bool
    {
        $trabajador = Auth::user();
        if (!$trabajador) {
            return true;
        }

        $buena = Cache::get(self::clave($trabajador));
        $mia = $request->session()->get(self::CAMPO_SESION);

        // Se limpió la caché, o entró con "Recordarme" en el mismo dispositivo: ésta queda como la buena
        if ($buena === null || $mia === null) {
            $marca = $buena ?? $mia ?? Str::random(40);
            Cache::forever(self::clave($trabajador), $marca);
            $request->session()->put(self::CAMPO_SESION, $marca);

            return true;
        }

        return hash_equals($buena, $mia);
    }

    private static function clave(Trabajador $trabajador): string
    {
        return 'sesion-unica-' . $trabajador->getAuthIdentifier();
    }
}
