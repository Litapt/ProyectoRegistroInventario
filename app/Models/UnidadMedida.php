<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/*
    Unidad de medida: en qué se cuenta un producto (Pieza "pza", Juego "jgo", Litro "L"...).
    Tabla: unidadesMedida (llave idUnidadMedida). Las cantidades siguen siendo enteras.
*/
class UnidadMedida extends Model
{
    public const PIEZA = 'Pieza';

    protected $table = 'unidadesMedida';
    protected $primaryKey = 'idUnidadMedida';
    public $timestamps = false;

    protected $fillable = ['nombre', 'abreviatura'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function scopeActivas(Builder $query): Builder
    {
        return $query->where('activo', true)->orderBy('idUnidadMedida');
    }

    /* "jgo" de la unidad con ese id (todas se leen una sola vez por página: son pocas) */
    public static function abreviaturaDe(?int $id): ?string
    {
        if ($id === null) {
            return null;
        }

        $peticion = request();
        if (!$peticion->attributes->has('abreviaturasUnidad')) {
            $peticion->attributes->set('abreviaturasUnidad', static::pluck('abreviatura', 'idUnidadMedida'));
        }

        return $peticion->attributes->get('abreviaturasUnidad')->get($id);
    }

    /* La que se pone si no eligen otra */
    public static function pieza(): ?self
    {
        return static::firstWhere('nombre', self::PIEZA);
    }
}
