<?php

/*
    Pruebas automáticas del CAJERO · Ventas:
    abonos, devoluciones y cancelaciones con autorización. Sus ventas salen de cobrar pedidos
    (ya no vende directo ni cotiza: cambios del sistema, parte cinco).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Cliente;
use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'caja@prueba.mx']);
    Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'gerente@prueba.mx']);
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
    $this->balatas = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 10]);
    $this->cliente = Cliente::factory()->create(['nombres' => 'Taller Rivera']);
    $this->actingAs($this->cajero);
    $this->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->autoriza = ['correo_autoriza' => 'gerente@prueba.mx', 'contrasena_autoriza' => 'password'];
});

function ventaDeCaja($test, array $cambios = []): Venta
{
    cobrarEnCaja($test, [$test->balatas->idProducto => 2], array_merge([   // 2320.00
        'metodoPago' => $test->efectivo, 'recibido' => '2320',
    ], $cambios))->assertSessionHasNoErrors();

    return Venta::latest('idVenta')->first();
}

// ---------- Ventas ----------

test('el cajero ve sus ventas con ticket y cancelar; ya no hace devoluciones', function () {
    $venta = ventaDeCaja($this);
    $this->get(route('cajero.pedidos.index'));   // se "come" el aviso verde

    $this->get(route('cajero.ventas.consultar'))
        ->assertOk()->assertSee($venta->folio)
        ->assertSee(route('cajero.ventas.ticket', $venta), false)
        ->assertDontSee('data-bs-target="#modalDevolucion"', false)   // sólo termina las del vendedor
        ->assertSee(route('cajero.ventas.cancelar', $venta), false)
        ->assertDontSee(url('/administrador') . '/', false);
});

test('un abono necesita autorización', function () {
    $venta = ventaDeCaja($this, ['cliente' => $this->cliente->idCliente, 'condicion' => 'CREDITO', 'pagoInicial' => '348', 'recibido' => '348'] + $this->autoriza);
    expect($venta->saldo())->toBe(1972.0);   // 2320 − 348 (el 15 %)

    $this->get(route('cajero.ventas.consultar', ['saldo' => 1]))->assertSee(route('cajero.ventas.abono', $venta), false)->assertSee('abonoCorreo', false);

    $this->post(route('cajero.ventas.abono', $venta), ['monto' => '500', 'metodoPago' => $this->efectivo])
        ->assertSessionHasErrors('abono')->assertSessionHas('modalAbono', $venta->idVenta);
    expect($venta->refresh()->saldo())->toBe(1972.0);

    $this->post(route('cajero.ventas.abono', $venta), ['monto' => '500', 'metodoPago' => $this->efectivo] + $this->autoriza)
        ->assertSessionHasNoErrors();
    expect($venta->refresh()->saldo())->toBe(1472.0);
});

test('el cajero no hace devoluciones directas; la cancelación necesita autorización', function () {
    $venta = ventaDeCaja($this);
    expect(\Illuminate\Support\Facades\Route::has('cajero.ventas.devolucion'))->toBeFalse();
    $this->post('/cajero/ventas/' . $venta->idVenta . '/devolucion', [
        'producto' => $this->balatas->idProducto, 'cantidad' => 1, 'motivo' => Motivo::de(Motivo::DEVOLUCION)->value('idMotivo'),
    ] + $this->autoriza)->assertNotFound();
    expect(Solicitud::count())->toBe(0)->and($this->balatas->refresh()->existencia)->toBe(8);

    $otra = ventaDeCaja($this);
    $cancelar = ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')];
    $this->patch(route('cajero.ventas.cancelar', $otra), $cancelar);
    expect($otra->refresh()->estaCancelada())->toBeFalse();
    $this->patch(route('cajero.ventas.cancelar', $otra), $cancelar + $this->autoriza);
    expect($otra->refresh()->estaCancelada())->toBeTrue()->and($this->balatas->refresh()->existencia)->toBe(8);
});

// ---------- Cada cajero sólo ve lo suyo ----------

test('cada cajero sólo ve y toca sus ventas y pedidos cobrados; el gerente ve todo', function () {
    // Lo de Carla (la cajera de las pruebas)
    $mia = ventaDeCaja($this);

    // Lo de otro cajero
    $otro = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    $this->actingAs($otro);
    $this->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $ajena = ventaDeCaja($this);
    $pedido = entregadoACaja(\App\Support\RegistroVenta::guardarPedido(['cliente' => null, 'pedidos' => [$this->balatas->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null], $otro));
    $this->post(route('cajero.pedidos.pagar', $pedido), ['metodoPago' => $this->efectivo, 'recibido' => '1160', 'totalEsperado' => '1160.00']);
    $pendiente = entregadoACaja(\App\Support\RegistroVenta::guardarPedido(['cliente' => null, 'pedidos' => [$this->balatas->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null], $otro));

    // De vuelta con Carla
    $this->actingAs($this->cajero);
    $this->get(route('cajero.pedidos.index'));
    $this->get(route('cajero.ventas.consultar'))->assertSee($mia->folio)->assertDontSee($ajena->folio);
    $this->get(route('cajero.pedidos.index', ['ver' => 'cobrados']))->assertDontSee($pedido->folio)->assertSee('Cobrados (0)');
    $this->get(route('cajero.pedidos.index'))->assertSee($pendiente->folio);   // los pendientes los ve cualquier cajero

    // La dirección de algo ajeno: "no existe"
    $this->get(route('cajero.ventas.ticket', $ajena))->assertNotFound();
    $this->post(route('cajero.ventas.abono', $ajena), ['monto' => '1', 'metodoPago' => $this->efectivo] + $this->autoriza)->assertNotFound();
    $this->patch(route('cajero.ventas.cancelar', $ajena), ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')] + $this->autoriza)->assertNotFound();
    expect($ajena->refresh()->estaCancelada())->toBeFalse();

    // El gerente ve todo
    $this->actingAs(Trabajador::where('correoElectronico', 'gerente@prueba.mx')->first());
    $this->get(route('gerente.ventas.consultar'))->assertSee($mia->folio)->assertSee($ajena->folio);
});
