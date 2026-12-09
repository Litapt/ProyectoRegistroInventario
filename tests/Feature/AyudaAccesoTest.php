<?php

/*
    Pruebas automáticas del botón "Ayuda" de la pantalla de inicio de sesión.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('el botón Ayuda del inicio de sesión lleva a la ayuda para entrar', function () {
    $this->get(route('login'))->assertOk()
        ->assertSee(route('ayuda.acceso'), false);
});

test('la ayuda para entrar se ve sin iniciar sesión', function () {
    $this->get(route('ayuda.acceso'))->assertOk()
        ->assertSee('Ayuda para entrar')
        ->assertSee('Olvidé mi contraseña')
        ->assertSee(route('recuperar.correo'), false)
        ->assertSee(route('login'), false);
});

test('con la sesión iniciada manda a su pantalla', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create());

    $this->get(route('ayuda.acceso'))->assertRedirect();
});
