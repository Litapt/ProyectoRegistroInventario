<?php

/*
    Pruebas automáticas de la página "Ayuda": cada rol ve sus guías, las preguntas de todos y a
    quién acudir (gerentes y administradores activos).
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('cada rol ve sus guías y las preguntas de todos', function (string $rol, string $suya, string $ajena) {
    $this->actingAs(Trabajador::factory()->conRol($rol)->create());

    $this->get(route('ayuda'))->assertOk()
        ->assertSee('Guías paso a paso')->assertSee($suya)->assertDontSee($ajena)
        ->assertSee('¿Cómo cambio mi contraseña o mi foto?')
        ->assertSee(route('ayuda'), false);
})->with([
    'administrador' => [Trabajador::ROL_ADMINISTRADOR, 'Dar de alta a un trabajador', 'Corte de caja'],
    'gerente' => [Trabajador::ROL_GERENTE, 'Autorizar en la pantalla de otro trabajador', 'Dar de alta a un trabajador'],
    'cajero' => [Trabajador::ROL_CAJERO, 'Corte de caja', 'Surtir un pedido'],
    'vendedor' => [Trabajador::ROL_VENDEDOR, 'Mandar al almacén', 'Corte de caja'],
    'almacenista' => [Trabajador::ROL_ALMACENISTA, 'Surtir un pedido', 'Corte de caja'],
]);

test('muestra a quién acudir: gerentes y administradores activos', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['nombres' => 'Gera', 'apellidoPaterno' => 'Lugo', 'telefono' => '6131112299']);
    Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['nombres' => 'Baja', 'apellidoPaterno' => 'Inactiva', 'activo' => false]);
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['nombres' => 'Otro', 'apellidoPaterno' => 'Cajero']);
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_ALMACENISTA)->create());

    $this->get(route('ayuda'))->assertSee('¿Necesitas a alguien?')->assertSee('Gera Lugo')->assertSee('6131112299')
        ->assertDontSee('Baja Inactiva')->assertDontSee('Otro Cajero');
});

test('sin sesión pide entrar', function () {
    $this->get(route('ayuda'))->assertRedirect();
});
