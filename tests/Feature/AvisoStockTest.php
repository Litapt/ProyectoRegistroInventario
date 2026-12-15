<?php

/*
    Pruebas automáticas de los avisos de stock por CORREO (parte 34; Configuración → Notificaciones).
    Los correos no salen: Mail::fake() los guarda para revisarlos.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Mail\CorreoStockBajo;
use App\Models\Configuracion;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Venta;
use App\Support\AvisoStock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Configuracion::guardar('alertasStockBajo', '1');
    Configuracion::guardar('notificacionesCorreo', '1');
    Configuracion::guardar('correoNotificaciones', 'avisos@tienda.mx');

    $this->admin = Trabajador::factory()->administrador()->create();
    $this->cajero = Trabajador::factory()->conRol(Trabajador::ROL_CAJERO)->create();
    $this->tarjeta = MetodoPago::where('nombre', 'Tarjeta')->value('idMetodoPago');
    // Mínimo 10: con 12 piezas todavía está bien
    $this->balatas = Producto::factory()->create(['nombre' => 'Balatas', 'precioVentaActual' => 100, 'existencia' => 12, 'stockMinimo' => 10]);
    $this->filtro = Producto::factory()->create(['nombre' => 'Filtro de aceite', 'precioVentaActual' => 50, 'existencia' => 6, 'stockMinimo' => 5]);

    $this->actingAs($this->cajero)->post(route('cajero.turno.abrir'), ['billetes' => [500 => 2]]);
});

function venderEnCaja($test, array $piezas): void
{
    cobrarEnCaja($test, $piezas, ['metodoPago' => $test->tarjeta])->assertSessionHasNoErrors();
}

/* Los nombres de los productos que trae un correo */
function productosDelCorreo(CorreoStockBajo $correo): array
{
    return array_column($correo->productos, 'nombre');
}

test('al llegar a su mínimo llega UN correo; no se repite mientras siga abajo; al agotarse llega otro', function () {
    venderEnCaja($this, [$this->balatas->idProducto => 2]);   // 12 → 10: llegó a su mínimo
    Mail::assertSent(CorreoStockBajo::class, fn ($c) => $c->hasTo('avisos@tienda.mx')
        && productosDelCorreo($c) === ['Balatas'] && $c->productos[0]['agotado'] === false
        && $c->productos[0]['quedan'] === '10 pza' && !$c->esPrueba);
    Mail::assertSentCount(1);

    venderEnCaja($this, [$this->balatas->idProducto => 3]);   // 10 → 7: ya estaba abajo, no se repite
    Mail::assertSentCount(1);

    venderEnCaja($this, [$this->balatas->idProducto => 7]);   // 7 → 0: se agotó
    Mail::assertSentCount(2);
    Mail::assertSent(CorreoStockBajo::class, fn ($c) => productosDelCorreo($c) === ['Balatas'] && $c->productos[0]['agotado'] === true);
});

test('si en una venta bajan varios, van juntos en un solo correo (agotados primero)', function () {
    venderEnCaja($this, [$this->balatas->idProducto => 3, $this->filtro->idProducto => 6]);   // 12 → 9 y 6 → 0

    Mail::assertSentCount(1);
    Mail::assertSent(CorreoStockBajo::class, fn ($c) => productosDelCorreo($c) === ['Filtro de aceite', 'Balatas']
        && $c->productos[0]['agotado'] === true && $c->productos[1]['agotado'] === false);
});

test('una venta que no baja nada a su mínimo no manda correo', function () {
    venderEnCaja($this, [$this->balatas->idProducto => 1]);   // 12 → 11
    Mail::assertNothingSent();
});

test('si se repone arriba del mínimo y vuelve a bajar, vuelve a avisar', function () {
    venderEnCaja($this, [$this->balatas->idProducto => 2]);   // 12 → 10
    Mail::assertSentCount(1);

    $this->balatas->refresh()->forceFill(['existencia' => 30])->save();   // se repuso
    venderEnCaja($this, [$this->balatas->idProducto => 20]);   // 30 → 10
    Mail::assertSentCount(2);
});

