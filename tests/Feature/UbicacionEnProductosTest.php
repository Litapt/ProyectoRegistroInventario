<?php

/*
    Pruebas automáticas de la parte 23:
    · La lista de productos del administrador y del gerente muestra dónde se guarda cada producto
      (Ubicación, Anaquel y Rack), igual que el inventario del almacenista.
    · Los formularios cargan la revisión al escribir (teléfono, código, anaquel, rack y números).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Ubicacion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('la lista de productos del administrador muestra ubicación, anaquel y rack', function () {
    $lugar = Ubicacion::desdePartes('Zona B', 'A-07', 'R-03');
    Producto::factory()->create(['nombre' => 'Balatas con lugar', 'fk_idUbicacion' => $lugar->idUbicacion]);

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->get(route('administrador.productos.index'))->assertOk()
        ->assertSeeInOrder(['<th>Precio</th>', '<th>Ubicación</th>', '<th>Anaquel</th>', '<th>Rack</th>'], false)
        ->assertSeeInOrder(['Balatas con lugar', 'Zona B', 'A-07', 'R-03']);
});

test('el gerente también ve dónde se guarda cada producto', function () {
    $lugar = Ubicacion::desdePartes('Zona C', 'B-02', 'R-01');
    Producto::factory()->create(['nombre' => 'Filtro con lugar', 'fk_idUbicacion' => $lugar->idUbicacion]);

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create())
        ->get(route('gerente.productos.index'))->assertOk()
        ->assertSee('<th>Ubicación</th>', false)
        ->assertSeeInOrder(['Filtro con lugar', 'Zona C', 'B-02', 'R-01']);
});

test('si la ubicación se escribió de corrido, va completa en la columna Ubicación', function () {
    $lugar = Ubicacion::desdeTexto('A-01-03');
    Producto::factory()->create(['nombre' => 'Bujía de corrido', 'fk_idUbicacion' => $lugar->idUbicacion]);

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->get(route('administrador.productos.index'))->assertOk()
        ->assertSeeInOrder(['Bujía de corrido', 'A-01-03']);
});

test('los formularios cargan los filtros de escritura', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->get(route('administrador.productos.index'))->assertOk()
        ->assertSee('javascript/filtrosEscritura.js', false)
        ->assertSee('id="productoCodigo" name="codigo"', false)
        ->assertSee('data-permitir="A-Z0-9-"', false)
        ->assertSee('id="formProducto" data-validar', false);
});
