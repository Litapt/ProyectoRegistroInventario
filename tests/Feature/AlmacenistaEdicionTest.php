<?php

/*
    Pruebas automáticas del ALMACENISTA (parte 2): Editar y Eliminar producto en 3 pasos
    (motivo + autorización en el momento, o "Guardar solicitud"), "Consultar solicitudes"
    (un gerente autoriza ahí con su contraseña) y Productos → Solicitudes del administrador.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Bitacora;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\Ubicacion;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->almacenista = Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create();
    $this->gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'jefe@prueba.mx']);
    $this->conJefe = ['correo_autoriza' => 'jefe@prueba.mx', 'contrasena_autoriza' => 'password'];

    $this->pieza = Producto::factory()->create([
        'codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas delanteras', 'precioCompraActual' => 580, 'precioVentaActual' => 850,
        'existencia' => 18, 'stockMinimo' => 10, 'fk_idMarca' => Marca::firstWhere('nombre', 'Bosch')->idMarca,
        'fk_idCategoria' => Categoria::firstWhere('nombre', 'Frenos')->idCategoria,
        'fk_idUbicacion' => Ubicacion::desdePartes('Zona A · Frenos', 'A-01', 'R-01')->idUbicacion,
    ]);
    $this->actingAs($this->almacenista);
});

/* Lo que manda la pantalla "Editar producto" con un precio de venta nuevo */
function edicionDeBalatas(Producto $p, array $cambios = []): array
{
    return $cambios + [
        'codigo' => $p->codigoInterno, 'nombre' => $p->nombre, 'categoria' => $p->fk_idCategoria, 'marca' => $p->fk_idMarca,
        'precioCompra' => '580', 'precioVenta' => '900', 'stockMinimo' => '10',
        'zona' => 'Zona A · Frenos', 'anaquel' => 'A-01', 'rack' => 'R-01',
        'motivo' => 'Subió el precio del proveedor',
    ];
}

test('la pantalla Editar muestra los 3 pasos con los datos del producto', function () {
    $this->get(route('almacenista.inicio'))->assertSee(route('almacenista.productos.edit', $this->pieza))->assertSee('Eliminar');

    $this->get(route('almacenista.productos.edit', $this->pieza))->assertOk()
        ->assertSee('Datos del producto')->assertSee('Especificar motivo')->assertSee('Datos del gerente')
        ->assertSee('FR-BOS-001')->assertSee('Zona A · Frenos')->assertSee('Stock actual')
        ->assertSee('Guardar solicitud de cambios')->assertSee('Autorizar cambios');
});

test('con la autorización del gerente los cambios se aplican ya y quedan en la bitácora', function () {
    $this->from(route('almacenista.productos.edit', $this->pieza))
        ->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'autorizar', 'descripcion' => 'Juego nuevo'] + $this->conJefe))
        ->assertRedirect(route('almacenista.inicio'))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'autorizó'));

    $this->pieza->refresh();
    expect((float) $this->pieza->precioVentaActual)->toBe(900.0)
        ->and($this->pieza->descripcion)->toBe('Juego nuevo')
        ->and($this->pieza->existencia)->toBe(18);

    $registro = Bitacora::where('accion', 'EDITAR')->where('idRegistro', $this->pieza->idProducto)->latest('idBitacora')->first();
    expect($registro->fk_idTrabajador)->toBe($this->almacenista->idTrabajador)
        ->and($registro->fk_idTrabajadorAutoriza)->toBe($this->gerente->idTrabajador)
        ->and($registro->detalle['motivo'])->toBe('Subió el precio del proveedor');
});

test('sin motivo regresa al paso 2 y con contraseña mala al paso 3, sin cambiar nada', function () {
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['motivo' => '  ', 'accion' => 'autorizar'] + $this->conJefe))
        ->assertRedirect(route('almacenista.productos.edit', $this->pieza))->assertSessionHas('paso', 2)->assertSessionHasErrors('motivo');

    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'autorizar', 'correo_autoriza' => 'jefe@prueba.mx', 'contrasena_autoriza' => 'mala']))
        ->assertSessionHas('paso', 3)->assertSessionHasErrors('correo_autoriza');

    // Un cajero (o el mismo almacenista) no autoriza
    $cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'caja2@prueba.mx']);
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'autorizar', 'correo_autoriza' => 'caja2@prueba.mx', 'contrasena_autoriza' => 'password']))
        ->assertSessionHasErrors('correo_autoriza');

    // Datos malos: paso 1
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['precioVenta' => '-5', 'accion' => 'solicitud']))
        ->assertSessionHas('paso', 1)->assertSessionHasErrors('precioVenta');

    expect((float) $this->pieza->refresh()->precioVentaActual)->toBe(850.0)
        ->and(Solicitud::count())->toBe(0);
});

