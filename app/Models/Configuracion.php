<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/*
    Ajustes de la tienda guardados como clave → valor (IVA, nombre de la tienda...).
    Tabla: configuraciones (llave idConfiguracion).

    Leer:     Configuracion::valor('iva', '16')
    Guardar:  Configuracion::guardar('iva', '16', $trabajador)
*/
class Configuracion extends Model
{
    protected $table = 'configuraciones';
    protected $primaryKey = 'idConfiguracion';
    public $timestamps = false;

    protected $fillable = ['clave', 'valor', 'descripcion'];

    protected function casts(): array
    {
        return ['fechaActualizacion' => 'datetime'];
    }

    /* Guarda (o crea) una clave con quién y cuándo la cambió */
    public static function guardar(string $clave, ?string $valor, ?Trabajador $quien = null): void
    {
        $fila = static::firstOrNew(['clave' => $clave]);
        $fila->valor = $valor;
        $fila->fechaActualizacion = now();
        $fila->fk_idTrabajadorActualizacion = $quien?->idTrabajador;
        $fila->save();

        self::recordados()->forget($clave);
    }

    /* Valor de una clave; si no existe o está vacía regresa $porDefecto */
    public static function valor(string $clave, ?string $porDefecto = null): ?string
    {
        // Se lee una sola vez por página (el IVA se usa en cada producto de una búsqueda)
        $recordados = self::recordados();
        if (!$recordados->has($clave)) {
            $recordados->put($clave, static::where('clave', $clave)->value('valor'));
        }
        $valor = $recordados->get($clave);

        return ($valor === null || $valor === '') ? $porDefecto : $valor;
    }

    /*
        Lo ya leído en ESTA petición (se guarda en la petición, así cada página empieza de cero
        y nunca se queda con un valor viejo).
    */
    private static function recordados(): \Illuminate\Support\Collection
    {
        $peticion = request();
        if (!$peticion->attributes->has('configuraciones')) {
            $peticion->attributes->set('configuraciones', collect());
        }

        return $peticion->attributes->get('configuraciones');
    }
}
