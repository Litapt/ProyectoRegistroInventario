<?php

/*
    Pruebas automáticas del teléfono de los clientes (parte 25):
    obligatorio, de 10 dígitos, se guarda como "(612) 123-4567" y no se puede repetir.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Cliente;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Trabajador::factory()->conRol(Trabajador::ROL_ADMINISTRADOR)
        ->create(['correoElectronico' => 'jefe@prueba.mx']);
});

function autorizacionTelefono(): array
{
    return ['correo_autoriza' => 'jefe@prueba.mx', 'contrasena_autoriza' => 'password'];
}

test('el teléfono se guarda como (612) 123-4567 aunque lo escriban de otra forma', function () {
    $this->actingAs($this->admin)->post(route('administrador.clientes.store'), ['nombre' => 'María López', 'telefono' => '612 123 4567'])
        ->assertSessionHasNoErrors();

    expect(Cliente::first()->telefono)->toBe('(612) 123-4567');
});

test('el teléfono es obligatorio y debe tener 10 dígitos', function () {
    foreach (['', '612 123 456', '52 612 123 4567', 'seis uno dos'] as $telefono) {
        $this->actingAs($this->admin)->post(route('administrador.clientes.store'), ['nombre' => 'María López', 'telefono' => $telefono])
            ->assertSessionHasErrors('telefono');
    }

    expect(Cliente::count())->toBe(0);
});

test('no se puede registrar otro cliente con el mismo teléfono, aunque esté escrito distinto', function () {
    Cliente::factory()->create(['nombres' => 'María López', 'telefono' => '612 123 4567']);

    $this->actingAs($this->admin)->post(route('administrador.clientes.store'), ['nombre' => 'Otra María', 'telefono' => '(612) 123-4567'])
        ->assertSessionHasErrors(['telefono' => 'Ese teléfono ya es del cliente «María López» (CLI-00001).']);

    expect(Cliente::count())->toBe(1);
});

test('si el cliente con ese teléfono está desactivado, avisa que lo reactiven', function () {
    Cliente::factory()->create(['nombres' => 'Jorge Ruiz', 'telefono' => '6129990000', 'activo' => false]);

    $this->actingAs($this->admin)->post(route('administrador.clientes.store'), ['nombre' => 'Jorge Ruiz', 'telefono' => '612 999 0000'])
        ->assertSessionHasErrors('telefono');

    expect(session('errors')->first('telefono'))->toContain('reactívalo');
});

test('al editar se puede dejar el mismo teléfono, pero no tomar el de otro cliente', function () {
    $maria = Cliente::factory()->create(['nombres' => 'María López', 'telefono' => '612 123 4567']);
    Cliente::factory()->create(['nombres' => 'Jorge Ruiz', 'telefono' => '612 999 0000']);

    $this->actingAs($this->admin)->put(route('administrador.clientes.update', $maria),
        ['nombre' => 'María López', 'telefono' => '6121234567'] + autorizacionTelefono())
        ->assertSessionHasNoErrors();
    expect($maria->refresh()->telefono)->toBe('(612) 123-4567');

    $this->actingAs($this->admin)->put(route('administrador.clientes.update', $maria),
        ['nombre' => 'María López', 'telefono' => '612 999 0000'] + autorizacionTelefono())
        ->assertSessionHasErrors('telefono');
});

test('el registro rápido de la venta también revisa el teléfono repetido', function () {
    Cliente::factory()->create(['nombres' => 'María López', 'telefono' => '(612) 123-4567']);

    $this->actingAs($this->admin)->postJson(route('administrador.clientes.store'), ['nombre' => 'Otra', 'telefono' => '6121234567'])
        ->assertStatus(422);
});

test('se puede buscar un cliente por sus números aunque esté guardado con paréntesis', function () {
    Cliente::factory()->create(['nombres' => 'María López', 'telefono' => '(612) 123-4567']);

    expect(Cliente::buscar('6121234')->count())->toBe(1);
});

test('las ventanas de cliente tienen el formato de teléfono', function () {
    $this->actingAs($this->admin)->get(route('administrador.clientes.index'))->assertOk()
        ->assertSee('data-formato="telefono"', false)
        ->assertSee('placeholder="(612) 123-4567"', false);
});
