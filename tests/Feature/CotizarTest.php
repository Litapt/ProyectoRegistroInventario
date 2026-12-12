<?php

/*
    Pruebas automáticas de la pantalla "Cotizar" (parte 25):
    · la tienen el administrador/gerente (pestaña en Ventas), el cajero y el vendedor (en su menú);
    · ahí no hay límite de existencias (data-modo="cotizar") y sólo están los botones de cotización;
    · las pantallas de venta y de pedido ya no tienen los botones de cotización;
    · se puede guardar una cotización con más piezas de las que hay, o de un producto agotado.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->agotado = Producto::factory()->create(['codigoInterno' => 'AGO-001', 'nombre' => 'Bomba agotada', 'existencia' => 0, 'precioVentaActual' => 500]);
    $this->poco = Producto::factory()->create(['codigoInterno' => 'POC-001', 'nombre' => 'Filtro con poco', 'existencia' => 2, 'precioVentaActual' => 100]);
});

function carritoDeMas($prueba): array
{
    return ['productos' => [
        ['id' => $prueba->agotado->idProducto, 'cantidad' => 3],
        ['id' => $prueba->poco->idProducto, 'cantidad' => 50],
    ]];
}

test('el administrador tiene la pestaña Cotizar, sin botones de venta', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create());

    $this->get(route('administrador.ventas.index'))->assertOk()
        ->assertSee(route('administrador.ventas.cotizar'), false)
        ->assertDontSee('Convertir a cotización')
        ->assertDontSee('Mostrar cotización');

    $this->get(route('administrador.ventas.cotizar'))->assertOk()
        ->assertSee('data-modo="cotizar"', false)
        ->assertSee('Mostrar cotización')
        ->assertSee('Convertir a cotización')
        ->assertDontSee('id="botonRegistrar"', false);
});

test('el administrador guarda una cotización con más piezas de las que hay y de un agotado', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create())
        ->post(route('administrador.ventas.cotizacion.store'), carritoDeMas($this))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('administrador.ventas.cotizar'));

    $cotizacion = Pedido::with('detalles')->where('tipoPedido', Pedido::COTIZACION)->first();
    expect($cotizacion->detalles)->toHaveCount(2)
        ->and($cotizacion->detalles->firstWhere('fk_idProducto', $this->poco->idProducto)->cantidad)->toBe(50)
        ->and($this->poco->refresh()->existencia)->toBe(2)       // no toca el inventario
        ->and($this->agotado->refresh()->existencia)->toBe(0);
});

test('el gerente también cotiza', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create())
        ->get(route('gerente.ventas.cotizar'))->assertOk()->assertSee('data-modo="cotizar"', false);
});

test('el vendedor tiene Cotizar en su menú y su pantalla de pedido ya no cotiza', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create());

    $this->get(route('vendedor.pedidos.create'))->assertOk()
        ->assertSee(route('vendedor.ventas.cotizar'), false)
        ->assertDontSee('Convertir a cotización');

    $this->get(route('vendedor.ventas.cotizar'))->assertOk()
        ->assertSee('data-modo="cotizar"', false)
        ->assertSee('Convertir a cotización');

    $this->post(route('vendedor.ventas.cotizacion.store'), carritoDeMas($this))
        ->assertSessionHasNoErrors()->assertRedirect(route('vendedor.ventas.cotizar'));
});

test('el cajero tiene Cotizar en su menú y su venta ya no cotiza', function () {
    $cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    $this->actingAs($cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]); // abre su turno de caja

    $this->get(route('cajero.inicio'))->assertOk()
        ->assertSee(route('cajero.ventas.cotizar'), false)
        ->assertDontSee('Convertir a cotización');

    $this->get(route('cajero.ventas.cotizar'))->assertOk()
        ->assertSee('data-modo="cotizar"', false);

    $this->post(route('cajero.ventas.cotizacion.store'), carritoDeMas($this))
        ->assertSessionHasNoErrors()->assertRedirect(route('cajero.ventas.cotizar'));
});
