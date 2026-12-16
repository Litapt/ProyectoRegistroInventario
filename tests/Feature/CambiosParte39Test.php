<?php

/*
    Pruebas automáticas de los cambios del sistema, parte 39:
      - Una cotización con un producto sin existencias suficientes NO se cobra ni se convierte en pedido.
      - Solicitudes (gerente y administrador): filtros por folio, quién la hizo y estado.
    (Lo del cajero que sólo consulta sus ventas está en CajeroVentasTest.)
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\Venta;
use App\Support\RegistroVenta;
use App\Support\SolicitudesVendedor;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)->create(['correoElectronico' => 'admin@prueba.mx']);
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Víctor', 'apellidoPaterno' => 'Pérez']);
    $this->otroVendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Olga', 'apellidoPaterno' => 'Ruiz']);
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
    $this->balatas = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 3]);
    $this->filtro = Producto::factory()->create(['codigoInterno' => 'FI-ACE-001', 'nombre' => 'Filtro de aceite', 'precioVentaActual' => 100, 'existencia' => 10]);
});

function cotizacionDe(Trabajador $quien, array $piezas): Pedido
{
    return RegistroVenta::guardarCotizacion(['cliente' => null, 'pedidos' => $piezas, 'descuento' => 0, 'totalEsperado' => null], $quien);
}

// ---------- Cotizaciones sin existencias suficientes ----------

test('el administrador no puede cobrar una cotización que pide más de lo que hay', function () {
    // 5 balatas y sólo hay 3
    $cotizacion = cotizacionDe($this->admin, [$this->balatas->idProducto => 5, $this->filtro->idProducto => 1]);
    $this->actingAs($this->admin);

    $this->get(route('administrador.ventas.cotizaciones'))
        ->assertSee('Sin existencias suficientes')
        ->assertDontSee(route('administrador.ventas.index', ['cotizacion' => $cotizacion->idPedido]), false);

    // Aunque escriba la dirección, regresa a Cotizaciones con el aviso
    $this->get(route('administrador.ventas.index', ['cotizacion' => $cotizacion->idPedido]))
        ->assertRedirect(route('administrador.ventas.cotizaciones'))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger' && str_contains($a[1], 'Balatas (pide'));

    // Aunque mande la venta con menos piezas, la cotización no pasa
    $this->post(route('administrador.ventas.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 3]],
        'metodoPago' => $this->efectivo, 'cotizacion' => $cotizacion->idPedido,
    ])->assertSessionHasErrors('cotizacion');
    expect(Venta::count())->toBe(0)
        ->and($cotizacion->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE)
        ->and($this->balatas->refresh()->existencia)->toBe(3);
});

test('con existencias suficientes la cotización sí se cobra', function () {
    $cotizacion = cotizacionDe($this->admin, [$this->balatas->idProducto => 3]);
    $this->actingAs($this->admin);

    $this->get(route('administrador.ventas.cotizaciones'))
        ->assertDontSee('Sin existencias suficientes')
        ->assertSee(route('administrador.ventas.index', ['cotizacion' => $cotizacion->idPedido]), false);
    $this->get(route('administrador.ventas.index', ['cotizacion' => $cotizacion->idPedido]))->assertOk();
});

test('un producto desactivado también bloquea la cotización', function () {
    $cotizacion = cotizacionDe($this->admin, [$this->filtro->idProducto => 1]);
    $this->filtro->forceFill(['activo' => false])->save();

    expect($cotizacion->refresh()->faltantes())->toHaveCount(1);
    $this->actingAs($this->admin)->get(route('administrador.ventas.index', ['cotizacion' => $cotizacion->idPedido]))
        ->assertRedirect(route('administrador.ventas.cotizaciones'));
});

test('el vendedor no puede mandar a caja una cotización sin existencias suficientes', function () {
    $cotizacion = cotizacionDe($this->vendedor, [$this->balatas->idProducto => 4]);
    $this->actingAs($this->vendedor);

    $this->get(route('vendedor.ventas.cotizaciones'))
        ->assertSee('Sin existencias suficientes')
        ->assertDontSee(route('vendedor.pedidos.create', ['cotizacion' => $cotizacion->idPedido]), false);

    $this->get(route('vendedor.pedidos.create', ['cotizacion' => $cotizacion->idPedido]))
        ->assertRedirect(route('vendedor.ventas.cotizaciones'));

    $this->post(route('vendedor.pedidos.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 3]], 'cotizacion' => $cotizacion->idPedido,
    ])->assertSessionHasErrors('cotizacion');
    expect(Pedido::where('tipoPedido', Pedido::PEDIDO)->count())->toBe(0)
        ->and($cotizacion->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE);

    // Llegan piezas al almacén: ya se puede
    $this->balatas->forceFill(['existencia' => 4])->save();
    $this->get(route('vendedor.pedidos.create', ['cotizacion' => $cotizacion->idPedido]))->assertOk();
    $this->post(route('vendedor.pedidos.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 4]], 'cotizacion' => $cotizacion->idPedido,
    ])->assertSessionHasNoErrors();
    expect($cotizacion->refresh()->estadoPedido)->toBe(Pedido::CONVERTIDA);
});

// ---------- Solicitudes: filtros ----------

test('las solicitudes se filtran por folio, por quién la hizo y por estado', function () {
    $this->actingAs($this->admin);   // la bitácora anota a quien tiene la sesión
    $ventas = collect(range(1, 3))->map(fn () => RegistroVenta::registrarVenta([
        'cliente' => null, 'pedidos' => [$this->filtro->idProducto => 1], 'descuento' => 0,
        'metodoPago' => $this->efectivo, 'totalEsperado' => null,
    ], $this->admin));
    $motivo = Motivo::de(Motivo::CANCELACION)->value('idMotivo');

    $deVictor = SolicitudesVendedor::solicitarCancelacion($ventas[0], $motivo, null, $this->vendedor);
    $deOlga = SolicitudesVendedor::solicitarCancelacion($ventas[1], $motivo, null, $this->otroVendedor);
    $rechazada = SolicitudesVendedor::solicitarCancelacion($ventas[2], $motivo, null, $this->vendedor);
    SolicitudesVendedor::rechazar($rechazada, $this->admin, 'No procede');

    $ruta = fn (array $filtros = []) => route('administrador.ventas.solicitudes', $filtros);

    // Los filtros se ven en la pantalla
    $this->get($ruta())->assertOk()->assertSee('id="filtrosSolicitudes"', false)
        ->assertSee('Víctor Pérez')->assertSee('Olga Ruiz');

    // Por folio
    $this->get($ruta(['folio' => mb_strtolower($deOlga->folio)]))
        ->assertSee($deOlga->folio)->assertDontSee($deVictor->folio);

    // Por quién la hizo (pendientes)
    $this->get($ruta(['trabajador' => $this->vendedor->idTrabajador]))
        ->assertSee($deVictor->folio)->assertDontSee($deOlga->folio)->assertDontSee($rechazada->folio);

    // Por estado: rechazadas
    $this->get($ruta(['estado' => Solicitud::RECHAZADA]))
        ->assertSee('Solicitudes rechazadas')->assertSee($rechazada->folio)
        ->assertDontSee($deVictor->folio)->assertDontSee($deOlga->folio);

    // Combinados: de Víctor y pendientes
    $this->get($ruta(['trabajador' => $this->vendedor->idTrabajador, 'estado' => Solicitud::PENDIENTE]))
        ->assertSee($deVictor->folio)->assertDontSee($rechazada->folio)->assertDontSee($deOlga->folio);

    // Sin resultados
    $this->get($ruta(['folio' => 'NOEXISTE']))->assertSee('Ninguna solicitud coincide con estos filtros.');

    // Un estado inventado se ignora
    $this->get($ruta(['estado' => 'BORRADA']))->assertOk()->assertSee($deVictor->folio);
});

test('el gerente también tiene los filtros', function () {
    $gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create();
    $this->actingAs($gerente)->get(route('gerente.ventas.solicitudes', ['estado' => Solicitud::APROBADA]))
        ->assertOk()->assertSee('id="filtrosSolicitudes"', false)->assertSee('Solicitudes aceptadas');
});