test('guardar solicitud no cambia nada; el gerente la autoriza en Consultar solicitudes', function () {
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'solicitud']))
        ->assertRedirect(route('almacenista.inicio'))->assertSessionHas('solicitudGuardada');

    $solicitud = Solicitud::firstWhere('tipoSolicitud', Solicitud::EDITAR_PRODUCTO);
    expect($solicitud->estado)->toBe(Solicitud::PENDIENTE)
        ->and($solicitud->motivo)->toBe('Subió el precio del proveedor')
        ->and(collect($solicitud->cambiosProducto())->firstWhere('campo', 'Precio de venta'))->toBe(['campo' => 'Precio de venta', 'antes' => '$850.00', 'despues' => '$900.00'])
        ->and((float) $this->pieza->refresh()->precioVentaActual)->toBe(850.0);

    // El inventario avisa y no deja pedir otra cosa del mismo producto
    $this->get(route('almacenista.inicio'))->assertSee('Solicitud guardada')->assertSee('Edición pendiente')->assertSee($solicitud->folio);
    $this->get(route('almacenista.productos.edit', $this->pieza))->assertRedirect();
    $this->patch(route('almacenista.productos.eliminar', $this->pieza), ['motivo' => 'x', 'accion' => 'solicitud'])
        ->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'esperando autorización'));

    $this->get(route('almacenista.solicitudes.index'))->assertOk()->assertSee($solicitud->folio)->assertSee('Autorizar')->assertSee('Subió el precio');

    // Contraseña mala: sigue pendiente
    $this->patch(route('almacenista.solicitudes.autorizar', $solicitud), ['correo_autoriza' => 'jefe@prueba.mx', 'contrasena_autoriza' => 'mala'])
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
    expect($solicitud->refresh()->estado)->toBe(Solicitud::PENDIENTE);

    $this->patch(route('almacenista.solicitudes.autorizar', $solicitud), $this->conJefe)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    expect($solicitud->refresh()->estado)->toBe(Solicitud::APROBADA)
        ->and($solicitud->fk_idTrabajadorResponsable)->toBe($this->gerente->idTrabajador)
        ->and((float) $this->pieza->refresh()->precioVentaActual)->toBe(900.0);

    // Ya resuelta: no se aplica dos veces
    $this->patch(route('almacenista.solicitudes.autorizar', $solicitud), $this->conJefe)->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger');
});

test('eliminar con autorización desactiva el producto; sin ella queda como solicitud', function () {
    $this->patch(route('almacenista.productos.eliminar', $this->pieza), ['motivo' => 'Ya no lo surte el proveedor', 'accion' => 'autorizar'] + $this->conJefe)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    expect($this->pieza->refresh()->activo)->toBeFalse()
        ->and(Bitacora::where('accion', 'DESACTIVAR')->where('idRegistro', $this->pieza->idProducto)->value('fk_idTrabajadorAutoriza'))->toBe($this->gerente->idTrabajador);

    $otra = Producto::factory()->create(['codigoInterno' => 'FA-MAN-024']);
    $this->patch(route('almacenista.productos.eliminar', $otra), ['motivo' => '', 'accion' => 'solicitud'])
        ->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'motivo'));
    $this->patch(route('almacenista.productos.eliminar', $otra), ['motivo' => 'Duplicado', 'accion' => 'solicitud'])
        ->assertSessionHas('solicitudGuardada');
    expect($otra->refresh()->activo)->toBeTrue()
        ->and(Solicitud::firstWhere('tipoSolicitud', Solicitud::ELIMINAR_PRODUCTO)->fk_idProducto)->toBe($otra->idProducto);
});

test('el administrador acepta o rechaza en Productos → Solicitudes', function () {
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'solicitud']));
    $edicion = Solicitud::firstWhere('tipoSolicitud', Solicitud::EDITAR_PRODUCTO);
    $otra = Producto::factory()->create(['codigoInterno' => 'FA-MAN-024', 'nombre' => 'Filtro de aceite']);
    $this->patch(route('almacenista.productos.eliminar', $otra), ['motivo' => 'Duplicado', 'accion' => 'solicitud']);
    $eliminacion = Solicitud::firstWhere('tipoSolicitud', Solicitud::ELIMINAR_PRODUCTO);

    $admin = Trabajador::factory()->administrador()->create();
    $this->actingAs($admin);
    $this->get(route('administrador.productos.index'))->assertSee('Solicitudes (2)');
    $this->get(route('administrador.productos.solicitudes'))->assertOk()
        ->assertSee($edicion->folio)->assertSee($eliminacion->folio)->assertSee('Ediciones (1)');

    $this->patch(route('administrador.productos.solicitudes.aprobar', $edicion))->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    $this->patch(route('administrador.productos.solicitudes.rechazar', $eliminacion), ['comentario' => 'No es duplicado'])->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');

    expect((float) $this->pieza->refresh()->precioVentaActual)->toBe(900.0)
        ->and($otra->refresh()->activo)->toBeTrue()
        ->and($eliminacion->refresh()->respuesta())->toBe('No es duplicado')
        ->and($edicion->refresh()->fk_idTrabajadorResponsable)->toBe($admin->idTrabajador);

    // El almacenista ve cómo terminó cada una
    $this->actingAs($this->almacenista);
    $this->get(route('almacenista.solicitudes.index'))->assertSee('Autorizada')->assertSee('Rechazada')->assertSee('No es duplicado');

    // El gerente también entra; el almacenista no
    $this->actingAs($this->gerente)->get(route('gerente.productos.solicitudes'))->assertOk();
    $this->actingAs($this->almacenista)->get(route('administrador.productos.solicitudes'))->assertRedirect();
});

