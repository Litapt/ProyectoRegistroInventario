<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
    Motivos para EDITAR un producto (tabla motivos, categoriaMotivo = 'EDICION').
    Sólo agrega renglones: no cambia la estructura de ninguna tabla.

    El almacenista los elige de una lista al editar un producto (paso 2 "Motivo"); también puede
    escribir otro con "Otro motivo". El administrador agrega, renombra o desactiva estos motivos en
    Configuración → Catálogos → Motivos → «Edición de producto».
    insertOrIgnore salta los que ya existen, así que no se duplican.
*/
return new class extends Migration
{
    private const MOTIVOS = [
        'El proveedor cambió el precio',
        'Corrección de datos mal capturados',
        'Cambio de ubicación en el almacén',
        'Actualización de la foto',
        'Se agregaron vehículos compatibles',
        'Cambio de marca o de proveedor',
    ];

    public function up(): void
    {
        DB::table('motivos')->insertOrIgnore(
            array_map(fn ($nombre) => ['categoriaMotivo' => 'EDICION', 'nombre' => $nombre], self::MOTIVOS)
        );
    }

    public function down(): void
    {
        // Se guardan como texto en las solicitudes (no como llave), así que se pueden quitar sin romper nada
        DB::table('motivos')->where('categoriaMotivo', 'EDICION')->whereIn('nombre', self::MOTIVOS)->delete();
    }
};
