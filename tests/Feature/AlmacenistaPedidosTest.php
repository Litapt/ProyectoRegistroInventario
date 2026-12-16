<?php

/*
    Pruebas automáticas del ALMACENISTA (parte 3): "Pedidos pendientes de surtir".
    Camino: el vendedor manda el pedido al almacén → el almacenista junta las piezas y lo
    entrega a caja → el cajero lo cobra.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Bitacora;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Ubicacion;
use App\Support\RegistroVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->almacenista = Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create(['nombres' => 'Alma']);
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Víctor']);
    $this->balatas = Producto::factory()->create([
        'codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas delanteras', 'precioVentaActual' => 1000, 'existencia' => 3,
        'fk_idUbicacion' => Ubicacion::desdePartes('Zona A · Frenos', 'A-01', 'R-01')->idUbicacion,
    ]);
    $this->actingAs($this->vendedor);
    $this->pedido = RegistroVenta::guardarPedido(['cliente' => null, 'pedidos' => [$this->balatas->idProducto => 2], 'descuento' => 0, 'totalEsperado' => null], $this->vendedor);
    $this->actingAs($this->almacenista);
});

test('ve los pedidos por surtir con qué juntar y dónde está', function () {
    // El botón grande junto a «Bienvenido»
    $this->get(route('almacenista.inicio'))->assertSee('data-boton-pedidos-numero>1</span>', false)->assertSee('pedido pendiente');

    $this->get(route('almacenista.pedidos.index'))->assertOk()
        ->assertSee('Pedidos pendientes de surtir')->assertSee($this->pedido->folio)->assertSee('Víctor')
        ->assertSee('Pendientes (1)')->assertSee('Entregar a caja')->assertSee('Ver detalles del pedido')
        ->assertSee('Zona A · Frenos · A-01 · R-01');
});

test('entregar a caja lo pasa a la caja sin tocar el inventario', function () {
    $this->patch(route('almacenista.pedidos.surtir', $this->pedido))
        ->assertRedirect(route('almacenista.pedidos.index'))->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');

    $this->pedido->refresh();
    expect($this->pedido->estadoPedido)->toBe(Pedido::SURTIDO)
        ->and($this->pedido->fechaEntrega->isToday())->toBeTrue()
        ->and($this->balatas->refresh()->existencia)->toBe(3)
        ->and(Bitacora::where('accion', 'SURTIR')->where('idRegistro', $this->pedido->idPedido)->value('fk_idTrabajador'))->toBe($this->almacenista->idTrabajador);

    $this->get(route('almacenista.pedidos.index'))->assertSee('Pendientes (0)');
    $this->get(route('almacenista.pedidos.index', ['ver' => 'completados']))->assertSee($this->pedido->folio)->assertSee('En caja · por cobrar')->assertSee('Entregó Alma');

    // Dos veces no
    $this->patch(route('almacenista.pedidos.surtir', $this->pedido))->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'ya se entregó a caja'));
});

test('si no alcanzan las piezas no se entrega', function () {
    $this->balatas->forceFill(['existencia' => 1])->save();

    $this->get(route('almacenista.pedidos.index'))->assertSee('No alcanzan las piezas')
        ->assertDontSee(route('almacenista.pedidos.surtir', $this->pedido));
    $this->patch(route('almacenista.pedidos.surtir', $this->pedido))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger' && str_contains($a[1], 'pide 2 pza, hay 1 pza'));
    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE);
});

test('puede cancelarlo con su motivo y SIEMPRE con autorización mientras sigue en almacén', function () {
    $motivo = Motivo::de(Motivo::CANCELACION)->first();
    $gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'gerente@prueba.mx']);
    $autoriza = ['correo_autoriza' => 'gerente@prueba.mx', 'contrasena_autoriza' => 'password'];

    // La ventana pide el correo y la contraseña de un gerente o administrador (parte 41)
    $this->get(route('almacenista.pedidos.index'))->assertSee('id="cancelarPedidoCorreo"', false)->assertSee('name="contrasena_autoriza"', false);

    $this->patch(route('almacenista.pedidos.cancelar', $this->pedido), [])->assertSessionHasErrors('cancelar');

    // Sin autorización no se cancela (y la contraseña no regresa a la pantalla)
    $this->patch(route('almacenista.pedidos.cancelar', $this->pedido), ['motivo' => $motivo->idMotivo, 'comentario' => 'No hay piezas'])
        ->assertSessionHasErrors('cancelar')->assertSessionHas('modalCancelarPedido', $this->pedido->idPedido);
    $this->patch(route('almacenista.pedidos.cancelar', $this->pedido), ['motivo' => $motivo->idMotivo, 'correo_autoriza' => 'gerente@prueba.mx', 'contrasena_autoriza' => 'mala'])
        ->assertSessionHasErrors('cancelar')->assertSessionMissing('_old_input.contrasena_autoriza');
    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE);

    // Un almacenista no se puede autorizar a sí mismo
    $this->patch(route('almacenista.pedidos.cancelar', $this->pedido), ['motivo' => $motivo->idMotivo,
        'correo_autoriza' => $this->almacenista->correoElectronico, 'contrasena_autoriza' => 'password'])->assertSessionHasErrors('cancelar');
    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE);

    // Con la autorización del gerente, sí; queda anotado quién autorizó
    $this->patch(route('almacenista.pedidos.cancelar', $this->pedido), ['motivo' => $motivo->idMotivo, 'comentario' => 'No hay piezas'] + $autoriza)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');

    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::CANCELADO)
        ->and(Bitacora::where('accion', 'CANCELAR')->where('idRegistro', $this->pedido->idPedido)->value('fk_idTrabajadorAutoriza'))->toBe($gerente->idTrabajador);
    $this->get(route('almacenista.pedidos.index', ['ver' => 'cancelados']))->assertSee($this->pedido->folio)->assertSee('No hay piezas');

    // Ya entregado a caja, lo cancela la caja
    $otro = RegistroVenta::guardarPedido(['cliente' => null, 'pedidos' => [$this->balatas->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null], $this->vendedor);
    $this->patch(route('almacenista.pedidos.surtir', $otro));
    $this->patch(route('almacenista.pedidos.cancelar', $otro), ['motivo' => $motivo->idMotivo] + $autoriza)->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning');
    expect($otro->refresh()->estadoPedido)->toBe(Pedido::SURTIDO);
});

test('el administrador ve los pedidos en almacén y sólo cobra los que ya llegaron a caja', function () {
    $admin = Trabajador::factory()->administrador()->create();
    $this->actingAs($admin);

    $this->get(route('administrador.ventas.pedidos'))->assertSee('Pendientes de cobrar (0)')->assertSee('En almacén (1)');
    $this->get(route('administrador.ventas.pedidos', ['ver' => 'almacen']))->assertSee($this->pedido->folio)->assertSee('En almacén: lo están surtiendo')
        ->assertDontSee(route('administrador.ventas.index', ['pedido' => $this->pedido->idPedido]), false);
    $this->get(route('administrador.ventas.index', ['pedido' => $this->pedido->idPedido]))->assertDontSee('Cobrando el pedido');

    $this->actingAs($this->almacenista);
    $this->patch(route('almacenista.pedidos.surtir', $this->pedido));
    $this->actingAs($admin);
    $this->get(route('administrador.ventas.pedidos'))->assertSee('Pendientes de cobrar (1)')->assertSee('Surtió ' . $this->almacenista->nombreCompleto());
    $this->get(route('administrador.ventas.index', ['pedido' => $this->pedido->idPedido]))->assertSee('Cobrando el pedido ' . $this->pedido->folio);
});

test('otros roles no entran a los pedidos del almacén', function () {
    $this->actingAs($this->vendedor);
    $this->get(route('almacenista.pedidos.index'))->assertRedirect();
    $this->patch(route('almacenista.pedidos.surtir', $this->pedido))->assertRedirect();
    expect($this->pedido->refresh()->estadoPedido)->toBe(Pedido::PENDIENTE);
});
