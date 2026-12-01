<?php

/*
    Pruebas automáticas de las solicitudes del VENDEDOR (devolución y cancelación de pedidos cobrados)
    y de cómo las acepta o rechaza un gerente o administrador en Ventas → Solicitudes.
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

    $this->devolver = [
        'producto' => $this->balatas->idProducto, 'cantidad' => 1, 'regresaInventario' => '1',
        'motivo' => Motivo::de(Motivo::DEVOLUCION)->value('idMotivo'), 'comentario' => 'No le quedó',
    ];
    $this->actingAs($this->vendedor);
    $this->get(route('vendedor.inicio'));   // se "come" el aviso verde
});

test('en sus pedidos cobrados aparecen "Solicitar devolución" y "Solicitar cancelación"', function () {
    $this->get(route('vendedor.inicio'))
        ->assertSee('Solicitar devolución')->assertSee('Solicitar cancelación')
        ->assertSee(route('vendedor.ventas.devolucion', $this->venta), false)
        ->assertDontSee('id="devolucionCorreo"', false)   // como solicitud: sin contraseña
        ->assertSee('Mandar solicitud');
});

test('la devolución se pide y el administrador la acepta', function () {
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $this->devolver)->assertSessionHasNoErrors();

    $solicitud = Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->first();
    expect($solicitud->estado)->toBe(Solicitud::PENDIENTE)
        ->and($solicitud->fk_idTrabajadorSolicitante)->toBe($this->vendedor->idTrabajador)
        ->and($this->balatas->refresh()->existencia)->toBe(8);   // todavía no regresa nada

    // No puede pedir más de lo que queda (2 vendidas, 1 ya pedida)
    $this->post(route('vendedor.ventas.devolucion', $this->venta), ['cantidad' => 2] + $this->devolver)->assertSessionHasErrors('devolucion');
    $this->get(route('vendedor.inicio'))->assertSee('Devolución solicitada (' . $solicitud->folio . ')');

    // El administrador la ve en Solicitudes y la acepta
    $this->actingAs($this->admin);
    $this->get(route('administrador.ventas.solicitudes'))
        ->assertSee($solicitud->folio)->assertSee('Devolución')->assertSee('1 × Balatas')->assertSee('Víctor')
        ->assertSee('Devoluciones (1)');
    $this->patch(route('administrador.ventas.solicitudes.aprobar', $solicitud))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'Reembolso: $1,160.00'));

    $solicitud->refresh();
    expect($solicitud->estado)->toBe(Solicitud::APROBADA)
        ->and($solicitud->fk_idTrabajadorResponsable)->toBe($this->admin->idTrabajador)
        ->and($solicitud->reembolso())->toBe(1160.0)
        ->and($this->balatas->refresh()->existencia)->toBe(9)
        ->and(Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->count())->toBe(1);   // la misma, no otra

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

test('no se puede aceptar dos veces ni pedir sobre ventas de otro vendedor', function () {
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $this->devolver);
    $solicitud = Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->first();

    $this->actingAs($this->admin);
    $this->patch(route('administrador.ventas.solicitudes.aprobar', $solicitud));
    $this->patch(route('administrador.ventas.solicitudes.aprobar', $solicitud))->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
    expect($this->balatas->refresh()->existencia)->toBe(9);

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create());
    $this->post(route('vendedor.ventas.devolucion', $this->venta), $this->devolver)->assertNotFound();
    $this->patch(route('vendedor.ventas.cancelar', $this->venta), ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')])->assertNotFound();
});
