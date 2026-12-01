{{--
    Debajo del vendedor, en las listas de pedidos de la caja y de Ventas → Pedidos:
    si ya pasó por el almacén, quién lo entregó a caja y cuándo.
        @include('compartido.surtioPedido', ['pedido' => $pedido, 'entrega' => $surtio[$pedido->idPedido] ?? null])
--}}
@if ($entrega)
    <div class="cell-sub mt-1 text-nowrap">
        <span class="text-success" aria-hidden="true">✓</span>
        Surtió {{ $entrega->trabajador?->nombreCompleto() }} · {{ $entrega->fecha?->format('d/m h:i a') }}
    </div>
@elseif ($pedido->estadoPedido === \App\Models\Pedido::PENDIENTE)
    <div class="cell-sub mt-1 text-nowrap">En almacén: lo están surtiendo</div>
@elseif ($pedido->estadoPedido === \App\Models\Pedido::SURTIDO)
    {{-- Pedidos que ya esperaban en caja antes de que existiera el paso por el almacén --}}
    <div class="cell-sub mt-1 text-nowrap">Llegó a caja antes del paso por almacén</div>
@endif
