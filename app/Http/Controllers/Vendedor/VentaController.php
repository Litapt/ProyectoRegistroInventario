<?php

namespace App\Http\Controllers\Vendedor;

use App\Http\Controllers\Cajero\VentaController as VentasDelCajero;

/*
    Cotizaciones del VENDEDOR. Mismas reglas que el cajero (Cajero\VentaController):
    las hace sin permiso; con descuento, las autoriza un gerente o administrador;
    sólo ve y reimprime las suyas. Al guardar, regresa a "Registrar pedido".
*/
class VentaController extends VentasDelCajero
{
    protected const VISTA_COTIZACIONES = 'vendedor.cotizaciones';
    protected const DESPUES_DE_COTIZAR = 'vendedor.pedidos.create';
}
