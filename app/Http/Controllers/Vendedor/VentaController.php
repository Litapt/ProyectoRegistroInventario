<?php

namespace App\Http\Controllers\Vendedor;

use App\Http\Controllers\Cajero\VentaController as VentasDelCajero;

/*
    Cotizaciones del VENDEDOR. Mismas reglas que el cajero (Cajero\VentaController):
    las hace sin permiso; con descuento, las autoriza un gerente o administrador;
    sólo ve y reimprime las suyas. Se hacen en su pantalla "Cotizar" y al guardar regresa ahí.
*/
class VentaController extends VentasDelCajero
{
    protected const VISTA_COTIZACIONES = 'vendedor.cotizaciones';
    protected const VISTA_COTIZAR = 'vendedor.cotizar';
    protected const DESPUES_DE_COTIZAR = 'vendedor.ventas.cotizar';
}
