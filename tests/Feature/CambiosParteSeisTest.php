<?php

/*
    Pruebas automáticas de la parte 31 (cambios del sistema, parte seis):
    · el vendedor pide la devolución de VARIOS productos del pedido y se manda a caja;
      el cajero la termina (con autorización) o la rechaza;
    · administrador y gerente tienen «Solicitudes» en el menú lateral (ya no es pestaña de Ventas);
    · en Pedidos del cajero, uno cobrado con pago parcial sale "Pendiente · Debe $X" con «Abonar».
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
use App\Support\RegistroVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

const AUTORIZA_PARTE_SEIS = ['correo_autoriza' => 'gerente6@prueba.mx', 'contrasena_autoriza' => 'password'];

beforeEach(function () {
    $this->gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'gerente6@prueba.mx']);
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Víctor']);
    $this->cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    $this->balatas = Producto::factory()->create(['nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 10]);
    $this->filtro = Producto::factory()->create(['nombre' => 'Filtro de aceite', 'precioVentaActual' => 100, 'existencia' => 10]);
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
    $this->motivo = Motivo::de(Motivo::DEVOLUCION)->value('idMotivo');

    // El vendedor arma el pedido (2 balatas + 3 filtros = 2320 + 348 = 2668.00) y el cajero lo cobra completo
    $this->actingAs($this->cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $pedido = entregadoACaja(RegistroVenta::guardarPedido([
        'cliente' => null, 'pedidos' => [$this->balatas->idProducto => 2, $this->filtro->idProducto => 3], 'descuento' => 0, 'totalEsperado' => null,
    ], $this->vendedor));
    $this->post(route('cajero.pedidos.pagar', $pedido), ['metodoPago' => $this->efectivo, 'recibido' => '2668', 'totalEsperado' => '2668.00'])
        ->assertSessionHasNoErrors();
    $this->venta = Venta::first();
});

function pedirDevolucion($test, array $productos, string $comentario = ''): \Illuminate\Testing\TestResponse
{
    $test->actingAs($test->vendedor);

    return $test->post(route('vendedor.ventas.devolucion', $test->venta), ['productos' => $productos, 'comentario' => $comentario]);
}

// ---------- Devolución: vendedor → caja ----------

test('el vendedor manda varios productos juntos y el cajero los termina juntos', function () {
    pedirDevolucion($this, [
        $this->balatas->idProducto => ['devolver' => '1', 'cantidad' => 1, 'motivo' => $this->motivo, 'regresaInventario' => '1'],
        $this->filtro->idProducto => ['devolver' => '1', 'cantidad' => 2, 'motivo' => $this->motivo],   // llegaron dañados
    ], 'No eran para su carro')->assertSessionHasNoErrors();

    $solicitudes = Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->orderBy('idSolicitud')->get();
    expect($solicitudes)->toHaveCount(2)
        ->and($solicitudes->every(fn ($s) => $s->estado === Solicitud::PENDIENTE))->toBeTrue()
        ->and($solicitudes[0]->lote())->toBe($solicitudes[1]->lote());

    // En caja salen en un solo renglón (Devoluciones (1)) con los dos productos
    $this->actingAs($this->cajero);
    $this->get(route('cajero.pedidos.index'))->assertSee('Devoluciones (1)');
    $this->get(route('cajero.devoluciones.index'))->assertSee('1 × Balatas')->assertSee('2 × Filtro de aceite')->assertSee('No eran para su carro');

    // El cajero revisa: los filtros sí llegaron bien (pone la palomita que el vendedor no puso)
    $this->post(route('cajero.devoluciones.registrar', $solicitudes[0]), [
        'regresa' => [$solicitudes[0]->idSolicitud => '1', $solicitudes[1]->idSolicitud => '1'],
    ] + AUTORIZA_PARTE_SEIS)->assertSessionHasNoErrors();

    expect(Solicitud::where('estado', Solicitud::APROBADA)->count())->toBe(2)
        ->and($this->balatas->refresh()->existencia)->toBe(9)    // 10 − 2 + 1
        ->and($this->filtro->refresh()->existencia)->toBe(9)     // 10 − 3 + 2
        ->and(Solicitud::first()->fk_idTrabajadorResponsable)->toBe($this->gerente->idTrabajador);
    $this->get(route('cajero.pedidos.index'))->assertSee('Devoluciones (0)');
});

test('lo que el cajero marca como dañado no regresa al inventario', function () {
    pedirDevolucion($this, [
        $this->balatas->idProducto => ['devolver' => '1', 'cantidad' => 2, 'motivo' => $this->motivo, 'regresaInventario' => '1'],
    ]);
    $solicitud = Solicitud::first();

    $this->actingAs($this->cajero);
    $this->post(route('cajero.devoluciones.registrar', $solicitud), AUTORIZA_PARTE_SEIS)->assertSessionHasNoErrors();   // sin palomita

    expect($solicitud->refresh()->estado)->toBe(Solicitud::APROBADA)
        ->and($this->balatas->refresh()->existencia)->toBe(8);
});

test('el cajero rechaza la devolución escribiendo por qué; el vendedor ve la respuesta', function () {
    pedirDevolucion($this, [
        $this->filtro->idProducto => ['devolver' => '1', 'cantidad' => 1, 'motivo' => $this->motivo, 'regresaInventario' => '1'],
    ]);
    $solicitud = Solicitud::first();

    $this->actingAs($this->cajero);
    $this->post(route('cajero.devoluciones.rechazar', $solicitud), ['respuesta' => ''])
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning');
    expect($solicitud->refresh()->estado)->toBe(Solicitud::PENDIENTE);

    $this->post(route('cajero.devoluciones.rechazar', $solicitud), ['respuesta' => 'La pieza ya está instalada'])
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    expect($solicitud->refresh()->estado)->toBe(Solicitud::RECHAZADA)
        ->and($this->filtro->refresh()->existencia)->toBe(7);

    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.solicitudes.index'))->assertSee('Rechazada')->assertSee('La pieza ya está instalada');
});

test('la ventana del vendedor pide al menos un producto marcado con su motivo', function () {
    pedirDevolucion($this, [])->assertSessionHasErrors('devolucion');
    pedirDevolucion($this, [
        $this->balatas->idProducto => ['devolver' => '1', 'cantidad' => 1, 'motivo' => ''],
    ])->assertSessionHasErrors('devolucion');
    pedirDevolucion($this, [
        $this->balatas->idProducto => ['devolver' => '1', 'cantidad' => 5, 'motivo' => $this->motivo],   // sólo compró 2
    ])->assertSessionHasErrors('devolucion');
    expect(Solicitud::count())->toBe(0);

    // Las piezas que ya están esperando en caja ya no se ofrecen otra vez
    pedirDevolucion($this, [$this->balatas->idProducto => ['devolver' => '1', 'cantidad' => 2, 'motivo' => $this->motivo]])->assertSessionHasNoErrors();
    $datos = $this->venta->refresh()->datosParaDevolucion(true);
    expect(collect($datos['renglones'])->pluck('id')->all())->toBe([$this->filtro->idProducto]);
});

// ---------- «Solicitudes» en el menú lateral ----------

test('administrador y gerente tienen «Solicitudes» en el menú lateral y ya no en las pestañas de Ventas', function () {
    $admin = Trabajador::factory()->administrador()->create();
    \App\Support\SolicitudesVendedor::solicitarCancelacion($this->venta, Motivo::de(Motivo::CANCELACION)->value('idMotivo'), null, $this->vendedor);

    $pagina = $this->actingAs($admin)->get(route('administrador.ventas.consultar'))->assertOk()
        ->assertSee('<span class="sidebar-contador">1</span>', false)->getContent();
    // El enlace sale una sola vez: en el menú lateral (ya no en las pestañas de Ventas)
    expect(substr_count($pagina, '"' . route('administrador.ventas.solicitudes') . '"'))->toBe(1);
    $this->get(route('administrador.ventas.solicitudes'))->assertOk()
        ->assertSee('<h1 class="page-heading m-0">Solicitudes</h1>', false)
        ->assertSee('sidebar-link d-flex align-items-center gap-3 is-active', false);

    $this->actingAs($this->gerente)->get(route('gerente.inicio'))->assertSee(route('gerente.ventas.solicitudes'), false);
});

// ---------- Cajero: pago parcial = pendiente ----------

test('un pedido cobrado con pago parcial sale pendiente, con lo que debe y «Abonar»', function () {
    $cliente = Cliente::factory()->create();
    $pedido = entregadoACaja(RegistroVenta::guardarPedido([
        'cliente' => $cliente->idCliente, 'pedidos' => [$this->balatas->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null,
    ], $this->vendedor));
    $this->actingAs($this->cajero)->post(route('cajero.pedidos.pagar', $pedido), [
        'metodoPago' => $this->efectivo, 'recibido' => '500', 'condicion' => 'CREDITO', 'pagoInicial' => '500', 'totalEsperado' => '1160.00',
    ] + AUTORIZA_PARTE_SEIS)->assertSessionHasNoErrors();
    $venta = Venta::latest('idVenta')->first();

    $this->get(route('cajero.pedidos.index', ['ver' => 'cobrados']))->assertOk()
        ->assertSee('badge-warning">Pendiente', false)->assertSee('Debe $660.00')
        ->assertSee(route('cajero.ventas.abono', $venta), false)->assertSee('id="modalAbono"', false);

    // Abona lo que falta (con autorización) y queda pagado
    $this->from(route('cajero.pedidos.index', ['ver' => 'cobrados']))
        ->post(route('cajero.ventas.abono', $venta), ['monto' => '660', 'metodoPago' => $this->efectivo] + AUTORIZA_PARTE_SEIS)
        ->assertRedirect(route('cajero.pedidos.index', ['ver' => 'cobrados']));
    expect($venta->refresh()->tieneSaldo())->toBeFalse();
    $this->get(route('cajero.pedidos.index', ['ver' => 'cobrados']))
        ->assertDontSee('Debe $')->assertDontSee(route('cajero.ventas.abono', $venta), false);
});
