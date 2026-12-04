<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
    UNIDADES DE MEDIDA: en qué se cuenta cada producto (pieza, juego, par, litro...).
    Las cantidades siguen siendo números enteros: "3 juegos", "2 litros" (un envase de 1 L = 1).

    Cambios en la base de datos:
      1. Tabla nueva "unidadesMedida" con las unidades más comunes de una refaccionaria.
      2. Columna nueva "fk_idUnidadMedida" en "productos" (con su llave foránea).
      3. Todos los productos que ya existen quedan en "Pieza". No se cambia nada más.

    Lo mismo en SQL (Workbench), si prefieres hacerlo a mano:

      CREATE TABLE unidadesMedida (
        idUnidadMedida INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(40) NOT NULL UNIQUE,
        abreviatura VARCHAR(10) NOT NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1
      );
      INSERT INTO unidadesMedida (nombre, abreviatura) VALUES
        ('Pieza','pza'), ('Juego','jgo'), ('Par','par'), ('Kit','kit'),
        ('Litro','L'), ('Galón','gal'), ('Metro','m'), ('Caja','caja');
      ALTER TABLE productos ADD COLUMN fk_idUnidadMedida INT UNSIGNED NULL AFTER fk_idMarca,
        ADD CONSTRAINT productos_fk_idunidadmedida_foreign
        FOREIGN KEY (fk_idUnidadMedida) REFERENCES unidadesMedida (idUnidadMedida);
      UPDATE productos SET fk_idUnidadMedida = (SELECT idUnidadMedida FROM unidadesMedida WHERE nombre = 'Pieza');

    (Si lo haces en Workbench, después corre "php artisan migrate" igual: verá que ya existen
    y sólo anotará la migración.)
*/
return new class extends Migration
{
    private const UNIDADES = [
        ['Pieza', 'pza'], ['Juego', 'jgo'], ['Par', 'par'], ['Kit', 'kit'],
        ['Litro', 'L'], ['Galón', 'gal'], ['Metro', 'm'], ['Caja', 'caja'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('unidadesMedida')) {
            Schema::create('unidadesMedida', function (Blueprint $t) {
                $t->increments('idUnidadMedida');
                $t->string('nombre', 40)->unique();
                $t->string('abreviatura', 10);
                $t->boolean('activo')->default(true);
            });
        }

        foreach (self::UNIDADES as [$nombre, $abreviatura]) {
            DB::table('unidadesMedida')->insertOrIgnore(['nombre' => $nombre, 'abreviatura' => $abreviatura, 'activo' => true]);
        }

        if (!Schema::hasColumn('productos', 'fk_idUnidadMedida')) {
            Schema::table('productos', function (Blueprint $t) {
                $t->unsignedInteger('fk_idUnidadMedida')->nullable()->after('fk_idMarca');
                $t->foreign('fk_idUnidadMedida')->references('idUnidadMedida')->on('unidadesMedida');
            });
        }

        $pieza = DB::table('unidadesMedida')->where('nombre', 'Pieza')->value('idUnidadMedida');
        DB::table('productos')->whereNull('fk_idUnidadMedida')->update(['fk_idUnidadMedida' => $pieza]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('productos', 'fk_idUnidadMedida')) {
            Schema::table('productos', function (Blueprint $t) {
                $t->dropForeign(['fk_idUnidadMedida']);
                $t->dropColumn('fk_idUnidadMedida');
            });
        }
        Schema::dropIfExists('unidadesMedida');
    }
};
