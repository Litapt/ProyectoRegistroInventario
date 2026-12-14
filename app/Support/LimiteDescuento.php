<?php

namespace App\Support;

use App\Models\Configuracion;
use App\Models\Trabajador;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/*
    Permisos de descuento por tipo de usuario (cambios del sistema, parte siete).
    El ADMINISTRADOR los pone en Configuración → Ventas → «Permisos de descuento».

      - Vendedor: hasta su límite (5 % si no se ha cambiado) aplica descuento solo;
        si pide más, lo autoriza un gerente o un administrador.
      - Gerente: hasta su límite (20 % si no se ha cambiado) solo; si pide más, lo autoriza
        un ADMINISTRADOR. Un gerente tampoco puede autorizar a otros más de su propio límite.
      - Administrador: sin límite.
      - Cajero y almacenista no ponen descuentos (el cajero cobra el que ya trae el pedido).

    Se guardan en la tabla "configuraciones" (descuentoMaximoVENDEDOR, descuentoMaximoGERENTE).
*/
class LimiteDescuento
{
    public const POR_DEFECTO = [Trabajador::ROL_VENDEDOR => 5.0, Trabajador::ROL_GERENTE => 20.0];

    public const NOMBRES = [Trabajador::ROL_VENDEDOR => 'Vendedor', Trabajador::ROL_GERENTE => 'Gerente'];

    public static function clave(string $rol): string
    {
        return 'descuentoMaximo' . $rol;
    }

    /* El límite que puso el administrador para ese rol (o el de por defecto) */
    public static function deRol(string $rol): float
    {
        return round((float) Configuracion::valor(self::clave($rol), (string) (self::POR_DEFECTO[$rol] ?? 0)), 2);
    }

    /* Hasta cuánto aplica $quien sin pedir permiso. null = sin límite (administrador) */
    public static function maximo(Trabajador $quien): ?float
    {
        if ($quien->tieneRol(Trabajador::ROL_ADMINISTRADOR)) {
            return null;
        }
        foreach (array_keys(self::POR_DEFECTO) as $rol) {
            if ($quien->tieneRol($rol)) {
                return self::deRol($rol);
            }
        }

        return 0.0;
    }

    public static function pasaDelLimite(Trabajador $quien, float $porcentaje): bool
    {
        $maximo = self::maximo($quien);

        return $maximo !== null && $porcentaje > $maximo + 0.004;
    }

    /* ¿$autorizo puede autorizar ese descuento? El administrador siempre; el gerente, hasta su límite */
    public static function puedeAutorizar(Trabajador $autorizo, float $porcentaje): bool
    {
        return $autorizo->tieneRol(Trabajador::ROL_ADMINISTRADOR)
            || ($autorizo->tieneRol(Trabajador::ROL_GERENTE) && $porcentaje <= self::deRol(Trabajador::ROL_GERENTE) + 0.004);
    }

    /* Quién tiene que autorizar a $quien ("un gerente o administrador" / "un administrador") */
    public static function quienAutoriza(Trabajador $quien): string
    {
        return $quien->tieneRol(Trabajador::ROL_GERENTE) ? 'un administrador' : 'un gerente o administrador';
    }

    /* Lo que la pantalla necesita para avisar (javascript/vendedor/pedido.js) */
    public static function paraPantalla(Trabajador $quien): array
    {
        return ['maximo' => self::maximo($quien), 'quienAutoriza' => self::quienAutoriza($quien)];
    }

    /*
        Si $porcentaje pasa del límite de $quien, revisa el correo y la contraseña de quien autoriza
        (correo_autoriza / contrasena_autoriza). Regresa quién autorizó, o null si no hacía falta.
        Si falta o no puede autorizar ese porcentaje, error en $campo.
    */
    public static function autorizar(Request $request, Trabajador $quien, float $porcentaje, string $campo = 'autorizacion'): ?Trabajador
    {
        if (!self::pasaDelLimite($quien, $porcentaje)) {
            return null;
        }

        $limite = self::maximo($quien);
        $aviso = self::formato($porcentaje) . ' de descuento pasa de tu límite (' . self::formato($limite) . '): lo autoriza ' . self::quienAutoriza($quien) . '. ';

        $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
        if (is_string($autorizo)) {
            throw ValidationException::withMessages([$campo => $aviso . $autorizo]);
        }
        self::revisarQuePuedaAutorizar($autorizo, $porcentaje, $campo);

        return $autorizo;
    }

    /* Un gerente no autoriza más de su propio límite: ése lo autoriza un administrador */
    public static function revisarQuePuedaAutorizar(Trabajador $autorizo, float $porcentaje, string $campo): void
    {
        if (!self::puedeAutorizar($autorizo, $porcentaje)) {
            throw ValidationException::withMessages([$campo => self::formato($porcentaje) . ' de descuento pasa del límite del gerente ('
                . self::formato(self::deRol(Trabajador::ROL_GERENTE)) . '): lo autoriza un administrador.']);
        }
    }

    public static function formato(?float $porcentaje): string
    {
        return rtrim(rtrim(number_format((float) $porcentaje, 2, '.', ''), '0'), '.') . ' %';
    }
}
