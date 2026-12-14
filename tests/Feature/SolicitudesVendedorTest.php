<?php

/*
    Pruebas automáticas de las solicitudes del VENDEDOR (devolución y cancelación de pedidos cobrados).
    La devolución se manda a CAJA y el cajero la termina con autorización (cambios del sistema, parte seis);
    la cancelación la acepta o rechaza un gerente o administrador en «Solicitudes» (menú lateral).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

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
    $this->admin = Trabajador::factory()->administrador()->create(['nombres' => 'Ana']);
    $this->vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create(['nombres' => 'Víctor']);
    $this->balatas = Producto::factory()->create(['nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 10]);

    // El vendedor manda un pedido de 2 piezas y el administrador lo cobra
    $this->actingAs($this->vendedor);
    $this->post(route('vendedor.pedidos.store'), ['productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 2]]]);
    $this->pedido = entregadoACaja(Pedido::where('tipoPedido', Pedido::PEDIDO)->first());
    $this->actingAs($this->admin);
    $this->post(route('administrador.ventas.store'), [
        'productos' => [['id' => $this->balatas->idProducto, 'cantidad' => 2]],
        'metodoPago' => MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago'), 'totalEsperado' => '2320.00', 'pedido' => $this->pedido->idPedido,
    ])->assertSessionHasNoErrors();
    $this->venta = Venta::first();
    expect($this->balatas->refresh()->existencia)->toBe(8);

    // Ventana "Solicitar devolución": los productos del pedido, cada uno con devolver/piezas/motivo
    $this->devolver = [
        'productos' => [$this->balatas->idProducto => [
            'devolver' => '1', 'cantidad' => 1, 'regresaInventario' => '1', 'motivo' => Motivo::de(Motivo::DEVOLUCION)->value('idMotivo'),
        ]],
        'comentario' => 'No le quedó',
    ];
    $this->cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['nombres' => 'Carla']);
    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.inicio'));   // se "come" el aviso verde
});

test('en sus pedidos cobrados aparecen "Solicitar devolución" y "Solicitar cancelación"', function () {
    $this->get(route('vendedor.inicio'))
        ->assertSee('Solicitar devolución')->assertSee('Solicitar cancelación')
        ->assertSee(route('vendedor.ventas.devolucion', $this->venta), false)
        ->assertSee('id="modalSolicitarDevolucion"', false)
        ->assertDontSee('id="devolucionCorreo"', false)   // como solicitud: sin contraseña
        ->assertSee('Mandar a caja');
});

test('la devolución se manda a caja y el cajero la termina con autorización', function () {
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $this->devolver)->assertSessionHasNoErrors()
        ->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'enviada a caja'));

    $solicitud = Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->first();
    expect($solicitud->estado)->toBe(Solicitud::PENDIENTE)
        ->and($solicitud->fk_idTrabajadorSolicitante)->toBe($this->vendedor->idTrabajador)
        ->and($this->balatas->refresh()->existencia)->toBe(8);   // todavía no regresa nada

    // No puede pedir más de lo que queda (2 vendidas, 1 ya pedida)
    $dos = $this->devolver;
    $dos['productos'][$this->balatas->idProducto]['cantidad'] = 2;
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $dos)->assertSessionHasErrors('devolucion');
    $this->get(route('vendedor.inicio'))->assertSee('Devolución solicitada (' . $solicitud->folio . ')');
    $this->get(route('vendedor.solicitudes.index'))->assertSee('Esperando en caja');

    // El administrador ya no la decide: no está entre sus pendientes y no la puede aceptar
    $this->actingAs($this->admin);
    $this->get(route('administrador.ventas.solicitudes'))->assertDontSee($solicitud->folio);
    $this->patch(route('administrador.ventas.solicitudes.aprobar', $solicitud))->assertNotFound();

    // El cajero la ve en Pedidos → Devoluciones y la termina con la autorización del administrador
    $this->actingAs($this->cajero);
    $this->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $this->get(route('cajero.pedidos.index'))->assertSee('Devoluciones (1)');
    $this->get(route('cajero.devoluciones.index'))->assertOk()
        ->assertSee($solicitud->folio)->assertSee('1 × Balatas')->assertSee('Víctor')->assertSee('No le quedó');

    // Sin autorización no pasa
    $this->post(route('cajero.devoluciones.registrar', $solicitud), ['regresa' => [$solicitud->idSolicitud => '1']])
        ->assertSessionHasErrors('devolucion');
    expect($solicitud->refresh()->estado)->toBe(Solicitud::PENDIENTE);

    $this->post(route('cajero.devoluciones.registrar', $solicitud), [
        'regresa' => [$solicitud->idSolicitud => '1'], 'correo_autoriza' => $this->admin->correoElectronico, 'contrasena_autoriza' => 'password',
    ])->assertSessionHasNoErrors()->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], '$1,160.00'));

    $solicitud->refresh();
    expect($solicitud->estado)->toBe(Solicitud::APROBADA)
        ->and($solicitud->fk_idTrabajadorResponsable)->toBe($this->admin->idTrabajador)
        ->and($solicitud->fk_idTrabajadorSolicitante)->toBe($this->vendedor->idTrabajador)
        ->and((int) $solicitud->datosPropuestos['cajero'])->toBe($this->cajero->idTrabajador)
        ->and($solicitud->reembolso())->toBe(1160.0)
        ->and($this->balatas->refresh()->existencia)->toBe(9)
        ->and(Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->count())->toBe(1);   // la misma, no otra

    // Su comprobante lo puede imprimir el cajero aunque la venta la cobró otro
    $this->get(route('cajero.ventas.devolucion.comprobante', $solicitud))->assertOk();
    $this->get(route('cajero.devoluciones.index', ['ver' => 'resueltas']))->assertSee($solicitud->folio)->assertSee('Registrada');

    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.solicitudes.index'))->assertSee($solicitud->folio)->assertSee('Aceptada')->assertSee('Ana');
});

test('la cancelación se pide; si la rechazan, la venta queda igual y el vendedor ve la respuesta', function () {
    $cancelar = ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo'), 'comentario' => 'Se equivocó de pieza'];
    $this->patch(route('vendedor.ventas.cancelar', $this->venta), $cancelar)->assertSessionHasNoErrors();
    $this->patch(route('vendedor.ventas.cancelar', $this->venta), $cancelar)->assertSessionHasErrors('cancelar');   // ya hay una esperando
    $solicitud = Solicitud::where('tipoSolicitud', Solicitud::CANCELAR_VENTA)->first();

    $this->actingAs($this->admin);
    $this->patch(route('administrador.ventas.solicitudes.rechazar', $solicitud), ['comentario' => 'El cliente sí se la llevó']);
    expect($solicitud->refresh()->estado)->toBe(Solicitud::RECHAZADA)
        ->and($this->venta->refresh()->estaCancelada())->toBeFalse();

    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.solicitudes.index'))->assertSee('Rechazada')->assertSee('El cliente sí se la llevó');

    // La vuelve a pedir y esta vez la aceptan: la venta se cancela y las piezas regresan
    $this->patch(route('vendedor.ventas.cancelar', $this->venta), $cancelar)->assertSessionHasNoErrors();
    $otra = Solicitud::where('tipoSolicitud', Solicitud::CANCELAR_VENTA)->pendientes()->first();
    $this->actingAs($this->admin);
    $this->patch(route('administrador.ventas.solicitudes.aprobar', $otra))->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    expect($this->venta->refresh()->estaCancelada())->toBeTrue()
        ->and($this->balatas->refresh()->existencia)->toBe(10)
        ->and($otra->refresh()->estado)->toBe(Solicitud::APROBADA);

    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.inicio'))->assertSee('Venta cancelada')->assertDontSee(route('vendedor.ventas.cancelar', $this->venta), false);
});

test('no se puede registrar dos veces ni pedir sobre ventas de otro vendedor', function () {
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $this->devolver);
    $solicitud = Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->first();

    $this->actingAs($this->cajero);
    $this->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
    $autoriza = ['correo_autoriza' => $this->admin->correoElectronico, 'contrasena_autoriza' => 'password', 'regresa' => [$solicitud->idSolicitud => '1']];
    $this->post(route('cajero.devoluciones.registrar', $solicitud), $autoriza)->assertSessionHasNoErrors();
    $this->post(route('cajero.devoluciones.registrar', $solicitud), $autoriza)->assertSessionHasErrors('devolucion');
    expect($this->balatas->refresh()->existencia)->toBe(9);

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create());
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $this->devolver)->assertNotFound();
    $this->patch(route('vendedor.ventas.cancelar', $this->venta), ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')])->assertNotFound();
});
