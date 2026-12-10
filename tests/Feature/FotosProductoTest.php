<?php

/*
    Pruebas automáticas de las fotos de los productos: la miniatura se ve en la lista del
    administrador y del almacenista, y los buscadores (consultar productos y el de ventas/pedidos)
    mandan la dirección de la foto para que JavaScript la pinte.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Producto;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->conFoto = Producto::factory()->create(['codigoInterno' => 'FR-FOT-001', 'nombre' => 'Balatas con foto', 'imagen' => 'foto-prueba.jpg', 'existencia' => 5]);
    $this->sinFoto = Producto::factory()->create(['codigoInterno' => 'FR-SIN-002', 'nombre' => 'Balatas sin foto', 'imagen' => null, 'existencia' => 5]);
    $this->urlFoto = asset('imagenes/productos/foto-prueba.jpg');
});

test('la lista de productos del administrador tiene la columna Imagen con la miniatura y la cajita "Sin foto"', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->get(route('administrador.productos.index'))->assertOk()
        ->assertSeeInOrder(['<th>Código</th>', '<th>Imagen</th>', '<th>Nombre</th>'], false)
        ->assertSee('data-foto-grande="' . $this->urlFoto . '"', false)
        ->assertSee('foto-vacia', false)
        ->assertSee('javascript/fotoProducto.js', false);
});

test('el inventario del almacenista tiene la columna Imagen', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create())
        ->get(route('almacenista.inicio'))->assertOk()
        ->assertSee('<th>Imagen</th>', false)
        ->assertSee('data-foto-grande="' . $this->urlFoto . '"', false);
});

test('"Consultar productos" manda la foto (o null si no tiene)', function () {
    $productos = collect($this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create())
        ->getJson(route('cajero.productos.consultar', ['buscar' => 'Balatas']))->assertOk()->json('productos'))
        ->keyBy('codigo');

    expect($productos['FR-FOT-001']['imagen'])->toBe($this->urlFoto)
        ->and($productos['FR-SIN-002']['imagen'])->toBeNull();
});

test('el buscador de ventas y pedidos manda la foto', function () {
    $productos = collect($this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->getJson(route('administrador.ventas.buscarProductos', ['q' => 'Balatas']))->assertOk()->json())
        ->keyBy('codigo');

    expect($productos['FR-FOT-001']['imagen'])->toBe($this->urlFoto)
        ->and($productos['FR-SIN-002']['imagen'])->toBeNull();
});
