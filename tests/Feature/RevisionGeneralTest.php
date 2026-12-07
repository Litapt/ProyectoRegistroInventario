<?php

/*
    Arreglos de la revisión general del proyecto (parte 20).
*/

use App\Models\Configuracion;
use App\Models\Motivo;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\UnidadMedida;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('si desactivan a un usuario con la sesión abierta, ya no entra ni a Mi perfil', function () {
    $cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    $this->actingAs($cajero)->get(route('perfil'))->assertOk();

    $cajero->forceFill(['activo' => false])->save();

    $this->get(route('perfil'))->assertRedirect(route('login'));
    $this->assertGuest();
    $this->get(route('ayuda'))->assertRedirect(route('login'));
});

test('el administrador que cambia su propia contraseña en Usuarios no se queda sin sesión', function () {
    config(['session.driver' => 'database']);
    $admin = Trabajador::factory()->administrador()->create([
        'nombres' => 'Ana', 'apellidoPaterno' => 'Ruiz', 'RFC' => 'RUAA900101AB1',
        'correoElectronico' => 'ana@prueba.mx', 'telefono' => '6131234567',
    ]);
    DB::table('sessions')->insert([
        'id' => 'otra-computadora', 'user_id' => $admin->idTrabajador, 'ip_address' => '1.1.1.1',
        'user_agent' => 'prueba', 'payload' => '', 'last_activity' => now()->getTimestamp(),
    ]);

    $this->actingAs($admin)->put(route('administrador.usuarios.update', $admin), [
        'nombres' => 'Ana', 'apellidoPaterno' => 'Ruiz', 'rfc' => 'RUAA900101AB1', 'correo' => 'ana@prueba.mx',
        'telefono' => '6131234567', 'rol' => $admin->fk_idRol,
        'contrasena' => 'Nueva2026', 'contrasena_confirmation' => 'Nueva2026',
    ])->assertSessionHasNoErrors();

    // La sesión de la otra computadora se cerró; él sigue adentro
    expect(DB::table('sessions')->where('id', 'otra-computadora')->exists())->toBeFalse();
    $this->get(route('administrador.usuarios.index'))->assertOk();
});

test('no se registra una incidencia de un producto desactivado', function () {
    $admin = Trabajador::factory()->administrador()->create();
    $producto = Producto::factory()->desactivado()->create();
    $tipo = Motivo::de(Motivo::INCIDENCIA)->first();

    $this->actingAs($admin)->post(route('administrador.alertas.incidencias.store'), [
        'producto' => $producto->idProducto, 'tipo' => $tipo->idMotivo, 'cantidad' => 1,
        'prioridad' => 'ALTA', 'descripcion' => 'Llegó roto de fábrica',
    ])->assertSessionHasErrorsIn('registrar', 'producto');

    expect(Solicitud::where('tipoSolicitud', Solicitud::INCIDENCIA)->count())->toBe(0);
});

test('la configuración se lee una vez por página pero al guardarla se ve el valor nuevo', function () {
    Configuracion::guardar('iva', '16');
    expect(Configuracion::valor('iva'))->toBe('16');

    Configuracion::guardar('iva', '8');
    expect(Configuracion::valor('iva'))->toBe('8');
});

test('la unidad se muestra aunque no se haya cargado la relación', function () {
    $juego = UnidadMedida::where('nombre', 'Juego')->first();
    $producto = Producto::factory()->create(['fk_idUnidadMedida' => $juego->idUnidadMedida, 'existencia' => 3]);

    $leido = Producto::find($producto->idProducto);   // sin ->with('unidad')
    expect($leido->conUnidad(3))->toBe('3 jgo')
        ->and($leido->relationLoaded('unidad'))->toBeFalse();
});

test('los mensajes de existencias dicen la unidad', function () {
    $admin = Trabajador::factory()->administrador()->create();
    $juego = UnidadMedida::where('nombre', 'Juego')->first();
    $producto = Producto::factory()->create(['fk_idUnidadMedida' => $juego->idUnidadMedida, 'existencia' => 2]);
    $motivo = Motivo::de(Motivo::AJUSTE)->first();

    $this->actingAs($admin)->post(route('administrador.productos.ajuste.store', $producto), [
        'tipo' => 'SALIDA', 'cantidad' => 5, 'motivo' => $motivo->idMotivo, 'especificacion' => 'Prueba',
    ])->assertSessionHasErrors(['cantidad' => 'Sólo hay 2 jgo; no puedes retirar más.']);

    $this->post(route('administrador.productos.ajuste.store', $producto), [
        'tipo' => 'ENTRADA', 'cantidad' => 1, 'motivo' => $motivo->idMotivo,
    ])->assertSessionHas('alerta', fn ($a) => str_contains($a[1], 'Entrada de 1 jgo registrada'));
});

test('las fotos vacías no llevan src (el navegador no vuelve a pedir la página)', function () {
    $admin = Trabajador::factory()->administrador()->create();

    $this->actingAs($admin)->get(route('administrador.productos.index'))->assertDontSee('src=""', false);
    $this->get(route('perfil'))->assertDontSee('src=""', false);
});

test('la Ayuda del gerente no le enseña pantallas que no puede abrir', function () {
    $gerente = Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create();

    $this->actingAs($gerente)->get(route('ayuda'))
        ->assertOk()
        ->assertDontSee('Administrar catálogos')
        ->assertDontSee('Dar de alta a un trabajador')
        ->assertSee('Buscar un producto');
});

test('la Ayuda del cajero y del vendedor explica «Consultar productos»', function (string $rol) {
    $this->actingAs(Trabajador::factory()->conRol($rol)->create())
        ->get(route('ayuda'))->assertOk()->assertSee('Consultar un producto')->assertSee('«pza», «jgo»', false);
})->with([Trabajador::ROL_CAJERO, Trabajador::ROL_VENDEDOR]);
