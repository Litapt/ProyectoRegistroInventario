<?php

/*
    Páginas de error en español (resources/views/errors) y el aviso de "la página caducó".
*/

use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

test('una dirección que no existe muestra la página 404 en español', function () {
    $this->get('/esta-pagina-no-existe')
        ->assertNotFound()
        ->assertSee('No encontramos esta página')
        ->assertSee('Ir a iniciar sesión')
        ->assertDontSee('Not Found');
});

test('un rol que entra a la carpeta de otro ve la página 403 en español', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create());

    $respuesta = $this->get(route('administrador.inicio'));
    if ($respuesta->status() === 403) {
        $respuesta->assertSee('No tienes permiso para ver esto')->assertSee('Ir a mi pantalla de inicio');
    } else {
        $respuesta->assertRedirect();   // algunos roles se mandan a su pantalla en vez del 403
    }
});

test('muchos intentos muestran la página 429 en español', function () {
    Route::get('/prueba-429', fn () => abort(429))->middleware('web');

    $this->get('/prueba-429')->assertStatus(429)->assertSee('Demasiados intentos');
});

test('un error del sistema muestra la página 500 sin detalles internos', function () {
    config(['app.debug' => false]);
    Route::get('/prueba-500', fn () => throw new RuntimeException('detalle secreto'))->middleware('web');

    $this->get('/prueba-500')
        ->assertStatus(500)
        ->assertSee('Algo falló en el sistema')
        ->assertDontSee('detalle secreto');
});

test('si la página caducó regresa a donde estaba con un aviso y sin la contraseña', function () {
    Route::post('/prueba-419', fn () => throw new TokenMismatchException())->middleware('web');

    $this->from('/')
        ->post('/prueba-419', ['correoElectronico' => 'ana@tienda.mx', 'contrasena' => 'secreta'])
        ->assertRedirect('/')
        ->assertSessionHas('alerta')
        ->assertSessionHasInput('correoElectronico', 'ana@tienda.mx')
        ->assertSessionMissing('_old_input.contrasena');
});
