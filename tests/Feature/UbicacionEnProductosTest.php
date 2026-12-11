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

// ---------- Parte 24: la ventana del administrador pide zona, anaquel y rack por separado ----------

test('la ventana del administrador tiene zona, anaquel y rack', function () {
    Ubicacion::desdePartes('Zona D', 'D-01', 'R-01');

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->get(route('administrador.productos.index'))->assertOk()
        ->assertSee('name="zona"', false)
        ->assertSee('name="anaquel"', false)
        ->assertSee('name="rack"', false)
        ->assertSee('<option value="Zona D">', false) // sugiere las zonas que ya existen
        ->assertDontSee('name="ubicacion"', false);
});

test('el administrador guarda la ubicación en partes y no borra la descripción del almacenista', function () {
    $producto = Producto::factory()->create(['codigoInterno' => 'DES-001', 'descripcion' => 'Juego delantero']);

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->put(route('administrador.productos.update', $producto), [
            'codigo' => 'DES-001', 'nombre' => $producto->nombre,
            'categoria' => $producto->fk_idCategoria, 'marca' => $producto->fk_idMarca,
            'precioCompra' => '100', 'precioVenta' => '150',
            'zona' => 'D-01', 'anaquel' => '01', 'rack' => '01',
        ])->assertSessionHasNoErrors();

    $producto->refresh()->load('ubicacion');
    expect($producto->descripcion)->toBe('Juego delantero')
        ->and($producto->ubicacion->pasillo)->toBe('D-01')
        ->and($producto->ubicacion->anaquel)->toBe('01')
        ->and($producto->ubicacion->rack)->toBe('01');
});

test('al editar un producto con la ubicación de corrido, va toda en la zona', function () {
    $producto = Producto::factory()->create(['fk_idUbicacion' => Ubicacion::desdeTexto('D-01-01-01')->idUbicacion]);

    expect($producto->load('ubicacion')->datosParaEditar())
        ->toMatchArray(['zona' => 'D-01-01-01', 'anaquel' => '', 'rack' => '']);
});
