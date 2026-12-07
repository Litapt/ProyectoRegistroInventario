<?php

/*
    Pruebas automáticas del ALMACENISTA (parte 4): Ajustar stock (las entradas se aplican; los
    egresos piden autorización), Incidencia desde el inventario (autorizada = baja de piezas;
    sin autorización = queda abierta) y la lista de incidencias sólo para consultar.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\AjusteInventario;
use App\Models\Motivo;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->almacenista = Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create();
    $this->gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'jefa@prueba.mx']);
    $this->conJefa = ['correo_autoriza' => 'jefa@prueba.mx', 'contrasena_autoriza' => 'password'];
    $this->pieza = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas delanteras', 'existencia' => 10]);
    $this->motivoAjuste = Motivo::de(Motivo::AJUSTE)->value('idMotivo');
    $this->tipoIncidencia = Motivo::de(Motivo::INCIDENCIA)->value('idMotivo');
    $this->actingAs($this->almacenista);
});

test('la pantalla de ajuste es la del administrador con su barra y regresa al inventario', function () {
    $this->get(route('almacenista.inicio'))->assertSee(route('almacenista.productos.ajuste', $this->pieza))
        ->assertSee('Registrar ajuste de stock')->assertSee('Administración de incidencias (0)');

    $this->get(route('almacenista.productos.ajuste', $this->pieza))->assertOk()
        ->assertSee('Registrar ajuste de stock')->assertSee('Volver al inventario')->assertSee('Consultar solicitudes')
        ->assertSee('id="ajusteAutorizacion"', false);
});

test('una entrada se aplica de inmediato', function () {
    $this->post(route('almacenista.productos.ajuste.store', $this->pieza), [
        'tipo' => 'ENTRADA', 'cantidad' => 5, 'motivo' => $this->motivoAjuste, 'referencia' => 'FAC-1',
    ])->assertSessionHasNoErrors()->assertRedirect(route('almacenista.productos.index'));

    expect($this->pieza->refresh()->existencia)->toBe(15)
        ->and(AjusteInventario::first()->fk_idTrabajador)->toBe($this->almacenista->idTrabajador);
});

test('un egreso necesita la autorización de un gerente', function () {
    $egreso = ['tipo' => 'SALIDA', 'cantidad' => 3, 'motivo' => $this->motivoAjuste, 'especificacion' => 'Para el taller'];

    $this->post(route('almacenista.productos.ajuste.store', $this->pieza), $egreso)->assertSessionHasErrors('correo_autoriza');
    $this->post(route('almacenista.productos.ajuste.store', $this->pieza), $egreso + ['correo_autoriza' => 'jefa@prueba.mx', 'contrasena_autoriza' => 'mala'])
        ->assertSessionHasErrors('correo_autoriza');
    expect($this->pieza->refresh()->existencia)->toBe(10)->and(AjusteInventario::count())->toBe(0);

    $this->post(route('almacenista.productos.ajuste.store', $this->pieza), $egreso + $this->conJefa)->assertSessionHasNoErrors();
    $ajuste = AjusteInventario::first();
    expect($this->pieza->refresh()->existencia)->toBe(7)
        ->and($ajuste->fk_idTrabajador)->toBe($this->almacenista->idTrabajador)
        ->and($ajuste->fk_idTrabajadorAutoriza)->toBe($this->gerente->idTrabajador);

    $this->get(route('almacenista.ajustes.index'))->assertSee($ajuste->folio)->assertSee('−3 · Egreso', false)->assertSee($this->gerente->nombreCompleto());
});

test('el botón Registrar ajuste de stock busca la pieza', function () {
    $this->get(route('almacenista.ajustes.index', ['buscar' => 'balatas']))->assertOk()
        ->assertSee('FR-BOS-001')->assertSee(route('almacenista.productos.ajuste', $this->pieza));
    $this->get(route('almacenista.ajustes.index', ['buscar' => 'no-existe']))->assertSee('Ninguna pieza coincide');
});

test('incidencia autorizada: se registra resuelta y da de baja las piezas', function () {
    $this->post(route('almacenista.productos.incidencia', $this->pieza), [
        'tipo' => $this->tipoIncidencia, 'cantidad' => 2, 'prioridad' => 'ALTA', 'descripcion' => 'Llegaron fracturadas', 'accion' => 'autorizar',
    ] + $this->conJefa)->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'se dieron de baja'));

    $incidencia = Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA);
    expect($incidencia->estado)->toBe(Solicitud::RESUELTA)
        ->and($incidencia->fk_idTrabajadorSolicitante)->toBe($this->almacenista->idTrabajador)
        ->and($incidencia->fk_idTrabajadorResponsable)->toBe($this->gerente->idTrabajador)
        ->and($this->pieza->refresh()->existencia)->toBe(8)
        ->and(MovimientoInventario::where('tipoMovimiento', MovimientoInventario::INCIDENCIA)->value('cantidad'))->toBe(2);
});

test('incidencia como solicitud: queda abierta y no toca el inventario', function () {
    $datos = ['tipo' => $this->tipoIncidencia, 'cantidad' => 1, 'prioridad' => 'MEDIA', 'descripcion' => 'Caja golpeada', 'accion' => 'solicitud'];
    $this->post(route('almacenista.productos.incidencia', $this->pieza), $datos)->assertSessionHas('solicitudGuardada');

    expect(Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA)->estado)->toBe(Solicitud::PENDIENTE)
        ->and($this->pieza->refresh()->existencia)->toBe(10);

    // El gerente la ve en sus Alertas para decidir
    $this->actingAs($this->gerente)->get(route('gerente.alertas.incidencias'))->assertSee('Caja golpeada')->assertSee('Marcar en revisión');
});

test('una incidencia sin datos, con contraseña mala o con más piezas de las que hay no se guarda', function () {
    $base = ['tipo' => $this->tipoIncidencia, 'cantidad' => 2, 'prioridad' => 'ALTA', 'descripcion' => 'Llegaron fracturadas', 'accion' => 'autorizar'];

    $this->post(route('almacenista.productos.incidencia', $this->pieza), ['accion' => 'solicitud'])->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
    $this->post(route('almacenista.productos.incidencia', $this->pieza), $base + ['correo_autoriza' => 'jefa@prueba.mx', 'contrasena_autoriza' => 'mala'])
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
    $this->post(route('almacenista.productos.incidencia', $this->pieza), ['cantidad' => 50] + $base + $this->conJefa)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger' && str_contains($a[1], 'Sólo hay 10'));

    expect(Solicitud::count())->toBe(0)->and($this->pieza->refresh()->existencia)->toBe(10);
});

test('en su lista de incidencias crea alertas nuevas; no las pone en revisión', function () {
    $this->post(route('almacenista.alertas.incidencias.store'), [
        'producto' => $this->pieza->idProducto, 'tipo' => $this->tipoIncidencia, 'cantidad' => 1, 'prioridad' => 'BAJA', 'descripcion' => 'Etiqueta ilegible',
    ])->assertRedirect(route('almacenista.alertas.incidencias'));

    $incidencia = Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA);
    $this->get(route('almacenista.alertas.incidencias'))->assertOk()
        ->assertSee('Alertas de incidencias')->assertSee('Etiqueta ilegible')->assertSee('Crear alerta nueva')
        ->assertDontSee('Marcar en revisión')
        ->assertSee(route('almacenista.alertas.incidencias.resolver', $incidencia))->assertSee('name="contrasena_autoriza"', false);

    // Las rutas del administrador no son para él
    $this->patch('/administrador/alertas/incidencias/' . $incidencia->idSolicitud . '/resolver', ['comentario' => 'Listo, ya quedó'])->assertRedirect();
    expect($incidencia->refresh()->estado)->toBe(Solicitud::PENDIENTE);
});

test('la incidencia guardada también queda en sus solicitudes y el gerente la resuelve ahí', function () {
    $this->post(route('almacenista.productos.incidencia', $this->pieza), [
        'tipo' => $this->tipoIncidencia, 'cantidad' => 3, 'prioridad' => 'ALTA', 'descripcion' => 'Llegaron fracturadas', 'accion' => 'solicitud',
    ]);
    $incidencia = Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA);

    $this->get(route('almacenista.solicitudes.index'))->assertSee($incidencia->folio)->assertSee('Llegaron fracturadas')
        ->assertSee('3 piezas')->assertSee(route('almacenista.solicitudes.autorizar', $incidencia))->assertSee('Resolver incidencia');
    $this->get(route('almacenista.solicitudes.index', ['tipo' => 'incidencia', 'estado' => 'pendientes']))->assertSee($incidencia->folio);

    $resolver = ['comentario' => 'Se mandaron a garantía', 'piezasDeBaja' => 2];

    // Contraseña mala, sin decir cómo se resolvió o dando de baja más de las que hay: no pasa nada
    $this->patch(route('almacenista.solicitudes.autorizar', $incidencia), $resolver + ['correo_autoriza' => 'jefa@prueba.mx', 'contrasena_autoriza' => 'mala'])
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
    $this->patch(route('almacenista.solicitudes.autorizar', $incidencia), ['piezasDeBaja' => 2] + $this->conJefa)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger' && str_contains($a[1], 'cómo se resolvió'));
    $this->patch(route('almacenista.solicitudes.autorizar', $incidencia), ['piezasDeBaja' => 50] + $resolver + $this->conJefa)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger' && str_contains($a[1], 'Sólo hay 10'));
    expect($this->pieza->refresh()->existencia)->toBe(10)->and($incidencia->refresh()->estado)->toBe(Solicitud::PENDIENTE);

    // El gerente decide: de las 3 reportadas, 2 se dan de baja
    $this->patch(route('almacenista.solicitudes.autorizar', $incidencia), $resolver + $this->conJefa)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'se dieron de baja 2 piezas'));
    expect($incidencia->refresh()->estado)->toBe(Solicitud::RESUELTA)
        ->and($incidencia->comentario)->toBe('Se mandaron a garantía')
        ->and($incidencia->fk_idTrabajadorResponsable)->toBe($this->gerente->idTrabajador)
        ->and($this->pieza->refresh()->existencia)->toBe(8);

    // Ya resuelta: no se da de baja dos veces
    $this->patch(route('almacenista.solicitudes.autorizar', $incidencia), $resolver + $this->conJefa)->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
    expect($this->pieza->refresh()->existencia)->toBe(8);
    $this->get(route('almacenista.solicitudes.index'))->assertSee('Resuelta')->assertDontSee(route('almacenista.solicitudes.autorizar', $incidencia));
});

test('si el gerente la resuelve en Alertas, en las solicitudes del almacenista ya sale resuelta', function () {
    $this->post(route('almacenista.productos.incidencia', $this->pieza), [
        'tipo' => $this->tipoIncidencia, 'cantidad' => 1, 'prioridad' => 'BAJA', 'descripcion' => 'Etiqueta rota', 'accion' => 'solicitud',
    ]);
    $incidencia = Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA);

    $this->actingAs($this->gerente)->patch(route('gerente.alertas.incidencias.resolver', $incidencia), ['comentario' => 'Se cambió la etiqueta', 'piezasDeBaja' => 0]);

    $this->actingAs($this->almacenista);
    $this->get(route('almacenista.solicitudes.index'))->assertSee('Resuelta')->assertDontSee(route('almacenista.solicitudes.autorizar', $incidencia));
    expect($this->pieza->refresh()->existencia)->toBe(10);
});

test('al resolver la incidencia desde el almacenista se puede no dar de baja ninguna pieza', function () {
    $this->post(route('almacenista.productos.incidencia', $this->pieza), [
        'tipo' => $this->tipoIncidencia, 'cantidad' => 2, 'prioridad' => 'MEDIA', 'descripcion' => 'Caja golpeada', 'accion' => 'solicitud',
    ]);
    $incidencia = Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA);

    $this->patch(route('almacenista.solicitudes.autorizar', $incidencia), ['comentario' => 'Las piezas están bien', 'piezasDeBaja' => 0] + $this->conJefa)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'sin dar de baja piezas'));
    expect($incidencia->refresh()->estado)->toBe(Solicitud::RESUELTA)->and($this->pieza->refresh()->existencia)->toBe(10);
});

test('en Administración de incidencias la resuelve con el correo y la contraseña del gerente', function () {
    $this->actingAs($this->gerente);
    $incidencia = \App\Support\Incidencias::registrar($this->pieza->idProducto, $this->tipoIncidencia, 2, 'MEDIA', 'Reportada por el gerente', $this->gerente);
    $this->actingAs($this->almacenista);
    $resolver = ['comentario' => 'Se cambiaron con el proveedor', 'piezasDeBaja' => 1];

    // Sin contraseña buena o sin comentario: la ventana se vuelve a abrir con el error
    $this->patch(route('almacenista.alertas.incidencias.resolver', $incidencia), $resolver + ['correo_autoriza' => 'jefa@prueba.mx', 'contrasena_autoriza' => 'mala'])
        ->assertRedirect(route('almacenista.alertas.incidencias'))->assertSessionHas('modalIncidencia', $incidencia->idSolicitud)->assertSessionHasErrors('incidencia', null, 'resolver');
    $this->patch(route('almacenista.alertas.incidencias.resolver', $incidencia), ['piezasDeBaja' => 1] + $this->conJefa)->assertSessionHasErrors('incidencia', null, 'resolver');
    $this->get(route('almacenista.alertas.incidencias'))->assertOk()->assertSee('data-reabrir', false);
    expect($incidencia->refresh()->estado)->toBe(Solicitud::PENDIENTE)->and($this->pieza->refresh()->existencia)->toBe(10);

    $this->patch(route('almacenista.alertas.incidencias.resolver', $incidencia), $resolver + $this->conJefa)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'se dio de baja 1 pieza'));
    expect($incidencia->refresh()->estado)->toBe(Solicitud::RESUELTA)
        ->and($incidencia->fk_idTrabajadorResponsable)->toBe($this->gerente->idTrabajador)
        ->and($this->pieza->refresh()->existencia)->toBe(9);
});