test('subirle el mínimo a un producto que ya quedó abajo también avisa', function () {
    $this->actingAs($this->admin);
    $this->balatas->forceFill(['stockMinimo' => 15])->save();   // 12 ≤ 15
    $this->get(route('administrador.inicio'));                   // al terminar la petición sale el correo

    Mail::assertSent(CorreoStockBajo::class, fn ($c) => productosDelCorreo($c) === ['Balatas']);
});

test('no manda nada si las alertas o el correo están desactivados, o si el producto está inactivo', function () {
    Configuracion::guardar('notificacionesCorreo', '0');
    venderEnCaja($this, [$this->balatas->idProducto => 2]);
    Mail::assertNothingSent();

    Configuracion::guardar('notificacionesCorreo', '1');
    Configuracion::guardar('alertasStockBajo', '0');
    venderEnCaja($this, [$this->filtro->idProducto => 1]);   // 6 → 5
    Mail::assertNothingSent();

    Configuracion::guardar('alertasStockBajo', '1');
    $inactivo = Producto::factory()->create(['existencia' => 12, 'stockMinimo' => 10, 'activo' => false]);
    $inactivo->forceFill(['existencia' => 1])->save();
    $this->get(route('cajero.pedidos.index'));
    Mail::assertNothingSent();
});

test('si el correo no se puede mandar, la venta se registra igual', function () {
    Mail::shouldReceive('to')->andThrow(new RuntimeException('El servidor de correo no responde'));

    venderEnCaja($this, [$this->balatas->idProducto => 2]);

    expect(Venta::count())->toBe(1)->and($this->balatas->refresh()->existencia)->toBe(10);
});

test('el correo se arma con los productos, su ubicación y el enlace a Alertas', function () {
    $correo = new CorreoStockBajo(AvisoStock::renglones([$this->balatas->refresh()]));

    $correo->assertSeeInHtml('Balatas')->assertSeeInHtml('12 pza')->assertSeeInHtml('Ver Alertas de stock')
        ->assertSeeInHtml(route('administrador.alertas.index'));
    expect($correo->envelope()->subject)->toStartWith('Stock bajo: Balatas');
});

// ---------- Configuración ----------

test('«Mandar correo de prueba» manda los productos que hoy están en su mínimo', function () {
    $this->balatas->forceFill(['existencia' => 3])->save();
    $this->actingAs($this->admin);
    Mail::fake();   // sin el aviso automático de arriba

    $this->get(route('administrador.configuracion.index'))->assertSee('Mandar correo de prueba');
    $this->post(route('administrador.configuracion.notificaciones.prueba'))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success' && str_contains($a[1], 'avisos@tienda.mx'));

    Mail::assertSent(CorreoStockBajo::class, fn ($c) => $c->esPrueba && $c->hasTo('avisos@tienda.mx') && productosDelCorreo($c) === ['Balatas']);
});

test('sin activar o sin correo guardado, la prueba avisa qué falta y no manda nada', function () {
    Configuracion::guardar('notificacionesCorreo', '0');
    $this->actingAs($this->admin)->post(route('administrador.configuracion.notificaciones.prueba'))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning');
    Mail::assertNothingSent();
});

test('con las alertas desactivadas, el menú ya no cuenta los productos con stock bajo', function () {
    Producto::factory()->create(['existencia' => 1, 'stockMinimo' => 10]);
    $this->actingAs($this->admin);

    $this->get(route('administrador.inicio'))->assertSee('sidebar-contador', false);
    Configuracion::guardar('alertasStockBajo', '0');
    $this->get(route('administrador.inicio'))->assertDontSee('sidebar-contador', false);
    $this->get(route('administrador.alertas.index'))->assertSee('no se cuentan en el menú ni llegan por correo');
});
