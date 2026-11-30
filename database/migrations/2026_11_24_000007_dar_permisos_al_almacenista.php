<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
    Da sus permisos al rol ALMACENISTA (tabla rolPermisos): consulta el inventario, registra
    productos, hace ajustes de stock y reporta incidencias. Editar o eliminar productos le pide
    la autorización de un gerente o administrador en ese momento.
    Sólo AGREGA renglones; no borra ni cambia nada.

    Lo mismo en SQL (Workbench), si prefieres:

      INSERT IGNORE INTO rolPermisos (fk_idRol, fk_idPermiso)
      SELECT r.idRol, p.idPermiso FROM roles r CROSS JOIN permisos p
      WHERE r.nombre = 'ALMACENISTA'
        AND p.nombre IN ('productos.consultar', 'productos.gestionar', 'inventario.ajustar', 'incidencias.reportar');
*/
return new class extends Migration
{
    private const PERMISOS = ['productos.consultar', 'productos.gestionar', 'inventario.ajustar', 'incidencias.reportar'];

    public function up(): void
    {
        $idAlmacenista = DB::table('roles')->where('nombre', 'ALMACENISTA')->value('idRol');
        if (!$idAlmacenista) {
            return;
        }

        DB::table('rolPermisos')->insertOrIgnore(
            DB::table('permisos')->whereIn('nombre', self::PERMISOS)->pluck('idPermiso')
                ->map(fn ($idPermiso) => ['fk_idRol' => $idAlmacenista, 'fk_idPermiso' => $idPermiso])->all()
        );
    }

    public function down(): void
    {
        $idAlmacenista = DB::table('roles')->where('nombre', 'ALMACENISTA')->value('idRol');
        DB::table('rolPermisos')->where('fk_idRol', $idAlmacenista)
            ->whereIn('fk_idPermiso', DB::table('permisos')->whereIn('nombre', self::PERMISOS)->select('idPermiso'))
            ->delete();
    }
};
