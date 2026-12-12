<?php

/*
    Pruebas automáticas de la parte 26 (cambios del sistema, parte dos):
    · plazo para devolver o cancelar (30 días, o lo que diga Configuración → Ventas);
    · "Debe $X" con el formato del Total en Consultar ventas;
    · "Consultar producto" sin texto muestra todos los activos (los agotados al final);
    · datos para transferencia (Configuración → Datos de la tienda) en la venta.
    El 15 % mínimo al pagar una parte está en CreditoYCotizacionesTest.
    php artisan test — usan una base de datos temporal; NO tocan tus datos reales.
*/

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\Venta;
use App\Support\RegistroVenta;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = Trabajador::factory()->administrador()->create(['correoElectronico' => 'admin@prueba.mx']);
    Trabajador::factory()->conRol(Trabajador::ROL_GERENTE)->create(['correoElectronico' => 'gerente@prueba.mx']);
    $this->efectivo = MetodoPago::where('nombre', 'Efectivo')->value('idMetodoPago');
    $this->balatas = Producto::factory()->create(['codigoInterno' => 'FR-BOS-001', 'nombre' => 'Balatas', 'precioVentaActual' => 1000, 'existencia' => 10]);
    $this->autoriza = ['correo_autoriza' => 'gerente@prueba.mx', 'contrasena_autoriza' => 'password'];
    $this->actingAs($this->admin);
});

/* Una venta de 1 pieza hecha hace $dias días */
function ventaDeHace($test, int $dias, array $cambios = []): Venta
{
    $venta = RegistroVenta::registrarVenta(array_merge([
        'cliente' => null, 'pedidos' => [$test->balatas->idProducto => 1], 'descuento' => 0,
        'metodoPago' => $test->efectivo, 'totalEsperado' => null,
    ], $cambios), $test->admin);
    $venta->forceFill(['fechaVenta' => now()->subDays($dias)])->save();

    return $venta->refresh();
}

function devolverUna($test): array
{
    return ['producto' => $test->balatas->idProducto, 'cantidad' => 1, 'regresaInventario' => '1',
        'motivo' => Motivo::de(Motivo::DEVOLUCION)->value('idMotivo')] + $test->autoriza;
}

function cancelarLa($test): array
{
    return ['motivo' => Motivo::de(Motivo::CANCELACION)->value('idMotivo')] + $test->autoriza;
}

// ---------- Plazo para devolver o cancelar ----------

test('dentro de los 30 días sí se puede devolver y cancelar', function () {
    $venta = ventaDeHace($this, 30);   // el día 30 todavía cuenta
    expect($venta->dentroDelPlazo())->toBeTrue();

    $this->from(route('administrador.ventas.consultar'))->post(route('administrador.ventas.devolucion', $venta), devolverUna($this))
        ->assertSessionHasNoErrors();
    $this->from(route('administrador.ventas.consultar'))->patch(route('administrador.ventas.cancelar', $venta), cancelarLa($this))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'success');
    expect($venta->refresh()->estaCancelada())->toBeTrue();
});

test('después de 30 días nadie puede devolver ni cancelar, tampoco el administrador', function () {
    $venta = ventaDeHace($this, 31);
    expect($venta->dentroDelPlazo())->toBeFalse();

    $this->from(route('administrador.ventas.consultar'))->post(route('administrador.ventas.devolucion', $venta), devolverUna($this))
        ->assertSessionHasErrors('devolucion');
    expect(Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->count())->toBe(0)
        ->and($this->balatas->refresh()->existencia)->toBe(9);

    $this->from(route('administrador.ventas.consultar'))->patch(route('administrador.ventas.cancelar', $venta), cancelarLa($this))
        ->assertSessionHas('alerta', fn ($a) => $a[0] === 'warning' && str_contains($a[1], 'ya no se puede devolver ni cancelar'));
    expect($venta->refresh()->estaCancelada())->toBeFalse();
});

test('fuera de plazo, los botones Devolución y Cancelar se ven deshabilitados', function () {
    $vieja = ventaDeHace($this, 40);

    $html = $this->get(route('administrador.ventas.consultar'))->assertOk()->getContent();
    expect($html)->toContain('Pasaron más de 30 días desde la venta')
        ->and(preg_match('/<button[^>]*disabled[^>]*title="Pasaron más de 30 días desde la venta"[^>]*\s+data-bs-target="#modalCancelarVenta"/s', $html))->toBe(1);
});

