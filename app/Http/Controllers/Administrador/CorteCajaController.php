<?php

namespace App\Http\Controllers\Administrador;

use App\Http\Controllers\Controller;
use App\Models\TurnoCaja;
use App\Models\Trabajador;
use App\Support\Caja;
use App\Support\ReporteVentas;
use App\Support\Tienda;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
    Ventas · pestaña "Cortes de caja" (administrador y gerente; cambios del sistema, parte siete).
      - Cajas abiertas ahora: cada turno abierto, con lo que debería haber hasta este momento.
      - Cortes hechos: los turnos cerrados de todas las cajas, con filtros por caja, cajero y fechas,
        lo esperado, lo contado y la diferencia. "Comprobante" imprime el mismo corte del cajero.
    Sólo consulta: los cortes los hace cada cajero en su pantalla.
*/
class CorteCajaController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = [
            'caja' => (int) $request->query('caja', 0),
            'cajero' => (int) $request->query('cajero', 0),
            'desde' => $this->fecha($request->query('desde')),
            'hasta' => $this->fecha($request->query('hasta')),
        ];

        $abiertas = TurnoCaja::abiertos()->with('trabajador')->orderBy('numeroCaja')->orderBy('fechaApertura')->get()
            ->map(fn (TurnoCaja $turno) => ['turno' => $turno, 'esperado' => Caja::esperado($turno)]);

        $cortes = TurnoCaja::with(['trabajador', 'autorizoCierre'])
            ->where('estado', TurnoCaja::CERRADO)
            ->when($filtros['caja'] > 0, fn ($q) => $q->where('numeroCaja', $filtros['caja']))
            ->when($filtros['cajero'] > 0, fn ($q) => $q->where('fk_idTrabajador', $filtros['cajero']))
            ->when($filtros['desde'], fn ($q) => $q->where('fechaCierre', '>=', $filtros['desde']->copy()->startOfDay()))
            ->when($filtros['hasta'], fn ($q) => $q->where('fechaCierre', '<=', $filtros['hasta']->copy()->endOfDay()))
            ->orderByDesc('fechaCierre')->orderByDesc('idTurno')
            ->paginate(10)->withQueryString();

        return view('administrador.ventas.cortes', [
            'abiertas' => $abiertas,
            'cortes' => $cortes,
            'filtros' => $filtros,
            'hayFiltros' => $filtros['caja'] > 0 || $filtros['cajero'] > 0 || $filtros['desde'] || $filtros['hasta'],
            'cajas' => TurnoCaja::query()->distinct()->orderBy('numeroCaja')->pluck('numeroCaja'),
            'cajeros' => Trabajador::whereIn('idTrabajador', TurnoCaja::query()->select('fk_idTrabajador'))->orderBy('nombres')->get(),
        ]);
    }

    /* El comprobante del corte (el mismo que imprime el cajero) */
    public function comprobante(TurnoCaja $turno): View
    {
        abort_unless($turno->estado === TurnoCaja::CERRADO, 404);
        $turno->load(['trabajador.rol', 'autorizoApertura', 'autorizoCierre']);

        return view('cajero.corte.comprobante', ReporteVentas::delPeriodo($turno->trabajador, $turno->fechaApertura, $turno->fechaCierre) + [
            'turno' => $turno,
            'tienda' => Tienda::datos(),
        ]);
    }

    private function fecha(mixed $texto): ?Carbon
    {
        if (!is_string($texto) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto)) {
            return null;
        }

        try {
            return Carbon::createFromFormat('!Y-m-d', $texto);
        } catch (\Throwable) {
            return null;
        }
    }
}
