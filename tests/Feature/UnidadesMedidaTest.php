<?php

/*
    Pruebas automáticas de las UNIDADES DE MEDIDA (pieza, juego, litro...): en el catálogo, al
    registrar y editar productos y en las listas de inventario.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\UnidadMedida;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->juego = UnidadMedida::firstWhere('nombre', 'Juego');
    $this->pieza = UnidadMedida::pieza();
    $this->base = [
        'categoria' => Categoria::firstWhere('nombre', 'Frenos')->idCategoria, 'marca' => Marca::firstWhere('nombre', 'Bosch')->idMarca,
        'precioCompra' => '100', 'precioVenta' => '150', 'stockInicial' => '4',
    ];
});

test('el administrador registra un producto por juego; sin elegir queda en pieza', function () {
    $this->actingAs(Trabajador::factory()->administrador()->create());

    $this->get(route('administrador.productos.index'))->assertSee('Unidad de medida')->assertSee('Juego (jgo)');

    $this->post(route('administrador.productos.store'), $this->base + ['codigo' => 'BAL-JGO', 'nombre' => 'Balatas', 'unidad' => $this->juego->idUnidadMedida])->assertSessionHasNoErrors();
    $this->post(route('administrador.productos.store'), $this->base + ['codigo' => 'BUJ-PZA', 'nombre' => 'Bujía'])->assertSessionHasNoErrors();

    expect(Producto::firstWhere('codigoInterno', 'BAL-JGO')->fk_idUnidadMedida)->toBe($this->juego->idUnidadMedida)
        ->and(Producto::firstWhere('codigoInterno', 'BUJ-PZA')->fk_idUnidadMedida)->toBe($this->pieza->idUnidadMedida);
    $this->get(route('administrador.productos.index'))->assertSee('4 jgo')->assertSee('4 pza');
});

test('una unidad desactivada ya no se puede elegir', function () {
    $this->actingAs(Trabajador::factory()->administrador()->create());
    $this->juego->forceFill(['activo' => false])->save();

    $this->post(route('administrador.productos.store'), $this->base + ['codigo' => 'X-1', 'nombre' => 'X', 'unidad' => $this->juego->idUnidadMedida])
        ->assertSessionHasErrors('unidad');
});

test('el almacenista la elige al registrar, la ve en el inventario y su cambio sale en la solicitud', function () {
    $almacenista = Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create();
    $this->actingAs($almacenista);

    $this->get(route('almacenista.productos.create'))->assertSee('Unidad de medida');
    $this->post(route('almacenista.productos.store'), $this->base + ['codigo' => 'BAL-1', 'nombre' => 'Balatas', 'unidad' => $this->juego->idUnidadMedida])->assertSessionHasNoErrors();
    $producto = Producto::firstWhere('codigoInterno', 'BAL-1');
    $this->get(route('almacenista.inicio'))->assertSee('jgo');

    // Edición guardada como solicitud: el cambio de unidad aparece
    $this->put(route('almacenista.productos.update', $producto), [
        'codigo' => 'BAL-1', 'nombre' => 'Balatas', 'categoria' => $this->base['categoria'], 'marca' => $this->base['marca'],
        'precioCompra' => '100', 'precioVenta' => '150', 'unidad' => $this->pieza->idUnidadMedida,
        'motivo' => 'Se venden sueltas', 'accion' => 'solicitud',
    ])->assertSessionHasNoErrors();
    expect(collect(Solicitud::first()->cambiosProducto())->firstWhere('campo', 'Unidad de medida'))
        ->toBe(['campo' => 'Unidad de medida', 'antes' => 'Juego', 'despues' => 'Pieza']);
});

test('catálogo: agregar una unidad con su abreviatura y no dejar ninguna activa', function () {
    $this->actingAs(Trabajador::factory()->administrador()->create());

    $this->get(route('administrador.configuracion.catalogos', ['ver' => 'unidades']))->assertOk()
        ->assertSee('Unidades de medida (8)')->assertSee('Agregar unidad de medida')->assertSee('jgo');

    $this->post(route('administrador.configuracion.catalogos.store', 'unidades'), ['nombre' => 'Rollo'])->assertSessionHasErrorsIn('catalogo', 'abreviatura');
    $this->post(route('administrador.configuracion.catalogos.store', 'unidades'), ['nombre' => 'Rollo', 'abreviatura' => ' rollo '])->assertSessionHasNoErrors();
    $rollo = UnidadMedida::firstWhere('nombre', 'Rollo');
    expect($rollo->abreviatura)->toBe('rollo');

    $this->put(route('administrador.configuracion.catalogos.update', ['unidades', $rollo->idUnidadMedida]), ['nombre' => 'Rollo', 'abreviatura' => 'rll'])->assertSessionHasNoErrors();
    expect($rollo->refresh()->abreviatura)->toBe('rll');

    UnidadMedida::where('idUnidadMedida', '!=', $rollo->idUnidadMedida)->update(['activo' => false]);
    $this->patch(route('administrador.configuracion.catalogos.estado', ['unidades', $rollo->idUnidadMedida]))->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning');
    expect($rollo->refresh()->activo)->toBeTrue();
});

test('la unidad sale al buscar el producto, en el ticket y en el detalle del pedido', function () {
    $admin = Trabajador::factory()->administrador()->create();
    $this->actingAs($admin);
    $balatas = Producto::factory()->create(['codigoInterno' => 'BAL-JGO', 'nombre' => 'Balatas delanteras', 'existencia' => 5,
        'precioVentaActual' => 900, 'fk_idUnidadMedida' => $this->juego->idUnidadMedida]);

    $r = $this->getJson(route('administrador.ventas.buscarProductos', ['q' => 'BAL-JGO']))->json();
    expect($r[0]['unidad'])->toBe('jgo');

    // Pedido: el detalle dice "2 jgo"
    $pedido = \App\Support\RegistroVenta::guardarPedido(['cliente' => null, 'pedidos' => [$balatas->idProducto => 2], 'descuento' => 0, 'totalEsperado' => null], $admin);
    expect($pedido->load('detalles.producto.unidad')->datosParaDetalle()['productos'][0]['cantidad'])->toBe('2 jgo');

    // Venta: el ticket dice "2 jgo"
    $this->post(route('administrador.ventas.store'), [
        'productos' => [['id' => $balatas->idProducto, 'cantidad' => 2]],
        'metodoPago' => \App\Models\MetodoPago::where('activo', true)->value('idMetodoPago'),
    ])->assertSessionHasNoErrors();
    $venta = \App\Models\Venta::latest('idVenta')->first();
    $this->get(route('administrador.ventas.ticket', $venta))->assertOk()->assertSee('2 jgo');
});
