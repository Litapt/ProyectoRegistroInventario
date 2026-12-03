<?php

/*
    Pruebas automáticas de Configuración → Catálogos: categorías, marcas de refacciones y
    marcas / modelos de vehículo (agregar, renombrar, desactivar, reactivar; nunca se borran).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MarcaVehiculo;
use App\Models\ModeloVehiculo;
use App\Models\Motivo;
use App\Models\Producto;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(Trabajador::factory()->administrador()->create());
});

test('muestra las tres listas con cuántos productos usan cada una', function () {
    $frenos = Categoria::firstWhere('nombre', 'Frenos');
    Producto::factory()->count(2)->create(['fk_idCategoria' => $frenos->idCategoria]);

    $this->get(route('administrador.configuracion.catalogos'))->assertOk()
        ->assertSee('Categorías (11)')->assertSee('Marcas de refacciones')->assertSee('Vehículos')
        ->assertSee('Frenos')->assertSee('Agregar categoría');
    $this->get(route('administrador.configuracion.catalogos', ['ver' => 'marcas']))->assertSee('Bosch')->assertSee('Agregar marca');
    $this->get(route('administrador.configuracion.catalogos', ['ver' => 'vehiculos']))->assertSee('Marcas de vehículo')->assertSee('Nissan')->assertSee('Modelos de');
});

test('agrega, renombra, desactiva y reactiva una categoría', function () {
    $this->post(route('administrador.configuracion.catalogos.store', 'categorias'), ['nombre' => '  Baterías  ', 'descripcion' => 'Acumuladores'])
        ->assertSessionHasNoErrors()->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    $baterias = Categoria::firstWhere('nombre', 'Baterías');
    expect($baterias->descripcion)->toBe('Acumuladores')->and($baterias->activo)->toBeTrue();

    // Repetida (aunque esté desactivada): no
    $this->post(route('administrador.configuracion.catalogos.store', 'categorias'), ['nombre' => 'Frenos'])->assertSessionHasErrorsIn('catalogo', 'nombre');

    $this->put(route('administrador.configuracion.catalogos.update', ['categorias', $baterias->idCategoria]), ['nombre' => 'Baterías y acumuladores', 'descripcion' => ''])
        ->assertSessionHasNoErrors();
    expect($baterias->refresh()->nombre)->toBe('Baterías y acumuladores')->and($baterias->descripcion)->toBeNull();

    $this->patch(route('administrador.configuracion.catalogos.estado', ['categorias', $baterias->idCategoria]));
    expect($baterias->refresh()->activo)->toBeFalse()
        ->and(Categoria::activas()->pluck('nombre'))->not->toContain('Baterías y acumuladores');
    $this->patch(route('administrador.configuracion.catalogos.estado', ['categorias', $baterias->idCategoria]));
    expect($baterias->refresh()->activo)->toBeTrue();
});

test('desactivar no le quita la categoría a los productos que ya la usan', function () {
    $frenos = Categoria::firstWhere('nombre', 'Frenos');
    $producto = Producto::factory()->create(['fk_idCategoria' => $frenos->idCategoria]);

    $this->patch(route('administrador.configuracion.catalogos.estado', ['categorias', $frenos->idCategoria]))
        ->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'conservan'));
    expect($frenos->refresh()->activo)->toBeFalse()->and($producto->refresh()->fk_idCategoria)->toBe($frenos->idCategoria);
});

test('debe quedar al menos una marca activa', function () {
    Marca::where('nombre', '!=', 'Bosch')->update(['activo' => false]);
    $bosch = Marca::firstWhere('nombre', 'Bosch');

    $this->patch(route('administrador.configuracion.catalogos.estado', ['marcas', $bosch->idMarca]))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning');
    expect($bosch->refresh()->activo)->toBeTrue();
});

test('vehículos: marcas y modelos (sin repetir el modelo dentro de su marca)', function () {
    $this->post(route('administrador.configuracion.catalogos.store', 'vehiculos'), ['nombre' => 'Tesla'])->assertSessionHasNoErrors();
    $tesla = MarcaVehiculo::firstWhere('nombre', 'Tesla');

    $this->post(route('administrador.configuracion.catalogos.store', 'modelos'), ['nombre' => 'Rio', 'marcaVehiculo' => $tesla->idMarcaVehiculo])
        ->assertRedirect(route('administrador.configuracion.catalogos', ['ver' => 'vehiculos', 'marca' => $tesla->idMarcaVehiculo]));
    $this->post(route('administrador.configuracion.catalogos.store', 'modelos'), ['nombre' => 'Rio', 'marcaVehiculo' => $tesla->idMarcaVehiculo])
        ->assertSessionHasErrorsIn('catalogo', 'nombre');
    // Mismo nombre en otra marca sí se puede
    $nissan = MarcaVehiculo::firstWhere('nombre', 'Nissan');
    $this->post(route('administrador.configuracion.catalogos.store', 'modelos'), ['nombre' => 'Rio', 'marcaVehiculo' => $nissan->idMarcaVehiculo])->assertSessionHasNoErrors();
    // Sin marca, no
    $this->post(route('administrador.configuracion.catalogos.store', 'modelos'), ['nombre' => 'Soul'])->assertSessionHasErrorsIn('catalogo', 'marcaVehiculo');

    $rio = ModeloVehiculo::where('fk_idMarcaVehiculo', $tesla->idMarcaVehiculo)->firstWhere('nombre', 'Rio');
    $this->put(route('administrador.configuracion.catalogos.update', ['modelos', $rio->idModeloVehiculo]), ['nombre' => 'Rio Sedán'])->assertSessionHasNoErrors();
    expect($rio->refresh()->nombre)->toBe('Rio Sedán');

    $this->get(route('administrador.configuracion.catalogos', ['ver' => 'vehiculos', 'marca' => $tesla->idMarcaVehiculo]))->assertSee('Modelos de Tesla')->assertSee('Rio Sedán');

    // Desactivar la marca: sus modelos dejan de salir al registrar productos
    $this->patch(route('administrador.configuracion.catalogos.estado', ['vehiculos', $tesla->idMarcaVehiculo]));
    expect(MarcaVehiculo::activas()->pluck('nombre'))->not->toContain('Tesla');
});

test('sólo el administrador entra a los catálogos', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create());
    $this->get(route('gerente.configuracion.catalogos'))->assertRedirect();
    $this->post(route('gerente.configuracion.catalogos.store', 'categorias'), ['nombre' => 'Intrusa'])->assertRedirect();
    expect(Categoria::where('nombre', 'Intrusa')->exists())->toBeFalse();

    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create());
    $this->get('/administrador/configuracion/catalogos')->assertRedirect();
});

test('motivos: cada tipo con su lista; agregar, editar, desactivar y dejar al menos uno', function () {
    $this->get(route('administrador.configuracion.catalogos', ['ver' => 'motivos']))->assertOk()
        ->assertSee('Motivos (')->assertSee('Devolución')->assertSee('Agregar motivo de devolución');
    $this->get(route('administrador.configuracion.catalogos', ['ver' => 'motivos', 'tipo' => 'INCIDENCIA']))->assertSee('Agregar motivo de incidencia');

    $this->post(route('administrador.configuracion.catalogos.store', 'motivos'), ['tipo' => 'DEVOLUCION', 'nombre' => 'Pieza equivocada'])
        ->assertSessionHasNoErrors()->assertRedirect(route('administrador.configuracion.catalogos', ['ver' => 'motivos', 'tipo' => 'DEVOLUCION']));
    $nuevo = Motivo::where('categoriaMotivo', 'DEVOLUCION')->firstWhere('nombre', 'Pieza equivocada');
    expect(Motivo::de(Motivo::DEVOLUCION)->pluck('nombre'))->toContain('Pieza equivocada');

    // Repetido en la misma lista no; en otra lista sí
    $this->post(route('administrador.configuracion.catalogos.store', 'motivos'), ['tipo' => 'DEVOLUCION', 'nombre' => 'Pieza equivocada'])->assertSessionHasErrorsIn('catalogo', 'nombre');
    $this->post(route('administrador.configuracion.catalogos.store', 'motivos'), ['tipo' => 'AJUSTE', 'nombre' => 'Pieza equivocada'])->assertSessionHasNoErrors();
    // Un tipo que no existe
    $this->post(route('administrador.configuracion.catalogos.store', 'motivos'), ['tipo' => 'INVENTADO', 'nombre' => 'X'])->assertNotFound();

    $this->put(route('administrador.configuracion.catalogos.update', ['motivos', $nuevo->idMotivo]), ['nombre' => 'Pieza que no era'])->assertSessionHasNoErrors();
    expect($nuevo->refresh()->nombre)->toBe('Pieza que no era');

    $this->patch(route('administrador.configuracion.catalogos.estado', ['motivos', $nuevo->idMotivo]));
    expect(Motivo::de(Motivo::DEVOLUCION)->pluck('nombre'))->not->toContain('Pieza que no era');

    // Debe quedar al menos uno activo de cada tipo
    Motivo::where('categoriaMotivo', 'INCIDENCIA')->where('idMotivo', '!=', Motivo::de(Motivo::INCIDENCIA)->value('idMotivo'))->update(['activo' => false]);
    $ultimo = Motivo::de(Motivo::INCIDENCIA)->first();
    $this->patch(route('administrador.configuracion.catalogos.estado', ['motivos', $ultimo->idMotivo]))->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning');
    expect($ultimo->refresh()->activo)->toBeTrue();
});
