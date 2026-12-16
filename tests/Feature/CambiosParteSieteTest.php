<?php

/*
    Pruebas automáticas de la parte 32 (cambios del sistema, parte siete):
    · la devolución que mandó el vendedor se imprime en UN solo comprobante con todos sus productos;
    · en «Solicitudes», la pestaña Devoluciones se consulta en todo momento;
    · Ventas → «Cortes de caja»: cajas abiertas y cortes hechos;
    · Permisos de descuento por tipo de usuario (Configuración → Ventas).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\TurnoCaja;
use App\Models\Trabajador;
use App\Models\Venta;
use App\Support\LimiteDescuento;
use App\Support\RegistroVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Trabajador::factory()->administrador()->create(['correoElectronico' => 'admin7@prueba.mx']);
    $this->gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'gerente7@prueba.mx']);
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create();
    $this->cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['nombres' => 'Carla']);
    $this->balatas = Producto::factory()->create(['nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 10]);
    $this->filtro = Producto::factory()->create(['nombre' => 'Filtro de aceite', 'precioVentaActual' => 100, 'existencia' => 10]);
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
    $this->tarjeta = MetodoPago::where('nombre', 'Tarjeta')->value('idMetodoPago');
    $this->porGerente = ['correo_autoriza' => 'gerente7@prueba.mx', 'contrasena_autoriza' => 'password'];
    $this->porAdmin = ['correo_autoriza' => 'admin7@prueba.mx', 'contrasena_autoriza' => 'password'];
});

/* El cajero abre turno y cobra con tarjeta un pedido del vendedor (1 balata + 2 filtros = 1392.00) */
function ventaParaDevolver($test): Venta
{
    $test->actingAs($test->cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $pedido = entregadoACaja(RegistroVenta::guardarPedido([
        'cliente' => null, 'pedidos' => [$test->balatas->idProducto => 1, $test->filtro->idProducto => 2], 'descuento' => 0, 'totalEsperado' => null,
    ], $test->vendedor));
    $test->post(route('cajero.pedidos.pagar', $pedido), ['metodoPago' => $test->tarjeta, 'totalEsperado' => '1392.00'])->assertSessionHasNoErrors();

    return Venta::first();
}

// ---------- 1 · Un solo comprobante ----------

test('la devolución de varios productos se imprime en un solo comprobante', function () {
    $venta = ventaParaDevolver($this);
    $motivo = Motivo::de(Motivo::DEVOLUCION)->value('idMotivo');
    $this->actingAs($this->vendedor)->post(route('vendedor.ventas.devolucion', $venta), ['productos' => [
        $this->balatas->idProducto => ['devolver' => '1', 'cantidad' => 1, 'motivo' => $motivo, 'regresaInventario' => '1'],
        $this->filtro->idProducto => ['devolver' => '1', 'cantidad' => 2, 'motivo' => $motivo, 'regresaInventario' => '1'],
    ]])->assertSessionHasNoErrors();
    [$una, $otra] = Solicitud::orderBy('idSolicitud')->get()->all();

    $this->actingAs($this->cajero)->post(route('cajero.devoluciones.registrar', $una), [
        'regresa' => [$una->idSolicitud => '1', $otra->idSolicitud => '1'],
    ] + $this->porGerente)->assertSessionHasNoErrors();

    // El aviso trae UN botón para imprimir (ya no uno por folio)
    $aviso = $this->get(route('cajero.devoluciones.index'))->assertOk()->getContent();
    expect(substr_count($aviso, 'Imprimir comprobante'))->toBe(1)
        ->and(str_contains($aviso, 'Comprobante ' . $una->folio))->toBeFalse();

    // El comprobante lleva los dos productos y el reembolso total
    $this->get(route('cajero.ventas.devolucion.comprobante', $una))->assertOk()
        ->assertSee('COMPROBANTE DE DEVOLUCIÓN')->assertSee($una->folio)->assertSee($otra->folio)
        ->assertSee('Balatas')->assertSee('Filtro de aceite')->assertSee('$1,392.00');
    // Desde cualquiera de los dos folios sale el mismo comprobante completo
    $this->get(route('cajero.ventas.devolucion.comprobante', $otra))->assertSee('Balatas')->assertSee('Filtro de aceite');

    // En «Las que resolví» hay un solo botón por devolución
    $resueltas = $this->get(route('cajero.devoluciones.index', ['ver' => 'resueltas']))->getContent();
    expect(substr_count($resueltas, '>Comprobante</a>'))->toBe(1);
});

// ---------- 2 · Devoluciones en Solicitudes ----------

test('en Solicitudes la pestaña Devoluciones se consulta siempre (en caja y resueltas)', function () {
    $venta = ventaParaDevolver($this);
    $motivo = Motivo::de(Motivo::DEVOLUCION)->value('idMotivo');
    $this->actingAs($this->vendedor)->post(route('vendedor.ventas.devolucion', $venta), ['productos' => [
        $this->filtro->idProducto => ['devolver' => '1', 'cantidad' => 1, 'motivo' => $motivo, 'regresaInventario' => '1'],
    ]]);
    $pendiente = Solicitud::first();

    $this->actingAs($this->admin);
    $this->get(route('administrador.ventas.solicitudes'))->assertOk()
        ->assertSee(route('administrador.ventas.solicitudes', ['tipo' => Solicitud::DEVOLUCION]), false)
        ->assertSee('Devoluciones (1 en caja)');
    $this->get(route('administrador.ventas.solicitudes', ['tipo' => Solicitud::DEVOLUCION]))->assertOk()
        ->assertSee($pendiente->folio)->assertSee('Esperando en caja');

    // Ya registrada, sigue saliendo en la misma pestaña (sin "Ver resueltas"), con su comprobante
    $this->actingAs($this->cajero)->post(route('cajero.devoluciones.registrar', $pendiente), ['regresa' => [$pendiente->idSolicitud => '1']] + $this->porGerente);
    $this->actingAs($this->admin)->get(route('administrador.ventas.solicitudes', ['tipo' => Solicitud::DEVOLUCION]))
        ->assertSee($pendiente->folio)->assertSee('Aceptada')
        ->assertSee(route('administrador.ventas.devolucion.comprobante', $pendiente), false);
});

// ---------- 3 · Cortes de caja ----------

test('Ventas → Cortes de caja: cajas abiertas ahora y cortes hechos de todas las cajas', function () {
    // Carla abre y hace su corte (cuadra); Beto abre su caja y la deja abierta
    $this->actingAs($this->cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->post(route('cajero.corte.store'), ['billetes' => [500 => 2], 'monedas' => '0'])->assertSessionHasNoErrors();
    $cerrado = TurnoCaja::first();
    expect($cerrado->estado)->toBe(TurnoCaja::CERRADO);

    $otro = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['nombres' => 'Beto']);
    $this->actingAs($otro)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $abierto = TurnoCaja::abiertos()->first();

    $this->actingAs($this->admin);
    $this->get(route('administrador.ventas.consultar'))->assertSee(route('administrador.ventas.cortes'), false);
    $this->get(route('administrador.ventas.cortes'))->assertOk()
        ->assertSee('Cajas abiertas ahora (1)')->assertSee($abierto->nombre())->assertSee('Beto')
        ->assertSee($cerrado->nombre())->assertSee('Carla')->assertSee('text-success">', false)
        ->assertSee(route('administrador.ventas.cortes.comprobante', $cerrado), false);
    $this->get(route('administrador.ventas.cortes.comprobante', $cerrado))->assertOk()->assertSee('CORTE DE CAJA');
    $this->get(route('administrador.ventas.cortes.comprobante', $abierto))->assertNotFound();   // aún sin corte

    // Filtro por cajero
    $this->get(route('administrador.ventas.cortes', ['cajero' => $otro->idTrabajador]))->assertSee('Ningún corte coincide');

    // El gerente también la ve; el cajero no entra
    $this->actingAs($this->gerente)->get(route('gerente.ventas.cortes'))->assertOk()->assertSee($cerrado->nombre());
});

// ---------- 4 · Permisos de descuento ----------

test('el administrador configura los permisos de descuento; el gerente no entra', function () {
    expect(LimiteDescuento::deRol(Trabajador::ROL_VENDEDOR))->toBe(5.0)
        ->and(LimiteDescuento::deRol(Trabajador::ROL_GERENTE))->toBe(20.0)
        ->and(LimiteDescuento::maximo($this->admin))->toBeNull();

    $this->actingAs($this->admin);
    $this->get(route('administrador.configuracion.index'))->assertSee(route('administrador.configuracion.descuentos'), false);
    $this->get(route('administrador.configuracion.descuentos'))->assertOk()->assertSee('Permisos de descuento')->assertSee('Sin límite');

    $this->put(route('administrador.configuracion.descuentos.guardar'), ['limites' => ['VENDEDOR' => '150', 'GERENTE' => '30']])
        ->assertSessionHasErrors('limites.VENDEDOR');
    $this->put(route('administrador.configuracion.descuentos.guardar'), ['limites' => ['VENDEDOR' => '10', 'GERENTE' => '30']])
        ->assertSessionHasNoErrors();
    expect(LimiteDescuento::deRol(Trabajador::ROL_VENDEDOR))->toBe(10.0)->and(LimiteDescuento::deRol(Trabajador::ROL_GERENTE))->toBe(30.0);

    $this->actingAs($this->gerente)->get(route('gerente.configuracion.descuentos'))->assertRedirect(route('gerente.inicio'));
});

test('el vendedor da descuento hasta su límite sin permiso; más, con autorización; y la caja ya no lo vuelve a pedir', function () {
    $this->actingAs($this->vendedor);
    $pedido = fn (float $descuento, array $extra = []) => $this->post(route('vendedor.pedidos.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 1]], 'descuento' => $descuento,
    ] + $extra);

    $pedido(5)->assertSessionHasNoErrors();                         // su límite: 5 %
    $pedido(8)->assertSessionHasErrors('autorizacion');             // más: pide permiso
    $pedido(8, $this->porGerente)->assertSessionHasNoErrors();
    $pedido(25, $this->porGerente)->assertSessionHasErrors('autorizacion');   // pasa del límite del gerente (20 %)
    $pedido(25, $this->porAdmin)->assertSessionHasNoErrors();
    expect(Pedido::count())->toBe(3);

    // El de 5 % (sin permiso, dentro del límite) se cobra en caja sin pedir autorización
    $primero = entregadoACaja(Pedido::orderBy('idPedido')->first());
    expect($primero->descuentoAutorizado())->toBeTrue();
    $this->actingAs($this->cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->post(route('cajero.pedidos.pagar', $primero), ['metodoPago' => $this->tarjeta, 'totalEsperado' => number_format((float) $primero->total, 2, '.', '')])
        ->assertSessionHasNoErrors();
});

test('el gerente vende hasta su límite sin permiso; más, sólo con un administrador', function () {
    $this->actingAs($this->gerente);
    $venta = fn (float $descuento, array $extra = []) => $this->post(route('gerente.ventas.store'), [
        'productos' => [['id' => $this->filtro->idProducto, 'cantidad' => 1]], 'descuento' => $descuento, 'metodoPago' => $this->tarjeta,
    ] + $extra);

    $this->get(route('gerente.ventas.index'))->assertSee('Hasta 20 % sin autorización')->assertSee('id="bloqueAutorizacion"', false);
    $venta(20)->assertSessionHasNoErrors();
    $venta(25)->assertSessionHasErrors('autorizacion');
    $venta(25, $this->porGerente)->assertSessionHasErrors('autorizacion');   // ni él mismo ni otro gerente
    $venta(25, $this->porAdmin)->assertSessionHasNoErrors();
    expect(Venta::count())->toBe(2);

    // El administrador no tiene límite
    $this->actingAs($this->admin)->get(route('administrador.ventas.index'))->assertDontSee('id="bloqueAutorizacion"', false);
    $this->post(route('administrador.ventas.store'), [
        'productos' => [['id' => $this->filtro->idProducto, 'cantidad' => 1]], 'descuento' => 50, 'metodoPago' => $this->tarjeta,
    ])->assertSessionHasNoErrors();
});

test('en caja, un descuento sin autorizar mayor al límite del gerente lo autoriza un administrador', function () {
    $pedido = entregadoACaja(RegistroVenta::guardarPedido([
        'cliente' => null, 'pedidos' => [$this->balatas->idProducto => 1], 'descuento' => 30, 'totalEsperado' => null,
    ], $this->vendedor));
    $total = number_format((float) $pedido->total, 2, '.', '');

    $this->actingAs($this->cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->post(route('cajero.pedidos.pagar', $pedido), ['metodoPago' => $this->tarjeta, 'totalEsperado' => $total] + $this->porGerente)
        ->assertSessionHasErrors('autorizacion');
    $this->post(route('cajero.pedidos.pagar', $pedido), ['metodoPago' => $this->tarjeta, 'totalEsperado' => $total] + $this->porAdmin)
        ->assertSessionHasNoErrors();
});
