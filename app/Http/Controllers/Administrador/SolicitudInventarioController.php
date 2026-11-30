<?php

namespace App\Http\Controllers\Administrador;

use App\Http\Controllers\Controller;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Support\EdicionProducto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    Productos → "Solicitudes" (administrador y gerente). Las ediciones y eliminaciones de productos
    que el almacenista guardó sin autorización en el momento. Aceptar = se hace (quien tiene la
    sesión queda como quien autorizó). Rechazar = el producto no cambia; el almacenista ve la respuesta.
*/
class SolicitudInventarioController extends Controller
{
    public function index(Request $request): View
    {
        $verResueltas = $request->query('ver') === 'resueltas';
        $tipo = in_array($request->query('tipo'), Solicitud::DE_INVENTARIO, true) ? (string) $request->query('tipo') : '';
        $solicitante = (int) $request->query('trabajador', 0);

        $solicitudes = Solicitud::with(['producto', 'solicitante.rol', 'responsable'])
            ->whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)
            ->when($verResueltas,
                fn ($q) => $q->where('estado', '!=', Solicitud::PENDIENTE)->orderByDesc('fechaResolucion'),
                fn ($q) => $q->pendientes()->orderBy('fechaSolicitud'))
            ->when($tipo !== '', fn ($q) => $q->where('tipoSolicitud', $tipo))
            ->when($solicitante > 0, fn ($q) => $q->where('fk_idTrabajadorSolicitante', $solicitante))
            ->orderByDesc('idSolicitud')
            ->paginate(10)->withQueryString();

        $pendientes = Solicitud::whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)->pendientes()
            ->selectRaw('tipoSolicitud, COUNT(*) AS cuantas')->groupBy('tipoSolicitud')->pluck('cuantas', 'tipoSolicitud');

        return view('administrador.productos.solicitudes', [
            'solicitudes' => $solicitudes,
            'verResueltas' => $verResueltas,
            'tipo' => $tipo,
            'solicitante' => $solicitante,
            'trabajadores' => Trabajador::whereIn('idTrabajador', Solicitud::whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)->select('fk_idTrabajadorSolicitante'))
                ->orderBy('nombres')->get(),
            'totales' => [
                'pendientes' => (int) $pendientes->sum(),
                'ediciones' => (int) ($pendientes[Solicitud::EDITAR_PRODUCTO] ?? 0),
                'eliminaciones' => (int) ($pendientes[Solicitud::ELIMINAR_PRODUCTO] ?? 0),
            ],
        ]);
    }

    public function aprobar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        abort_unless(in_array($solicitud->tipoSolicitud, Solicitud::DE_INVENTARIO, true), 404);
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('productos.solicitudes')));

        try {
            EdicionProducto::aprobar($solicitud, $request->user());
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['danger', "No se pudo aplicar {$solicitud->folio}: " . collect($e->errors())->flatten()->first()]);
        }

        return $volver->with('alerta', ['success', "Solicitud {$solicitud->folio} aceptada: "
            . ($solicitud->tipoSolicitud === Solicitud::EDITAR_PRODUCTO ? "«{$solicitud->producto?->nombre}» ya tiene los cambios." : "«{$solicitud->producto?->nombre}» se eliminó del inventario (se puede reactivar).")]);
    }

    public function rechazar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        $request->validate(['comentario' => ['nullable', 'string', 'max:500']]);
        abort_unless(in_array($solicitud->tipoSolicitud, Solicitud::DE_INVENTARIO, true), 404);
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('productos.solicitudes')));

        try {
            EdicionProducto::rechazar($solicitud, $request->user(), $request->input('comentario'));
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['warning', collect($e->errors())->flatten()->first()]);
        }

        return $volver->with('alerta', ['success', "Solicitud {$solicitud->folio} rechazada: el producto no cambió."]);
    }
}
