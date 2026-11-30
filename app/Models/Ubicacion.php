<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/*
    Lugar del almacén donde está un producto, por ejemplo "A-01-03".
    Tabla: ubicaciones (llave idUbicacion). "SIN-ASIGNAR" es la de los productos sin lugar.
*/
class Ubicacion extends Model
{
    public const SIN_ASIGNAR = 'SIN-ASIGNAR';

    protected $table = 'ubicaciones';
    protected $primaryKey = 'idUbicacion';
    public $timestamps = false;

    protected $fillable = ['codigoUbicacion', 'pasillo', 'rack', 'anaquel', 'nivel', 'posicion', 'descripcion'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'fk_idUbicacion', 'idUbicacion');
    }

    /*
        Busca la ubicación por su código; si no existe la crea.
        Texto vacío → "SIN-ASIGNAR". Ej.: Ubicacion::desdeTexto(' a-01-03 ') → A-01-03
    */
    public static function desdeTexto(?string $texto): self
    {
        $codigo = mb_strtoupper(trim((string) $texto));

        if ($codigo === '') {
            $codigo = self::SIN_ASIGNAR;
        }

        return static::firstOrCreate(
            ['codigoUbicacion' => $codigo],
            ['descripcion' => $codigo === self::SIN_ASIGNAR ? 'Sin asignar' : null]
        );
    }

    /*
        La del almacenista: zona, anaquel y rack por separado (ej. "Zona A · Frenos", "A-01", "R-01").
        El código junta las tres partes: "ZONA A · FRENOS · A-01 · R-01". Todo vacío → "SIN-ASIGNAR".
        Dos productos en el mismo lugar comparten la misma ubicación.
    */
    public static function desdePartes(?string $zona, ?string $anaquel, ?string $rack): self
    {
        $zona = trim((string) $zona);
        $anaquel = mb_strtoupper(trim((string) $anaquel));
        $rack = mb_strtoupper(trim((string) $rack));

        $codigo = implode(' · ', array_filter([mb_strtoupper($zona), $anaquel, $rack], fn ($parte) => $parte !== ''));
        if ($codigo === '') {
            return self::desdeTexto('');
        }

        $ubicacion = static::firstOrCreate(
            ['codigoUbicacion' => $codigo],
            ['pasillo' => $zona ?: null, 'anaquel' => $anaquel ?: null, 'rack' => $rack ?: null]
        );

        // Si ya existía sin sus partes (la escribieron de corrido), se completan
        if ($ubicacion->pasillo === null && $ubicacion->anaquel === null && $ubicacion->rack === null) {
            $ubicacion->fill(['pasillo' => $zona ?: null, 'anaquel' => $anaquel ?: null, 'rack' => $rack ?: null])->save();
        }

        return $ubicacion;
    }

    /* Columnas "Ubicación", "Anaquel" y "Rack" del inventario: si la escribieron de corrido, va toda en la zona */
    public function zona(): string
    {
        if ($this->pasillo !== null || $this->anaquel !== null || $this->rack !== null) {
            return (string) $this->pasillo;
        }

        return $this->texto();
    }

    /* Para mostrar en pantalla: '' si no tiene lugar asignado */
    public function texto(): string
    {
        return $this->codigoUbicacion === self::SIN_ASIGNAR ? '' : $this->codigoUbicacion;
    }
}
