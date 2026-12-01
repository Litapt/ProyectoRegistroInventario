<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
    Desde ahora un pedido pasa por el ALMACÉN antes de la caja:
      vendedor → almacén (PENDIENTE) → "Entregar a caja" (SURTIDO) → caja lo cobra (CONVERTIDA).
    Los pedidos que YA estaban esperando en caja antes de este cambio se pasan a SURTIDO, para que
    la caja los siga viendo y cobrando como hasta hoy. No cambia la estructura de ninguna tabla
    (estadoPedido ya es texto) ni toca cotizaciones, ventas o inventario.

    Lo mismo en SQL (Workbench), si prefieres:

      UPDATE pedidos SET estadoPedido = 'SURTIDO'
      WHERE tipoPedido = 'PEDIDO' AND estadoPedido = 'PENDIENTE';
*/
return new class extends Migration
{
    public function up(): void
    {
        DB::table('pedidos')->where('tipoPedido', 'PEDIDO')->where('estadoPedido', 'PENDIENTE')
            ->update(['estadoPedido' => 'SURTIDO']);
    }

    public function down(): void
    {
        DB::table('pedidos')->where('tipoPedido', 'PEDIDO')->where('estadoPedido', 'SURTIDO')
            ->update(['estadoPedido' => 'PENDIENTE']);
    }
};