test('el administrador cambia los días en Configuración y se respetan', function () {
    $this->put(route('administrador.configuracion.ventas'), [
        'iva' => '16', 'formatoFolio' => \App\Support\Folios::FORMATOS_VENTA[0], 'metodosPago' => 'Efectivo, Tarjeta, Transferencia',
        'diasDevolucion' => '10',
    ])->assertSessionHasNoErrors();
    expect(Configuracion::valor('diasDevolucion'))->toBe('10');

    expect(ventaDeHace($this, 10)->dentroDelPlazo())->toBeTrue()
        ->and(ventaDeHace($this, 11)->dentroDelPlazo())->toBeFalse();

    $this->put(route('administrador.configuracion.ventas'), [
        'iva' => '16', 'formatoFolio' => \App\Support\Folios::FORMATOS_VENTA[0], 'metodosPago' => 'Efectivo, Tarjeta, Transferencia',
        'diasDevolucion' => '0',
    ])->assertSessionHasErrors('diasDevolucion', null, 'ventas');
});

test('el vendedor tampoco puede pedir devolución ni cancelación fuera de plazo', function () {
    $vendedor = Trabajador::factory()->conRol(Trabajador::ROL_VENDEDOR)->create();
    $venta = ventaDeHace($this, 31);
    $venta->forceFill(['fk_idTrabajador' => $vendedor->idTrabajador])->save();

    expect(fn () => \App\Support\SolicitudesVendedor::solicitarCancelacion($venta, Motivo::de(Motivo::CANCELACION)->value('idMotivo'), null, $vendedor))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(fn () => \App\Support\SolicitudesVendedor::solicitarDevolucion($venta, $this->balatas->idProducto, 1, Motivo::de(Motivo::DEVOLUCION)->value('idMotivo'), null, true, $vendedor))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
    expect(Solicitud::count())->toBe(0);
});

// ---------- Consultar ventas: "Debe" ----------

test('"Debe $X" se ve con el mismo formato que el Total', function () {
    $cliente = Cliente::factory()->create();
    RegistroVenta::registrarVenta([
        'cliente' => $cliente->idCliente, 'pedidos' => [$this->balatas->idProducto => 1], 'descuento' => 0,
        'metodoPago' => $this->efectivo, 'totalEsperado' => null, 'condicion' => 'CREDITO', 'pagoInicial' => 500.0,
    ], $this->admin);

    $this->get(route('administrador.ventas.consultar'))->assertOk()
        ->assertSee('<div class="text-nowrap fw-semibold text-dark">Debe $660.00</div>', false);
});

// ---------- Consultar producto: todos ----------

test('"Consultar producto" sin texto muestra todos los activos, los agotados al final', function () {
    Producto::factory()->create(['codigoInterno' => 'AGO-1', 'nombre' => 'Aceite agotado', 'existencia' => 0]);
    Producto::factory()->create(['codigoInterno' => 'BUJ-1', 'nombre' => 'Bujía', 'existencia' => 3]);
    Producto::factory()->desactivado()->create(['nombre' => 'Viejo']);

    $todos = collect($this->getJson(route('administrador.ventas.buscarProductos', ['q' => '']))->assertOk()->json());
    expect($todos->pluck('nombre')->all())->toBe(['Balatas', 'Bujía', 'Aceite agotado']);

    // Al escribir, la lista se reduce
    expect($this->getJson(route('administrador.ventas.buscarProductos', ['q' => 'Buj']))->json())->toHaveCount(1);
});

// ---------- Datos para transferencia ----------

test('los datos para transferencia se guardan en Configuración y aparecen en la venta', function () {
    $this->put(route('administrador.configuracion.tienda'), [
        'nombre' => 'Refaccionaria RADE', 'banco' => 'BBVA', 'titular' => 'Juan Pérez López', 'cuenta' => '0123 4567 89',
    ])->assertSessionHasNoErrors();
    \App\Support\Tienda::olvidar();

    $idTransferencia = MetodoPago::where('nombre', 'Transferencia')->value('idMetodoPago');
    $this->get(route('administrador.ventas.index'))->assertOk()
        ->assertSee('id="avisoTransferencia" data-metodo="' . $idTransferencia . '"', false)
        ->assertSee('BBVA')->assertSee('Juan Pérez López')->assertSee('0123 4567 89')
        ->assertSee('javascript/datosTransferencia.js', false);
});

test('el número de cuenta sólo acepta números', function () {
    $this->put(route('administrador.configuracion.tienda'), ['nombre' => 'RADE', 'cuenta' => 'abc123'])
        ->assertSessionHasErrors('cuenta', null, 'tienda');
});

test('sin datos para transferencia, avisa que los escriba el administrador', function () {
    $this->get(route('administrador.ventas.index'))->assertOk()
        ->assertSee('Todavía no hay datos para transferencia');
});
