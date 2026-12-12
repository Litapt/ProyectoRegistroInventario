<?php

/*
    Pruebas automáticas de "una cuenta, un dispositivo a la vez" (parte 27):
    si alguien entra con una cuenta que ya estaba abierta en otro dispositivo, entra el nuevo
    y el otro sale al inicio de sesión con un aviso.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Http\Middleware\SesionUnica;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Trabajador::factory()->administrador()->create(['correoElectronico' => 'admin@prueba.mx']);
});

function entrar($test): void
{
    $test->post('/login', ['correoElectronico' => 'admin@prueba.mx', 'contrasena' => 'password'])
        ->assertRedirect(route('administrador.inicio'));
}

test('al entrar, la sesión queda marcada como la buena', function () {
    entrar($this);

    expect(session('sesionUnica'))->not->toBeNull()
        ->and(Cache::get('sesion-unica-' . $this->admin->idTrabajador))->toBe(session('sesionUnica'));
    $this->get(route('administrador.inicio'))->assertOk();
});

test('si la cuenta se abre en otro dispositivo, aquí se cierra con un aviso', function () {
    entrar($this);

    // Otro dispositivo inicia sesión con la misma cuenta (le toca otra marca)
    Cache::forever('sesion-unica-' . $this->admin->idTrabajador, 'marca-del-otro-dispositivo');

    $this->get(route('administrador.inicio'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('alerta', ['warning', SesionUnica::MENSAJE]);
    $this->assertGuest();
});

test('cada inicio de sesión invalida el "Recordarme" de los otros dispositivos', function () {
    entrar($this);
    $antes = $this->admin->refresh()->getRememberToken();

    $this->post(route('logout'));
    entrar($this);

    expect($this->admin->refresh()->getRememberToken())->not->toBeNull()->not->toBe($antes);
});

test('si se limpió la caché (al actualizar RADE), la sesión sigue abierta', function () {
    entrar($this);
    Cache::flush();

    $this->get(route('administrador.inicio'))->assertOk();
    expect(Cache::get('sesion-unica-' . $this->admin->idTrabajador))->toBe(session('sesionUnica'));
});

test('una sesión vieja sin marca se cierra si la cuenta ya entró en otro dispositivo', function () {
    // Como una sesión abierta antes de esta parte: con usuario, pero sin marca
    $this->actingAs($this->admin);
    Cache::forever('sesion-unica-' . $this->admin->idTrabajador, 'marca-del-celular');

    $this->get(route('administrador.inicio'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('alerta', ['warning', SesionUnica::MENSAJE]);
});
