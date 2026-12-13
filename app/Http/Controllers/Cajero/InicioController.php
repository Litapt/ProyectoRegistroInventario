<?php

namespace App\Http\Controllers\Cajero;

use App\Http\Controllers\Controller;
use App\Models\TurnoCaja;
use App\Support\Caja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
    Inicio del CAJERO (cambios del sistema, parte cinco).
    - El cajero ya NO vende directo ni hace cotizaciones: sólo cobra los pedidos de los vendedores.
    - Su pantalla principal es «Pedidos». Se llega ahí después de iniciar sesión y abrir el turno:
        · sin turno abierto: esta pantalla, con la ventana "Abrir turno" encima;
        · con el turno abierto: se va directo a «Pedidos».
*/
class InicioController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if (Caja::turnoAbierto($request->user())) {
            // Los avisos (ej. "Turno abierto") siguen hasta «Pedidos»
            $request->session()->reflash();

            return redirect()->route('cajero.pedidos.index');
        }

        return view('cajero.inicio', [
            'fondoAutorizado' => Caja::fondoAutorizado(),
            'billetes' => Caja::BILLETES,
            'corteGuardado' => session('corteGuardado') ? TurnoCaja::find(session('corteGuardado')) : null,
        ]);
    }
}
