<?php

/*
    Pruebas automáticas de la pestaña "Pedidos" de Ventas (administrador y gerente):
    ven los pedidos de todos los vendedores, los cobran desde Registrar venta o los cancelan.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Trabajador::factory()->administrador()->create();
    $this->gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create();
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Víctor']);
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
    $this->balatas = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'precioVentaActual' => 1000, 'existencia' => 10]);

    $this->actingAs($this->vendedor);
    $this->post(route('vendedor.pedidos.store'), ['productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 2]]]);   // 2320.00
    $this->pedido = entregadoACaja(Pedido::where('tipoPedido', Pedido::PEDIDO)->first());
});

test('el administrador ve los pedidos de los vendedores en su pestaña, con cuántos hay', function () {
    $this->actingAs($this->admin);
    $this->get(route('administrador.ventas.pedidos'))
        ->assertOk()->assertSee($this->pedido->folio)->assertSee('Víctor')->assertSee('Pendientes de cobrar (1)')
        ->assertSee('<span class="contador-pestana">1</span>', false)
        ->assertSee(route('administrador.ventas.index', ['pedido' => $this->pedido->idPedido]), false);
});

test('el administrador cobra el pedido desde Registrar venta', function () {
    $this->actingAs($this->admin);
    $this->get(route('administrador.ventas.index', ['pedido' => $this->pedido->idPedido]))
        ->assertSee('Cobrando el pedido ' . $this->pedido->folio)->assertSee('FR-BOS-001')
        ->assertSee('name="pedido" value="' . $this->pedido->idPedido . '"', false);

    $this->post(route('administrador.ventas.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 2]],
        'metodoPago' => $this->efectivo, 'totalEsperado' => '2320.00', 'pedido' => $this->pedido->idPedido,
    ])->assertSessionHasNoErrors()->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'quedó cobrado'));

    $venta = Venta::first();
    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::CONVERTIDA)
        ->and($this->pedido->fk_idVenta)->toBe($venta->idVenta)
        ->and($this->balatas->refresh()->existencia)->toBe(8);

    // Ya no se puede cobrar otra vez (ni aquí ni en caja)
    $this->post(route('administrador.ventas.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 2]],
        'metodoPago' => $this->efectivo, 'totalEsperado' => '2320.00', 'pedido' => $this->pedido->idPedido,
    ])->assertSessionHasErrors('pedido');
    expect(Venta::count())->toBe(1);

    // El vendedor lo ve cobrado
    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.inicio'))->assertSee('Cobrado')->assertSee($venta->folio);
});

test('el gerente también; y cancela sin autorización, sólo con motivo', function () {
    $this->actingAs($this->gerente);
    $this->get(route('gerente.ventas.pedidos'))->assertOk()->assertSee($this->pedido->folio);

    $this->patch(route('gerente.ventas.pedidos.cancelar', $this->pedido), [])->assertSessionHasErrors('cancelar');
    $this->patch(route('gerente.ventas.pedidos.cancelar', $this->pedido), ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')])
        ->assertSessionHasNoErrors();
    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::CANCELADO);

    $this->get(route('gerente.ventas.pedidos', ['ver' => 'cancelados']))->assertSee($this->pedido->folio);
});
