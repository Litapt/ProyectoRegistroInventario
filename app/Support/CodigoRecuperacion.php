<?php

namespace App\Support;

use App\Models\Trabajador;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/*
    El código de 7 números de "¿Olvidaste tu contraseña?".

    No se guarda en ninguna tabla nueva: va en el caché de Laravel (la tabla "cache" que ya existe)
    y se borra solo a los 10 minutos. Del código sólo se guarda su versión cifrada (como las
    contraseñas), así que aunque alguien vea la base de datos no puede leerlo.

    Si se equivocan 5 veces, el código deja de servir y hay que pedir otro.
*/
class CodigoRecuperacion
{
    public const DIGITOS = 7;
    public const MINUTOS_VIGENCIA = 10;
    public const MAX_INTENTOS = 5;

    /* Crea un código nuevo (el anterior deja de servir) y lo regresa para mandarlo por correo */
    public static function generar(Trabajador $trabajador): string
    {
        // random_int es el generador seguro de PHP (no se puede adivinar como rand())
        $codigo = str_pad((string) random_int(0, 10 ** self::DIGITOS - 1), self::DIGITOS, '0', STR_PAD_LEFT);

        $vence = now()->addMinutes(self::MINUTOS_VIGENCIA);
        Cache::put(self::llave($trabajador), [
            'hash' => Hash::make($codigo),
            'intentos' => 0,
            'vence' => $vence->getTimestamp(),
        ], $vence);

        return $codigo;
    }

    /*
        Revisa el código escrito.
        Regresa true si es correcto (y lo borra para que no se use dos veces)
        o un texto con el error para mostrarlo.
    */
    public static function verificar(?Trabajador $trabajador, string $codigo): true|string
    {
        $vencido = 'El código ya no es válido (pasaron 10 minutos o hubo muchos intentos). Pide uno nuevo con «Reenviar».';

        // Si el correo no existe se contesta igual que con un código equivocado
        $guardado = $trabajador ? Cache::get(self::llave($trabajador)) : null;
        if ($trabajador && !$guardado) {
            return $vencido;
        }

        if ($guardado && Hash::check($codigo, $guardado['hash'])) {
            Cache::forget(self::llave($trabajador));

            return true;
        }

        if ($guardado) {
            $guardado['intentos']++;
            if ($guardado['intentos'] >= self::MAX_INTENTOS) {
                Cache::forget(self::llave($trabajador));

                return $vencido;
            }
            // Se vuelve a guardar sin alargar el tiempo que le queda
            Cache::put(self::llave($trabajador), $guardado, \Illuminate\Support\Carbon::createFromTimestamp($guardado['vence']));
        }

        return 'El código no es correcto. Revisa el correo e inténtalo de nuevo.';
    }

    public static function olvidar(Trabajador $trabajador): void
    {
        Cache::forget(self::llave($trabajador));
    }

    private static function llave(Trabajador $trabajador): string
    {
        return 'recuperarContrasena:' . $trabajador->idTrabajador;
    }
}
