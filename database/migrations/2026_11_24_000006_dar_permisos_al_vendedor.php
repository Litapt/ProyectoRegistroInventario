<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
    Da sus permisos al rol VENDEDOR (tabla rolPermisos): arma pedidos y cotizaciones,
    registra clientes y consulta productos. NO cobra (eso lo hace el cajero).
    Sólo AGREGA renglones; no borra ni cambia nada.

    Lo mismo en SQL (Workbench), si prefieres:

      INSERT IGNORE INTO rolPermisos (fk_idRol, fk_idPermiso)
      SELECT r.idRol, p.idPermiso FROM roles r CROSS JOIN permisos p
      WHERE r.nombre = 'VENDEDOR' AND p.nombre IN ('pedidos.gestionar', 'clientes.gestionar', 'productos.consultar');
*/
return new class extends Migration
{
    private const PERMISOS = ['pedidos.gestionar', 'clientes.gestionar', 'productos.consultar'];

    public function up(): void
    {
        $idVendedor = DB::table('roles')->where('nombre', 'VENDEDOR')->value('idRol');
        if (!$idVendedor) {
            return;
        }

        DB::table('rolPermisos')->insertOrIgnore(
            DB::table('permisos')->whereIn('nombre', self::PERMISOS)->pluck('idPermiso')
                ->map(fn ($idPermiso) => ['fk_idRol' => $idVendedor, 'fk_idPermiso' => $idPermiso])->all()
        );
    }

    public function down(): void
    {
        $idVendedor = DB::table('roles')->where('nombre', 'VENDEDOR')->value('idRol');
        DB::table('rolPermisos')->where('fk_idRol', $idVendedor)
            ->whereIn('fk_idPermiso', DB::table('permisos')->whereIn('nombre', self::PERMISOS)->select('idPermiso'))
            ->delete();
    }
};
