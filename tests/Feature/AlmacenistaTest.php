<?php

/*
    Pruebas automáticas del ALMACENISTA (parte 1): el inventario con sus filtros y
    "Registrar nuevo producto" (zona, anaquel y rack; descripción; vehículos; stock inicial).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MarcaVehiculo;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Ubicacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->carpetaPublica = sys_get_temp_dir() . '/refaccionaria-almacen-' . uniqid();
    File::ensureDirectoryExists($this->carpetaPublica . '/imagenes/productos');
    $this->app->usePublicPath($this->carpetaPublica);

    $this->almacenista = Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create(['nombres' => 'Alma']);
    $this->bosch = Marca::firstWhere('nombre', 'Bosch');
    $this->frenos = Categoria::firstWhere('nombre', 'Frenos');

    $this->balatas = Producto::factory()->create([
        'codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas delanteras', 'descripcion' => 'Juego delantero para Nissan Versa',
        'fk_idMarca' => $this->bosch->idMarca, 'precioCompraActual' => 580, 'precioVentaActual' => 850,
        'existencia' => 18, 'stockMinimo' => 10,
        'fk_idUbicacion' => Ubicacion::desdePartes('Zona A · Frenos', 'A-01', 'R-01')->idUbicacion,
    ]);
    $this->bujia = Producto::factory()->create([
        'codigoInterno' => 'BU-NGK-018', 'nombre' => 'Bujía iridium', 'precioCompraActual' => 120, 'precioVentaActual' => 185,
        'existencia' => 3, 'stockMinimo' => 12,
        'fk_idUbicacion' => Ubicacion::desdePartes('Zona C · Motor', 'C-03', 'R-02')->idUbicacion,
    ]);
    $this->actingAs($this->almacenista);
});

afterEach(function () {
    File::deleteDirectory($this->carpetaPublica);
});

test('el menú principal saluda y muestra el inventario con su ubicación', function () {
    $this->get(route('almacenista.inicio'))->assertOk()
        ->assertSee('Bienvenido, Alma')->assertSee('Registrar nuevo producto')->assertSee('Ver stock bajo (1)')
        ->assertSee('FR-BOS-001')->assertSee('Juego delantero para Nissan Versa')->assertSee('$580.00')->assertSee('$850.00')
        ->assertSee('Zona A · Frenos')->assertSee('A-01')->assertSee('R-01')
        ->assertSee('BU-NGK-018');
});

test('los filtros se combinan', function () {
    // Por descripción
    $this->get(route('almacenista.inicio', ['buscar' => 'versa']))->assertSee('FR-BOS-001')->assertDontSee('BU-NGK-018');
    // Por marca
    $this->get(route('almacenista.inicio', ['marca' => $this->bosch->idMarca]))->assertSee('FR-BOS-001')->assertDontSee('BU-NGK-018');
    // Por ubicación, anaquel y rack
    $this->get(route('almacenista.inicio', ['zona' => 'Zona C · Motor']))->assertSee('BU-NGK-018')->assertDontSee('FR-BOS-001');
    $this->get(route('almacenista.inicio', ['anaquel' => 'a-01']))->assertSee('FR-BOS-001')->assertDontSee('BU-NGK-018');
    $this->get(route('almacenista.inicio', ['rack' => 'R-02']))->assertSee('BU-NGK-018')->assertDontSee('FR-BOS-001');
    // Por precios
    $this->get(route('almacenista.inicio', ['compraDesde' => '500']))->assertSee('FR-BOS-001')->assertDontSee('BU-NGK-018');
    $this->get(route('almacenista.inicio', ['ventaHasta' => '200']))->assertSee('BU-NGK-018')->assertDontSee('FR-BOS-001');
    $this->get(route('almacenista.inicio', ['compraDesde' => '100', 'ventaHasta' => '900', 'marca' => $this->bosch->idMarca]))
        ->assertSee('FR-BOS-001')->assertDontSee('BU-NGK-018');
    // Por stock mínimo
    $this->get(route('almacenista.inicio', ['stockMinimo' => '12']))->assertSee('BU-NGK-018')->assertDontSee('FR-BOS-001');
    // Sin resultados
    $this->get(route('almacenista.inicio', ['buscar' => 'no-existe']))->assertSee('Ninguna pieza coincide con estos filtros.');
});

test('ver stock bajo deja sólo las piezas en o debajo de su mínimo', function () {
    $this->get(route('almacenista.inicio', ['ver' => 'stock-bajo']))
        ->assertSee('BU-NGK-018')->assertDontSee('FR-BOS-001')->assertSee('Ver todo el inventario');
});

test('los productos desactivados no aparecen en el inventario', function () {
    Producto::factory()->desactivado()->create(['codigoInterno' => 'XX-OFF-001']);

    $this->get(route('almacenista.inicio'))->assertDontSee('XX-OFF-001');
});

test('registra un producto con su ubicación, descripción, vehículo y stock inicial', function () {
    $versa = MarcaVehiculo::firstWhere('nombre', 'Nissan')->modelos()->firstWhere('nombre', 'Versa');

    $this->get(route('almacenista.productos.create'))->assertOk()->assertSee('Registrar nuevo producto')->assertSee('Zona A · Frenos');

    $this->post(route('almacenista.productos.store'), [
        'codigo' => 'fr-bos-045', 'nombre' => 'Balatas traseras', 'categoria' => $this->frenos->idCategoria,
        'marca' => $this->bosch->idMarca, 'precioCompra' => '640', 'precioVenta' => '920',
        'stockInicial' => '20', 'stockMinimo' => '10',
        'zona' => 'Zona A · Frenos', 'anaquel' => 'a-02', 'rack' => 'r-01',
        'descripcion' => 'Juego trasero',
        'vehiculos' => [['modelo' => $versa->idModeloVehiculo, 'desde' => 2012, 'hasta' => 2019]],
    ])->assertSessionHasNoErrors()->assertRedirect(route('almacenista.productos.index'))
        ->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'Balatas traseras'));

    $producto = Producto::with('ubicacion')->firstWhere('codigoInterno', 'FR-BOS-045');
    expect($producto->descripcion)->toBe('Juego trasero')
        ->and($producto->existencia)->toBe(20)
        ->and($producto->ubicacion->pasillo)->toBe('Zona A · Frenos')
        ->and($producto->ubicacion->anaquel)->toBe('A-02')
        ->and($producto->ubicacion->rack)->toBe('R-01')
        ->and($producto->compatibilidades)->toHaveCount(1)
        ->and(MovimientoInventario::where('fk_idProducto', $producto->idProducto)->where('fk_idTrabajador', $this->almacenista->idTrabajador)->value('cantidad'))->toBe(20);

    $this->get(route('almacenista.inicio', ['buscar' => 'FR-BOS-045']))->assertSee('Balatas traseras')->assertSee('A-02');
});

test('dos piezas en el mismo lugar comparten la ubicación; sin datos queda "sin asignar"', function () {
    $datos = ['nombre' => 'Pieza', 'categoria' => $this->frenos->idCategoria, 'marca' => $this->bosch->idMarca,
        'precioCompra' => '10', 'precioVenta' => '15', 'stockInicial' => '0'];

    $this->post(route('almacenista.productos.store'), $datos + ['codigo' => 'P-1', 'zona' => 'Zona A · Frenos', 'anaquel' => 'A-01', 'rack' => 'R-01'])->assertSessionHasNoErrors();
    $this->post(route('almacenista.productos.store'), $datos + ['codigo' => 'P-2'])->assertSessionHasNoErrors();

    expect(Producto::firstWhere('codigoInterno', 'P-1')->fk_idUbicacion)->toBe($this->balatas->fk_idUbicacion)
        ->and(Producto::firstWhere('codigoInterno', 'P-2')->ubicacion->codigoUbicacion)->toBe(Ubicacion::SIN_ASIGNAR);
});

test('con errores regresa a la pantalla con lo que se había escrito', function () {
    $this->from(route('almacenista.productos.create'))->post(route('almacenista.productos.store'), [
        'codigo' => 'FR-BOS-001', 'nombre' => 'Repetido', 'anaquel' => 'A 01!',
    ])->assertRedirect(route('almacenista.productos.create'))
        ->assertSessionHasErrors(['codigo', 'categoria', 'marca', 'precioCompra', 'precioVenta', 'stockInicial',
            'anaquel' => 'El anaquel sólo puede llevar letras, números y guiones (ej. A-01).']);

    $this->get(route('almacenista.productos.create'))->assertSee('Repetido');
    expect(Producto::where('nombre', 'Repetido')->exists())->toBeFalse();
});

test('el almacenista no entra a las pantallas de otros roles y ellos no entran a las suyas', function () {
    $this->get('/administrador/productos')->assertRedirect();
    $this->get(route('vendedor.inicio'))->assertRedirect();

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create());
    $this->get(route('almacenista.inicio'))->assertRedirect();
    $this->post(route('almacenista.productos.store'), ['codigo' => 'X-1'])->assertRedirect();
    expect(Producto::where('codigoInterno', 'X-1')->exists())->toBeFalse();
});

test('el almacenista tiene sus permisos', function () {
    expect($this->almacenista->puede('productos.gestionar'))->toBeTrue()
        ->and($this->almacenista->puede('inventario.ajustar'))->toBeTrue()
        ->and($this->almacenista->puede('incidencias.reportar'))->toBeTrue()
        ->and($this->almacenista->puede('productos.desactivar'))->toBeFalse()
        ->and($this->almacenista->puede('solicitudes.autorizar'))->toBeFalse();
});
