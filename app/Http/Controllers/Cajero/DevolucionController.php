<?php

namespace App\Http\Controllers\Cajero;

use App\Http\Controllers\Administrador\DevolucionVentaController as DevolucionesDelAdministrador;
use App\Models\Solicitud;
use App\Models\Venta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
    Comprobantes de devolución del cajero (ruta cajero.ventas.devolucion.comprobante).
    El cajero YA NO hace devoluciones directas (cambios del sistema): sólo termina las que manda el
    vendedor (Cajero\DevolucionPendienteController). Por eso store() ya no tiene ruta; se queda por si
    se vuelve a necesitar.
*/
class DevolucionController extends DevolucionesDelAdministrador
{
    public function store(Request $request, Venta $venta): RedirectResponse
    {
        VentaController::revisarQueSeaSuya($venta, $request);

        return parent::store($request, $venta);
    }

    public function comprobante(Solicitud $solicitud): View
    {
        abort_unless($solicitud->venta, 404);
        // También las devoluciones de los vendedores que ESTE cajero terminó (aunque la venta no sea suya)
        if ((int) ($solicitud->datosPropuestos['cajero'] ?? 0) !== (int) request()->user()->idTrabajador) {
            VentaController::revisarQueSeaSuya($solicitud->venta, request());
        }

        return parent::comprobante($solicitud);
    }
}
