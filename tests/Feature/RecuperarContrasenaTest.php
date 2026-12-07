<?php

/*
    Pruebas de "¿Olvidaste tu contraseña?" (correo → código → nueva contraseña).
    Los correos no salen: Mail::fake() los guarda para revisarlos.
*/

use App\Mail\CorreoCodigoRecuperacion;
use App\Models\Bitacora;
use App\Models\Trabajador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(fn () => Mail::fake());

/* Pide el código para $correo y regresa el código que se mandó (null si no se mandó) */
function pedirCodigoRecuperacion($prueba, string $correo): ?string
{
    $prueba->post(route('recuperar.enviar'), ['correoElectronico' => $correo])
        ->assertRedirect(route('recuperar.codigo'));

    $codigo = null;
    Mail::assertSent(CorreoCodigoRecuperacion::class, function ($correoMandado) use (&$codigo) {
        $codigo = $correoMandado->codigo;

        return true;
    });

    return $codigo;
}

test('el inicio de sesión lleva a «¿Olvidaste tu contraseña?»', function () {
    $this->get('/')->assertOk()->assertSee(route('recuperar.correo'));

    $this->get(route('recuperar.correo'))
        ->assertOk()
        ->assertSee('Paso 1 de 3')
        ->assertSee('Enviar código')
        ->assertSee('Volver a iniciar sesión');
});

test('el flujo completo cambia la contraseña y se puede entrar con la nueva', function () {
    $trabajador = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);

    $codigo = pedirCodigoRecuperacion($this, 'ana@tienda.mx');
    expect($codigo)->toMatch('/^\d{7}$/');
    Mail::assertSent(CorreoCodigoRecuperacion::class, fn ($m) => $m->hasTo('ana@tienda.mx'));

    $this->get(route('recuperar.codigo'))->assertOk()->assertSee('Paso 2 de 3')->assertSee('ana@tienda.mx');

    $this->post(route('recuperar.verificar'), ['codigo' => $codigo])->assertRedirect(route('recuperar.nueva'));
    $this->get(route('recuperar.nueva'))->assertOk()->assertSee('Paso 3 de 3');

    $this->put(route('recuperar.guardar'), ['contrasena' => 'Nueva2026', 'contrasena_confirmation' => 'Nueva2026'])
        ->assertRedirect(route('recuperar.listo'));
    $this->followRedirects($this->get(route('recuperar.listo')))->assertSee('¡Contraseña actualizada!');

    expect(Hash::check('Nueva2026', $trabajador->refresh()->hashContrasena))->toBeTrue();
    expect(Bitacora::where('tabla', 'trabajadores')->where('idRegistro', $trabajador->idTrabajador)->exists())->toBeTrue();

    $this->post('/login', ['correoElectronico' => 'ana@tienda.mx', 'contrasena' => 'Nueva2026'])
        ->assertRedirect(route('cajero.inicio'));
});

test('el código sólo sirve una vez', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    $codigo = pedirCodigoRecuperacion($this, 'ana@tienda.mx');

    $this->post(route('recuperar.verificar'), ['codigo' => $codigo])->assertRedirect(route('recuperar.nueva'));
    $this->post(route('recuperar.verificar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
});

test('un código equivocado no deja pasar y a los 5 errores deja de servir', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    $codigo = pedirCodigoRecuperacion($this, 'ana@tienda.mx');
    $malo = $codigo === '0000000' ? '1111111' : '0000000';

    for ($i = 0; $i < 5; $i++) {
        $this->from(route('recuperar.codigo'))->post(route('recuperar.verificar'), ['codigo' => $malo])
            ->assertSessionHasErrors('codigo');
    }

    // Ya ni el correcto sirve: hay que pedir otro
    $this->post(route('recuperar.verificar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
    $this->get(route('recuperar.nueva'))->assertRedirect(route('recuperar.correo'));
});

test('el código vence a los 10 minutos', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    $codigo = pedirCodigoRecuperacion($this, 'ana@tienda.mx');

    $this->travel(11)->minutes();

    $this->post(route('recuperar.verificar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
});

test('un correo que no existe se ve igual pero no manda nada', function () {
    $this->post(route('recuperar.enviar'), ['correoElectronico' => 'nadie@tienda.mx'])
        ->assertRedirect(route('recuperar.codigo'));

    $this->get(route('recuperar.codigo'))->assertOk()->assertSee('nadie@tienda.mx');
    Mail::assertNothingSent();

    $this->post(route('recuperar.verificar'), ['codigo' => '1234567'])->assertSessionHasErrors('codigo');
});

test('a un usuario inactivo no se le manda código', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'baja@tienda.mx', 'activo' => false]);

    $this->post(route('recuperar.enviar'), ['correoElectronico' => 'baja@tienda.mx'])
        ->assertRedirect(route('recuperar.codigo'));
    Mail::assertNothingSent();
});

