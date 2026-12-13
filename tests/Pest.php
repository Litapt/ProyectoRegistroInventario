<?php

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Las pruebas de tests/Feature usan la clase Tests\TestCase.
|
*/

pest()->extend(Tests\TestCase::class)
    ->in('Feature');
/*
    El almacenista ya juntó las piezas y entregó el pedido a caja (PENDIENTE → SURTIDO).
    Para las pruebas de caja, que empiezan cuando el pedido ya llegó a caja.
*/
function entregadoACaja(\App\Models\Pedido $pedido): \App\Models\Pedido
{
    $pedido->forceFill(['estadoPedido' => \App\Models\Pedido::SURTIDO])->save();

    return $pedido;
}

/*
    Una venta "de caja" como se hace ahora (cambios del sistema, parte cinco): el cajero ya no vende directo.
    Un vendedor arma el pedido, el almacén lo entrega a caja y el cajero que está en $test lo cobra.
      cobrarEnCaja($this, [$idProducto => 2], ['metodoPago' => $idEfectivo, 'recibido' => '2320'])
    En $pago va lo que se manda al cobrar (metodoPago, recibido, condicion, pagoInicial, autorización…)
    y, si se quiere, 'cliente' (el cliente del pedido). totalEsperado es el total del pedido si no se da.
*/
function cobrarEnCaja($test, array $piezas, array $pago = []): \Illuminate\Testing\TestResponse
{
    $vendedor = \App\Models\Trabajador::factory()->conRol(\App\Models\Trabajador::ROL_VENDEDOR)->create();
    $pedido = entregadoACaja(\App\Support\RegistroVenta::guardarPedido([
        'cliente' => $pago['cliente'] ?? null, 'pedidos' => $piezas, 'descuento' => 0, 'totalEsperado' => null,
    ], $vendedor));
    unset($pago['cliente']);

    return $test->post(route('cajero.pedidos.pagar', $pedido), array_merge([
        'totalEsperado' => number_format((float) $pedido->total, 2, '.', ''),
    ], $pago));
}
