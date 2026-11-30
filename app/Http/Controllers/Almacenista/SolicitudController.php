<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Controller;
use App\Models\Solicitud;
use App\Support\Autorizacion;
use App\Support\EdicionProducto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    "Consultar solicitudes" del almacenista (Figma: "Solicitudes pendientes").
    Las ediciones y eliminaciones que ÉL guardó porque no había un gerente o administrador
    disponible. "Autorizar": un gerente o administrador pone aquí su correo y contraseña y el
    cambio se hace. También las puede resolver desde su panel (Productos → Solicitudes).
*/
class SolicitudController extends Controller
{
    private const TIPOS = ['edicion' => Solicitud::EDITAR_PRODUCTO, 'eliminacion' => Solicitud::ELIMINAR_PRODUCTO];
    private const ESTADOS = ['pendientes' => Solicitud::PENDIENTE, 'aceptadas' => Solicitud::APROBADA, 'rechazadas' => Solicitud::RECHAZADA];

    public function index(Request $request): View
    {
        $tipo = array_key_exists((string) $request->query('tipo'), self::TIPOS) ? (string) $request->query('tipo') : '';
        $estado = array_key_exists((string) $request->query('estado'), self::ESTADOS) ? (string) $request->query('estado') : '';
        $fecha = rescue(fn () => $request->filled('fecha') ? \Illuminate\Support\Carbon::createFromFormat('Y-m-d', (string) $request->query('fecha'))->startOfDay() : null, null, false);

        $mias = fn () => Solicitud::whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)->where('fk_idTrabajadorSolicitante', $request->user()->idTrabajador);

        $solicitudes = $mias()->with(['producto', 'solicitante', 'responsable'])
            ->when($tipo !== '', fn ($q) => $q->where('tipoSolicitud', self::TIPOS[$tipo]))
            ->when($estado !== '', fn ($q) => $q->where('estado', self::ESTADOS[$estado]))
            ->when($fecha, fn ($q) => $q->whereDate('fechaSolicitud', $fecha))
            // Las pendientes primero, luego las más recientes
            ->orderByRaw("CASE WHEN estado = 'PENDIENTE' THEN 0 ELSE 1 END")
            ->orderByDesc('idSolicitud')
            ->paginate(10)->withQueryString();

        $pendientes = $mias()->pendientes()->selectRaw('tipoSolicitud, COUNT(*) AS cuantas')->groupBy('tipoSolicitud')->pluck('cuantas', 'tipoSolicitud');

        return view('almacenista.solicitudes', [
            'solicitudes' => $solicitudes,
            'filtros' => ['tipo' => $tipo, 'estado' => $estado, 'fecha' => $fecha],
            'hayFiltros' => $tipo !== '' || $estado !== '' || $fecha,
            'totales' => [
                'pendientes' => (int) $pendientes->sum(),
                'ediciones' => (int) ($pendientes[Solicitud::EDITAR_PRODUCTO] ?? 0),
                'eliminaciones' => (int) ($pendientes[Solicitud::ELIMINAR_PRODUCTO] ?? 0),
            ],
        ]);
    }

    /* "Autorizar": correo y contraseña de un gerente o administrador → se hace el cambio */
    public function autorizar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        abort_unless(in_array($solicitud->tipoSolicitud, Solicitud::DE_INVENTARIO, true)
            && (int) $solicitud->fk_idTrabajadorSolicitante === (int) $request->user()->idTrabajador, 404);

        $volver = redirect()->to(url()->previous(route('almacenista.solicitudes.index')));

        $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
        if (is_string($autorizo)) {
            return $volver->with('alerta', ['danger', $autorizo]);
        }

        try {
            EdicionProducto::aprobar($solicitud, $autorizo);
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['danger', "No se pudo aplicar {$solicitud->folio}: " . collect($e->errors())->flatten()->first()]);
        }

        return $volver->with('alerta', ['success', "Solicitud {$solicitud->folio} autorizada por {$autorizo->nombreCompleto()}: "
            . ($solicitud->tipoSolicitud === Solicitud::EDITAR_PRODUCTO ? "«{$solicitud->producto?->nombre}» ya tiene los cambios." : "«{$solicitud->producto?->nombre}» se eliminó del inventario.")]);
    }
}
