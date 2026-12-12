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
    Una sesión sin marca (abierta antes de esta parte) sólo sigue si es la primera; las demás se cierran.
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

        // Volvió a entrar solo con "Recordarme": ese recordatorio sólo sirve en el último dispositivo
        // que inició sesión (los demás se invalidan al entrar), así que ésta es la buena
        if ($mia === null && Auth::guard()->viaRemember()) {
            $marca = $buena ?? Str::random(40);
            Cache::forever(self::clave($trabajador), $marca);
            $request->session()->put(self::CAMPO_SESION, $marca);

            return true;
        }

        // Se limpió la caché (al actualizar RADE): la primera sesión que se use queda como la buena
        if ($buena === null) {
            $marca = $mia ?? Str::random(40);
            Cache::forever(self::clave($trabajador), $marca);
            $request->session()->put(self::CAMPO_SESION, $marca);

            return true;
        }

        // Una sesión sin marca cuando ya hay otra buena (por ejemplo, abierta antes de esta parte): se cierra
        return $mia !== null && hash_equals($buena, $mia);
    }

    private static function clave(Trabajador $trabajador): string
    {
        return 'sesion-unica-' . $trabajador->getAuthIdentifier();
    }
}
