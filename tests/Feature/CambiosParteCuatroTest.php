<?php

/*
    Pruebas automáticas de la parte 29 (cambios del sistema, parte cuatro):
    · incidencias: la descripción es opcional y la cantidad avisa al llegar al máximo;
    · almacenista: botón grande de pedidos, aviso de pedido nuevo y la barra en el orden pedido;
    · editar producto: enlace a "Ajustar stock" y motivos de edición que da de alta el administrador.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Support\RegistroVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->almacenista = Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create();
    $this->admin = Trabajador::factory()->administrador()->create();
    $this->pieza = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas delanteras', 'existencia' => 4]);
    $this->tipoIncidencia = Motivo::de(Motivo::INCIDENCIA)->value('idMotivo');
});

// ---------- Incidencias ----------

test('el almacenista registra una incidencia sin descripción', function () {
    $this->actingAs($this->almacenista)->post(route('almacenista.productos.incidencia', $this->pieza), [
        'tipo' => $this->tipoIncidencia, 'cantidad' => 1, 'prioridad' => 'MEDIA', 'descripcion' => '', 'accion' => 'solicitud',
    ])->assertSessionHas('solicitudGuardada');

    expect(Solicitud::firstWhere('tipoSolicitud', Solicitud::INCIDENCIA)->motivo)->toBeNull();
});

test('el administrador registra una incidencia sin descripción', function () {
    $this->actingAs($this->admin)->post(route('administrador.alertas.incidencias.store'), [
        'producto' => $this->pieza->idProducto, 'tipo' => $this->tipoIncidencia, 'cantidad' => 1, 'prioridad' => 'BAJA',
    ])->assertSessionHasNoErrors();

    expect(Solicitud::where('tipoSolicitud', Solicitud::INCIDENCIA)->count())->toBe(1);
});

test('las casillas de piezas explican por qué no suben más del máximo', function () {
    $this->actingAs($this->almacenista)->get(route('almacenista.inicio'))->assertOk()
        ->assertSee('data-tope-mensaje="Sólo hay {max} en existencia', false)
        ->assertSee('Descripción <span class="field-help">(opcional)</span>', false);
});

// ---------- Almacenista: pedidos y barra ----------

test('el botón grande de pedidos y el aviso de pedido nuevo', function () {
    $vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create();
    $pedido = RegistroVenta::guardarPedido(['cliente' => null, 'pedidos' => [$this->pieza->idProducto => 1], 'descuento' => 0, 'totalEsperado' => null], $vendedor);

    $this->actingAs($this->almacenista)->get(route('almacenista.inicio'))->assertOk()
        ->assertSee('class="boton-pedidos hay-pedidos"', false)
        ->assertSee('javascript/almacenista/avisoPedidos.js', false);

    $this->getJson(route('almacenista.pedidos.pendientes'))->assertOk()
        ->assertJson(['total' => 1, 'ultimo' => ['id' => $pedido->idPedido, 'folio' => $pedido->folio, 'cliente' => 'Público en general']]);
});

test('preguntar por pedidos no cuenta como actividad (el cierre automático de sesión sigue)', function () {
    $this->actingAs($this->almacenista)->withSession(['ultimaActividad' => now()->subMinutes(5)->timestamp]);
    $antes = session('ultimaActividad');

    $this->getJson(route('almacenista.pedidos.pendientes'), ['X-Sondeo' => '1'])->assertOk();
    expect(session('ultimaActividad'))->toBe($antes);
});

test('la barra del almacenista: Ayuda, Pedidos, Registrar producto, Consultar solicitudes', function () {
    $html = $this->actingAs($this->almacenista)->get(route('almacenista.inicio'))->assertOk()->getContent();
    $barra = substr($html, strpos($html, '<header class="topbar'), strpos($html, '</header>') - strpos($html, '<header class="topbar'));

    expect($barra)->toContain('Ayuda')
        ->and(strpos($barra, 'Ayuda'))->toBeLessThan(strpos($barra, 'Pedidos'))
        ->and(strpos($barra, 'Pedidos'))->toBeLessThan(strpos($barra, 'Registrar producto'))
        ->and(strpos($barra, 'Registrar producto'))->toBeLessThan(strpos($barra, 'Consultar solicitudes'))
        ->and($barra)->not->toContain('rol-chip')
        ->and($barra)->not->toContain('>Inventario<');
});

test('en Ayuda el almacenista conserva su menú', function () {
    $this->actingAs($this->almacenista)->get(route('ayuda'))->assertOk()
        ->assertSee('Consultar solicitudes')->assertSee(route('almacenista.pedidos.index'), false);
});

// ---------- Editar producto ----------

test('editar producto lleva a Ajustar stock y ofrece los motivos de edición', function () {
    $this->actingAs($this->almacenista)->get(route('almacenista.productos.edit', $this->pieza))->assertOk()
        ->assertSee('href="' . route('almacenista.productos.ajuste', $this->pieza) . '"', false)
        ->assertSee('id="motivoLista"', false)
        ->assertSee('El proveedor cambió el precio')
        ->assertSee('Otro motivo (escribirlo)');
});

test('el administrador da de alta motivos de edición en Catálogos', function () {
    expect(Motivo::de(Motivo::EDICION)->count())->toBe(6); // los que trae de fábrica

    $this->actingAs($this->admin)->get(route('administrador.configuracion.catalogos', ['ver' => 'motivos', 'tipo' => Motivo::EDICION]))
        ->assertOk()->assertSee('Edición de producto')->assertSee('Agregar motivo de edición de producto');

    $this->post(route('administrador.configuracion.catalogos.store', 'motivos'), ['nombre' => 'Cambio de empaque', 'tipo' => Motivo::EDICION])
        ->assertSessionHasNoErrors();
    expect(Motivo::de(Motivo::EDICION)->pluck('nombre'))->toContain('Cambio de empaque');

    $this->actingAs($this->almacenista)->get(route('almacenista.productos.edit', $this->pieza))->assertSee('Cambio de empaque');
});

test('el administrador también tiene el enlace a Ajustar stock al editar', function () {
    $this->actingAs($this->admin)->get(route('administrador.productos.index'))->assertOk()
        ->assertSee('id="productoAjustarStock"', false);
});
