<?php

/*
    Pruebas automáticas de la parte 30 (cambios del sistema, parte cinco):
    · el total de ventas, pedidos y cotizaciones va en pesos completos
      (menos de 50 centavos se quitan; 50 o más suben al siguiente peso), sin renglón de "redondeo";
    · el cajero cobra pedidos con ese total.
    (Lo del cajero sin venta directa ni cotizaciones está en CajeroTest y CotizarTest.)
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\MetodoPago;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Venta;
use App\Support\CalculoVenta;
use App\Support\RegistroVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    // 10.30 + IVA = 11.948 → 11.95 → total $12   ·   100.40 + IVA = 116.464 → 116.46 → total $116
    $this->sube = Producto::factory()->create(['codigoInterno' => 'TO-RED-001', 'precioVentaActual' => 10.30, 'existencia' => 50]);
    $this->baja = Producto::factory()->create(['codigoInterno' => 'TO-RED-002', 'precioVentaActual' => 100.40, 'existencia' => 50]);
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create();
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
});

test('redondear a pesos: 49 centavos o menos baja, 50 o más sube', function () {
    expect(CalculoVenta::redondearAPesos(45049))->toBe(45000)
        ->and(CalculoVenta::redondearAPesos(44950))->toBe(45000)
        ->and(CalculoVenta::redondearAPesos(44949))->toBe(44900)
        ->and(CalculoVenta::redondearAPesos(45000))->toBe(45000)
        ->and(CalculoVenta::redondearAPesos(0))->toBe(0);
});

test('el total sale redondeado y lo demás conserva sus centavos', function () {
    $sube = CalculoVenta::calcular([['producto' => $this->sube, 'cantidad' => 1]], 0);
    expect($sube['subtotal'])->toBe(10.3)->and($sube['iva'])->toBe(1.65)->and($sube['total'])->toBe(12.0);

    $baja = CalculoVenta::calcular([['producto' => $this->baja, 'cantidad' => 1]], 0);
    expect($baja['subtotal'])->toBe(100.4)->and($baja['iva'])->toBe(16.06)->and($baja['total'])->toBe(116.0);
});

test('pedidos y cotizaciones se guardan con el total redondeado', function () {
    $pedido = RegistroVenta::guardarPedido([
        'cliente' => null, 'pedidos' => [$this->sube->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null,
    ], $this->vendedor);
    expect((float) $pedido->total)->toBe(12.0);

    $this->actingAs($this->vendedor)->post(route('vendedor.ventas.cotizacion.store'), [
        'productos' => [['id' => $this->baja->idProducto, 'cantidad' => 1]],
    ])->assertSessionHasNoErrors();
    expect((float) Pedido::where('tipoPedido', Pedido::COTIZACION)->first()->total)->toBe(116.0);
});

test('el cajero cobra el pedido por el total redondeado, sin renglón de redondeo', function () {
    $cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    $this->actingAs($cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $pedido = entregadoACaja(RegistroVenta::guardarPedido([
        'cliente' => null, 'pedidos' => [$this->sube->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null,
    ], $this->vendedor));

    $this->get(route('cajero.pedidos.cobrar', $pedido))->assertOk()
        ->assertSee('$12.00')->assertDontSee('Redondeo');

    $this->post(route('cajero.pedidos.pagar', $pedido), ['metodoPago' => $this->efectivo, 'recibido' => '20', 'totalEsperado' => '12.00'])
        ->assertSessionHasNoErrors()->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'Cambio: $8.00'));

    $venta = Venta::first();
    expect((float) $venta->total)->toBe(12.0)->and((float) $venta->pagos()->first()->monto)->toBe(12.0);
    $this->get(route('cajero.ventas.ticket', $venta))->assertSee('$12.00')->assertDontSee('Redondeo');
});
