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
