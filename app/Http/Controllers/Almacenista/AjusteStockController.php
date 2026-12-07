<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Administrador\AjusteStockController as AjusteAdministrador;
use App\Models\AjusteInventario;
use App\Models\Producto;
use App\Support\Autorizacion;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
    "Registrar ajuste de stock" del almacenista (Figma). La misma pantalla y el mismo código del
    administrador, con una diferencia:
      - ENTRADA (llegó mercancía): se aplica de inmediato;
      - EGRESO (salen piezas): en la ventana de confirmación pide el correo y la contraseña de un
        gerente o administrador. Sin eso no se resta nada.
    "elegir": la pantalla del botón "Registrar ajuste de stock" para buscar la pieza.
*/
class AjusteStockController extends AjusteAdministrador
{
    protected function autorizacion(Request $request, string $tipo): \App\Models\Trabajador|string|null
    {
        if ($tipo !== AjusteInventario::SALIDA) {
            return null;
        }

        return Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
    }

    /* "Registrar ajuste de stock": busca la pieza y ve tus últimos ajustes */
    public function elegir(Request $request): View
    {
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 60);

        return view('almacenista.ajustes', [
            'buscar' => $buscar,
            'productos' => $buscar === '' ? collect() : Producto::with(['marca', 'ubicacion'])->activos()
                ->where(fn ($q) => $q->where('codigoInterno', 'like', "%{$buscar}%")->orWhere('nombre', 'like', "%{$buscar}%"))
                ->orderBy('nombre')->limit(15)->get(),
            'ajustes' => AjusteInventario::with(['producto', 'autoriza', 'motivo'])
                ->where('fk_idTrabajador', $request->user()->idTrabajador)
                ->orderByDesc('idAjuste')->limit(10)->get(),
        ]);
    }
}
