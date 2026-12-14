<?php

/*
    Pruebas automáticas del VENDEDOR: arma pedidos y los manda a caja (no cobra),
    descuentos con autorización, cotizaciones, y sólo ve lo suyo.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Cliente;
use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Víctor']);
    $this->cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'gerente@prueba.mx']);
    $this->balatas = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 10]);
    $this->cliente = Cliente::factory()->create(['nombres' => 'Taller Rivera']);
    $this->autoriza = ['correo_autoriza' => 'gerente@prueba.mx', 'contrasena_autoriza' => 'password'];
    $this->actingAs($this->vendedor);
});

function mandarACaja($test, array $cambios = []): \Illuminate\Testing\TestResponse
{
    return $test->post(route('vendedor.pedidos.store'), array_merge([
        'cliente' => $test->cliente->idCliente,
        'productos' => [['id' => $test->balatas->idProducto, 'cantidad' => 2]],   // 2320.00
    ], $cambios));
}

test('el menú principal saluda y muestra sus pedidos', function () {
    $this->get(route('vendedor.inicio'))->assertOk()->assertSee('Bienvenido, Víctor')->assertSee('Registrar nuevo pedido')
        ->assertSee('Todavía no has registrado pedidos.')->assertSee('Consultar productos');
});

test('manda un pedido al almacén sin tocar el inventario; el almacenista lo entrega y el cajero lo cobra', function () {
    mandarACaja($this)->assertSessionHasNoErrors()->assertRedirect(route('vendedor.inicio'))
        ->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'mandado al almacén'));

    $pedido = Pedido::where('tipoPedido', Pedido::PEDIDO)->first();
    expect($pedido->fk_idTrabajador)->toBe($this->vendedor->idTrabajador)
        ->and((float) $pedido->total)->toBe(2320.0)
        ->and($this->balatas->refresh()->existencia)->toBe(10);

    $this->get(route('vendedor.inicio'))->assertSee($pedido->folio)->assertSee('En almacén')->assertSee(route('vendedor.pedidos.edit', $pedido), false);

    // Mientras está en almacén, la caja lo ve pero todavía no lo cobra
    $this->actingAs($this->cajero);
    $this->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->get(route('cajero.pedidos.index'))->assertDontSee($pedido->folio)->assertSee('En almacén (1)');
    $this->get(route('cajero.pedidos.index', ['ver' => 'almacen']))->assertSee($pedido->folio)->assertDontSee(route('cajero.pedidos.cobrar', $pedido));
    $this->get(route('cajero.pedidos.cobrar', $pedido))->assertRedirect()->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'todavía está en almacén'));

    // El almacenista junta las piezas y lo entrega a caja
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create(['nombres' => 'Alma', 'apellidoPaterno' => 'Ruiz', 'apellidoMaterno' => null]));
    $this->patch(route('almacenista.pedidos.surtir', $pedido))->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');

    // El vendedor ya no lo edita: está en caja
    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.inicio'))->assertSee('En caja · por cobrar');
    $this->get(route('vendedor.pedidos.edit', $pedido))->assertRedirect(route('vendedor.inicio'));

    // El cajero lo cobra
    $this->actingAs($this->cajero);
    $this->get(route('cajero.pedidos.index'))->assertSee($pedido->folio)->assertSee('Víctor')
        ->assertSee('Surtió Alma Ruiz');   // la caja ve que sí pasó por el almacén
    $this->post(route('cajero.pedidos.pagar', $pedido), [
        'metodoPago' => MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago'), 'recibido' => '2320', 'totalEsperado' => '2320.00',
    ])->assertSessionHasNoErrors();

    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.inicio'))->assertSee('Cobrado')->assertSee(Venta::first()->folio);
    $this->get(route('vendedor.pedidos.edit', $pedido))->assertRedirect(route('vendedor.inicio'));   // ya no se edita
});

test('el vendedor no cobra: no entra a la caja ni al administrador', function () {
    $this->get(route('cajero.inicio'))->assertRedirect();
    $this->get(route('administrador.ventas.index'))->assertRedirect();
    expect(\Illuminate\Support\Facades\Route::has('vendedor.ventas.store'))->toBeFalse();
});

test('el descuento necesita autorización, y en caja ya no se vuelve a pedir', function () {
    mandarACaja($this, ['descuento' => 10])->assertSessionHasErrors('autorizacion');
    expect(Pedido::count())->toBe(0);

    mandarACaja($this, ['descuento' => 10] + $this->autoriza)->assertSessionHasNoErrors();
    $pedido = entregadoACaja(Pedido::first());
    expect((float) $pedido->total)->toBe(2088.0)->and($pedido->descuentoAutorizado())->toBeTrue();

    // El cajero lo cobra sin volver a pedir autorización
    $this->actingAs($this->cajero);
    $this->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->get(route('cajero.pedidos.cobrar', $pedido))->assertDontSee('Este pedido tiene descuento');
    $this->post(route('cajero.pedidos.pagar', $pedido), [
        'metodoPago' => MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago'), 'recibido' => '2088', 'totalEsperado' => '2088.00',
    ])->assertSessionHasNoErrors();
    expect($pedido->refresh()->estadoPedido)->toBe(Pedido::CONVERTIDA);
});

test('editar: el mismo descuento ya autorizado no se vuelve a pedir; uno nuevo sí', function () {
    mandarACaja($this, ['descuento' => 10] + $this->autoriza);
    $pedido = Pedido::first();
    $editar = fn (array $cambios) => $this->put(route('vendedor.pedidos.update', $pedido), array_merge([
        'cliente' => $this->cliente->idCliente, 'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 3]], 'descuento' => 10,
    ], $cambios));

    $this->get(route('vendedor.pedidos.edit', $pedido))->assertOk()->assertSee('Editar pedido ' . $pedido->folio);
    $editar([])->assertSessionHasNoErrors();
    expect((float) $pedido->refresh()->total)->toBe(3132.0)->and($pedido->descuentoAutorizado())->toBeTrue();

    $editar(['descuento' => 20])->assertSessionHasErrors('autorizacion');
    $editar(['descuento' => 20] + $this->autoriza)->assertSessionHasNoErrors();
    expect($pedido->refresh()->descuentoAutorizado())->toBeTrue();
});

test('cancela sus pedidos pendientes con motivo', function () {
    mandarACaja($this);
    $pedido = Pedido::first();
    $this->patch(route('vendedor.pedidos.cancelar', $pedido), [])->assertSessionHasErrors('cancelar');
    $this->patch(route('vendedor.pedidos.cancelar', $pedido), ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')])
        ->assertSessionHasNoErrors();
    expect($pedido->refresh()->estadoPedido)->toBe(Pedido::CANCELADO);
});

test('cotizaciones: sin permiso, con descuento con autorización, y "Hacer pedido"', function () {
    $this->post(route('vendedor.ventas.cotizacion.store'), [
        'cliente' => $this->cliente->idCliente, 'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 1]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('vendedor.ventas.cotizar'));
    $cotizacion = Pedido::where('tipoPedido', Pedido::COTIZACION)->first();

    // Más que su límite (5 % si no se cambió): pide autorización
    $this->post(route('vendedor.ventas.cotizacion.store'), ['productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 1]], 'descuento' => 8])
        ->assertSessionHasErrors('autorizacion');

    $this->get(route('vendedor.ventas.cotizaciones'))->assertSee($cotizacion->folio)
        ->assertSee(route('vendedor.pedidos.create', ['cotizacion' => $cotizacion->idPedido]), false);
    $this->get(route('vendedor.ventas.cotizacion', $cotizacion))->assertOk();

    $this->get(route('vendedor.pedidos.create', ['cotizacion' => $cotizacion->idPedido]))
        ->assertSee('Pedido con la cotización ' . $cotizacion->folio)->assertSee('FR-BOS-001');
    mandarACaja($this, ['productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 1]], 'cotizacion' => $cotizacion->idPedido])->assertSessionHasNoErrors();

    $pedido = Pedido::where('tipoPedido', Pedido::PEDIDO)->first();
    expect($cotizacion->refresh()->estadoPedido)->toBe(Pedido::CONVERTIDA)
        ->and($cotizacion->observaciones)->toBe('Se hizo el pedido ' . $pedido->folio);
});

test('cada vendedor sólo ve y toca lo suyo', function () {
    mandarACaja($this);
    $mio = Pedido::first();

    $this->get(route('vendedor.inicio'));   // se "come" el aviso verde

    $otro = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create();
    $this->actingAs($otro);
    $this->get(route('vendedor.inicio'))->assertDontSee($mio->folio);
    $this->get(route('vendedor.pedidos.edit', $mio))->assertNotFound();
    $this->patch(route('vendedor.pedidos.cancelar', $mio), ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')])->assertNotFound();
    expect($mio->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE);
});
