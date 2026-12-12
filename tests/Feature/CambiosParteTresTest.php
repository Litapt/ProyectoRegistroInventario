<?php

/*
    Pruebas automáticas de la parte 28 (cambios del sistema, parte tres):
    · Registrar usuario: botón "Generar contraseña" y el ojo para ver lo que se escribe;
    · Inicio del administrador y del gerente: las tarjetas de arriba llevan a su pantalla.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Producto;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('la ventana de usuario tiene "Generar contraseña" y el ojo en las dos casillas', function () {
    $this->actingAs(Trabajador::factory()->administrador()->create())
        ->get(route('administrador.usuarios.index'))->assertOk()
        ->assertSee('data-generar-contrasena="usuarioContrasena,usuarioContrasenaConfirmar"', false)
        ->assertSee('data-ver-contrasena="usuarioContrasena"', false)
        ->assertSee('data-ver-contrasena="usuarioContrasenaConfirmar"', false)
        ->assertSee('javascript/contrasenas.js', false);
});

test('una contraseña como las que genera el botón se acepta al registrar', function () {
    $this->actingAs(Trabajador::factory()->administrador()->create())
        ->post(route('administrador.usuarios.store'), [
            'nombres' => 'Ana', 'apellidoPaterno' => 'Ruiz', 'rfc' => 'RUAA900101AB1', 'correo' => 'ana@prueba.mx',
            'rol' => \App\Models\Rol::idDe(Trabajador::ROL_CAJERO),
            'contrasena' => 'Zr!A8-NK4ap3', 'contrasena_confirmation' => 'Zr!A8-NK4ap3',
        ])->assertSessionHasNoErrors();

    $this->post(route('logout'));
    $this->post('/login', ['correoElectronico' => 'ana@prueba.mx', 'contrasena' => 'Zr!A8-NK4ap3'])
        ->assertRedirect(route('cajero.inicio'));
});

test('las tarjetas del inicio llevan a Ventas del día, Productos y Productos agotados', function () {
    $hoy = now()->format('Y-m-d');

    $this->actingAs(Trabajador::factory()->administrador()->create())
        ->get(route('administrador.inicio'))->assertOk()
        ->assertSee('href="' . e(route('administrador.ventas.consultar', ['desde' => $hoy, 'hasta' => $hoy])) . '"', false)
        ->assertSee('href="' . e(route('administrador.productos.index')) . '"', false)
        ->assertSee('href="' . e(route('administrador.productos.index', ['estado' => Producto::ESTADO_AGOTADO])) . '"', false);
});

test('el gerente también tiene las tarjetas con enlace', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create())
        ->get(route('gerente.inicio'))->assertOk()
        ->assertSee('href="' . e(route('gerente.productos.index', ['estado' => Producto::ESTADO_AGOTADO])) . '"', false);
});

test('al ver otro día, las ventas llevan a ese día', function () {
    $ayer = now()->subDay()->format('Y-m-d');

    $this->actingAs(Trabajador::factory()->administrador()->create())
        ->get(route('administrador.inicio', ['dia' => $ayer]))->assertOk()
        ->assertSee('href="' . e(route('administrador.ventas.consultar', ['desde' => $ayer, 'hasta' => $ayer])) . '"', false);
});