test('no se puede saltar al paso 3 sin poner el código', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    pedirCodigoRecuperacion($this, 'ana@tienda.mx');

    $this->get(route('recuperar.nueva'))->assertRedirect(route('recuperar.correo'));
    $this->put(route('recuperar.guardar'), ['contrasena' => 'Nueva2026', 'contrasena_confirmation' => 'Nueva2026'])
        ->assertRedirect(route('recuperar.correo'));
    $this->get(route('recuperar.listo'))->assertRedirect(route('login'));
});

test('la nueva contraseña debe cumplir las reglas y ser distinta a la anterior', function (array $datos) {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    $codigo = pedirCodigoRecuperacion($this, 'ana@tienda.mx');
    $this->post(route('recuperar.verificar'), ['codigo' => $codigo]);

    $this->from(route('recuperar.nueva'))->put(route('recuperar.guardar'), $datos)
        ->assertRedirect(route('recuperar.nueva'))
        ->assertSessionHasErrors('contrasena');
})->with([
    'corta' => [['contrasena' => 'Ab1', 'contrasena_confirmation' => 'Ab1']],
    'sin mayúscula' => [['contrasena' => 'nueva2026', 'contrasena_confirmation' => 'nueva2026']],
    'sin número' => [['contrasena' => 'NuevaClave', 'contrasena_confirmation' => 'NuevaClave']],
    'no coinciden' => [['contrasena' => 'Nueva2026', 'contrasena_confirmation' => 'Nueva2027']],
    'igual a la anterior' => [['contrasena' => 'password', 'contrasena_confirmation' => 'password']],
]);

test('reenviar espera 45 segundos y el código anterior deja de servir', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    $primero = pedirCodigoRecuperacion($this, 'ana@tienda.mx');

    $this->post(route('recuperar.reenviar'))->assertRedirect(route('recuperar.codigo'));
    Mail::assertSentCount(1);   // todavía no pasan los 45 segundos

    $this->travel(46)->seconds();
    $this->post(route('recuperar.reenviar'))->assertRedirect(route('recuperar.codigo'));
    Mail::assertSentCount(2);

    $segundo = Mail::sent(CorreoCodigoRecuperacion::class)->last()->codigo;
    if ($primero !== $segundo) {
        $this->post(route('recuperar.verificar'), ['codigo' => $primero])->assertSessionHasErrors('codigo');
    }
    $this->post(route('recuperar.verificar'), ['codigo' => $segundo])->assertRedirect(route('recuperar.nueva'));
});

test('cambiar la contraseña cierra la sesión que tenía abierta en otro lado', function () {
    $trabajador = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    \Illuminate\Support\Facades\DB::table('sessions')->insert([
        'id' => 'sesion-vieja', 'user_id' => $trabajador->idTrabajador, 'ip_address' => '1.1.1.1',
        'user_agent' => 'prueba', 'payload' => '', 'last_activity' => now()->getTimestamp(),
    ]);
    config(['session.driver' => 'database']);

    $codigo = pedirCodigoRecuperacion($this, 'ana@tienda.mx');
    $this->post(route('recuperar.verificar'), ['codigo' => $codigo]);
    $this->put(route('recuperar.guardar'), ['contrasena' => 'Nueva2026', 'contrasena_confirmation' => 'Nueva2026']);

    expect(\Illuminate\Support\Facades\DB::table('sessions')->where('id', 'sesion-vieja')->exists())->toBeFalse();
});

test('si el correo no se puede mandar avisa en vez de quedarse esperando', function () {
    Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create(['correoElectronico' => 'ana@tienda.mx']);
    Mail::shouldReceive('to')->andThrow(new RuntimeException('Sin servidor de correo'));

    $this->post(route('recuperar.enviar'), ['correoElectronico' => 'ana@tienda.mx'])
        ->assertRedirect(route('recuperar.correo'))
        ->assertSessionHas('alerta');
    $this->get(route('recuperar.codigo'))->assertRedirect(route('recuperar.correo'));
});

test('quien ya inició sesión no entra a recuperar contraseña', function () {
    $this->actingAs(Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create())
        ->get(route('recuperar.correo'))
        ->assertRedirect();
});