test('si los datos ya no son válidos al autorizar, no se aplica', function () {
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['codigo' => 'FR-BOS-099', 'accion' => 'solicitud']));
    $solicitud = Solicitud::firstWhere('tipoSolicitud', Solicitud::EDITAR_PRODUCTO);
    // Mientras esperaba, otro producto tomó ese código
    Producto::factory()->create(['codigoInterno' => 'FR-BOS-099']);

    $this->patch(route('almacenista.solicitudes.autorizar', $solicitud), $this->conJefe)
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'danger' && str_contains($a[1], 'ya no son válidos'));
    expect($solicitud->refresh()->estado)->toBe(Solicitud::PENDIENTE)
        ->and($this->pieza->refresh()->codigoInterno)->toBe('FR-BOS-001');
});

test('cada almacenista sólo ve y autoriza sus solicitudes', function () {
    $this->patch(route('almacenista.productos.eliminar', $this->pieza), ['motivo' => 'Dañado', 'accion' => 'solicitud']);
    $solicitud = Solicitud::first();

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create());
    $this->get(route('almacenista.solicitudes.index'))->assertDontSee($solicitud->folio);
    $this->patch(route('almacenista.solicitudes.autorizar', $solicitud), $this->conJefe)->assertNotFound();
    expect($this->pieza->refresh()->activo)->toBeTrue();
});

test('las tarjetas de Consultar solicitudes filtran la lista, se marcan y avisan cuando no hay', function () {
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'solicitud']));
    $solicitud = Solicitud::firstWhere('tipoSolicitud', Solicitud::EDITAR_PRODUCTO);

    // Sin filtro: cuentan 1 edición pendiente de 1 en total; ninguna tarjeta marcada
    $this->get(route('almacenista.solicitudes.index'))->assertOk()
        ->assertSee('de 1 en total')->assertDontSee('tarjeta-filtro is-active', false)
        ->assertSee(route('almacenista.solicitudes.index', ['estado' => 'pendientes', 'tipo' => 'edicion']) . '#listaSolicitudes');

    // Tarjeta "Ediciones": sale la solicitud y la tarjeta queda marcada (picarla otra vez quita el filtro)
    $this->get(route('almacenista.solicitudes.index', ['estado' => 'pendientes', 'tipo' => 'edicion']))
        ->assertSee($solicitud->folio)->assertSee('tarjeta-filtro is-active', false)
        ->assertSee('Mostrando: <strong>ediciones pendientes</strong>', false);

    // Tarjeta "Eliminaciones": no hay; lo dice claro
    $this->get(route('almacenista.solicitudes.index', ['estado' => 'pendientes', 'tipo' => 'eliminacion']))
        ->assertDontSee($solicitud->folio)->assertSee('No tienes eliminaciones pendientes: todo está al día.')
        ->assertSee('Ver todas mis solicitudes');
});

test('desde «Solicitudes» (menú lateral) también se llega a las solicitudes de productos', function () {
    // Cambios del sistema, parte 42
    $this->put(route('almacenista.productos.update', $this->pieza), edicionDeBalatas($this->pieza, ['accion' => 'solicitud']));
    $edicion = Solicitud::firstWhere('tipoSolicitud', Solicitud::EDITAR_PRODUCTO);
    $admin = Trabajador::factory()->administrador()->create();
    $this->actingAs($admin);

    $desde = route('administrador.productos.solicitudes', ['desde' => 'solicitudes']);
    // En «Solicitudes» está «Ventas | Productos (1)», y el menú lateral ya cuenta la de productos
    $this->get(route('administrador.ventas.solicitudes'))->assertOk()
        ->assertSee('id="claseSolicitudes"', false)->assertSee(e($desde), false)->assertSee('Productos (1)')
        ->assertSee('<span class="sidebar-contador">1</span>', false);

    // Ahí se ven las mismas solicitudes que en Productos → Solicitudes, dentro de «Solicitudes»
    $this->get($desde)->assertOk()->assertSee($edicion->folio)
        ->assertSee('<h1 class="page-heading m-0">Solicitudes</h1>', false)
        ->assertSee('name="desde" value="solicitudes"', false)
        ->assertDontSee('← Volver a Productos');

    // Entrando desde Productos sigue como antes
    $this->get(route('administrador.productos.solicitudes'))->assertSee('← Volver a Productos')->assertDontSee('id="claseSolicitudes"', false);

    // El gerente también
    $this->actingAs($this->gerente)->get(route('gerente.ventas.solicitudes'))->assertSee(e(route('gerente.productos.solicitudes', ['desde' => 'solicitudes'])), false);
});
