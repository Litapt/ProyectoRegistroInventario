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

    /* La que se pone si no eligen otra */
    public static function pieza(): ?self
    {
        return static::firstWhere('nombre', self::PIEZA);
    }
}
