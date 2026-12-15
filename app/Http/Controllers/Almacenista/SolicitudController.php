<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Controller;
use App\Models\Solicitud;
use App\Support\Autorizacion;
use App\Support\EdicionProducto;
use App\Support\Incidencias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    "Consultar solicitudes" del almacenista (Figma: "Solicitudes pendientes").
    Lo que ÉL guardó porque no había un gerente o administrador disponible:
      - ediciones y eliminaciones de productos (App\Support\EdicionProducto);
      - incidencias (piezas dañadas...). Estas también le llegan al gerente y al administrador en
        Alertas → Incidencias; quien la atienda primero, ahí queda.
    "Autorizar": un gerente o administrador pone aquí su correo y contraseña y se hace la edición
    o la eliminación. Una incidencia la "Resuelve" aquí mismo, como en sus Alertas: escribe cómo se
    resolvió y cuántas piezas se dan de baja (0 si siguen sirviendo).
*/
class SolicitudController extends Controller
{
    private const TIPOS = [
        'edicion' => Solicitud::EDITAR_PRODUCTO,
        'eliminacion' => Solicitud::ELIMINAR_PRODUCTO,
        'incidencia' => Solicitud::INCIDENCIA,
    ];

    // Una incidencia "En revisión" sigue esperando; "Resuelta" cuenta como autorizada
    private const ESTADOS = [
        'pendientes' => [Solicitud::PENDIENTE, Solicitud::EN_REVISION],
        'aceptadas' => [Solicitud::APROBADA, Solicitud::RESUELTA],
        'rechazadas' => [Solicitud::RECHAZADA],
    ];

    public function index(Request $request): View
    {
        $tipo = array_key_exists((string) $request->query('tipo'), self::TIPOS) ? (string) $request->query('tipo') : '';
        $estado = array_key_exists((string) $request->query('estado'), self::ESTADOS) ? (string) $request->query('estado') : '';
        $fecha = rescue(fn () => $request->filled('fecha') ? Carbon::createFromFormat('Y-m-d', (string) $request->query('fecha'))->startOfDay() : null, null, false);

        $mias = fn () => Solicitud::whereIn('tipoSolicitud', array_values(self::TIPOS))
            ->where('fk_idTrabajadorSolicitante', $request->user()->idTrabajador);

        $solicitudes = $mias()->with(['producto', 'solicitante', 'responsable', 'motivoDe'])
            ->when($tipo !== '', fn ($q) => $q->where('tipoSolicitud', self::TIPOS[$tipo]))
            ->when($estado !== '', fn ($q) => $q->whereIn('estado', self::ESTADOS[$estado]))
            ->when($fecha, fn ($q) => $q->whereDate('fechaSolicitud', $fecha))
            // Las que esperan primero, luego las más recientes
            ->orderByRaw("CASE WHEN estado IN ('PENDIENTE', 'EN_REVISION') THEN 0 ELSE 1 END")
            ->orderByDesc('idSolicitud')
            ->paginate(10)->withQueryString();

        $pendientes = $mias()->whereIn('estado', self::ESTADOS['pendientes'])
            ->selectRaw('tipoSolicitud, COUNT(*) AS cuantas')->groupBy('tipoSolicitud')->pluck('cuantas', 'tipoSolicitud');
        // Todas las que ha mandado (cualquier estado), para que la tarjeta diga "de N en total"
        $todas = $mias()->selectRaw('tipoSolicitud, COUNT(*) AS cuantas')->groupBy('tipoSolicitud')->pluck('cuantas', 'tipoSolicitud');

        return view('almacenista.solicitudes', [
            'solicitudes' => $solicitudes,
            'filtros' => ['tipo' => $tipo, 'estado' => $estado, 'fecha' => $fecha],
            'hayFiltros' => $tipo !== '' || $estado !== '' || $fecha,
            'totales' => [
                'pendientes' => (int) $pendientes->sum(),
                'ediciones' => (int) ($pendientes[Solicitud::EDITAR_PRODUCTO] ?? 0),
                'eliminaciones' => (int) ($pendientes[Solicitud::ELIMINAR_PRODUCTO] ?? 0),
                'incidencias' => (int) ($pendientes[Solicitud::INCIDENCIA] ?? 0),
            ],
            'enTotal' => [
                'pendientes' => (int) $todas->sum(),
                'ediciones' => (int) ($todas[Solicitud::EDITAR_PRODUCTO] ?? 0),
                'eliminaciones' => (int) ($todas[Solicitud::ELIMINAR_PRODUCTO] ?? 0),
                'incidencias' => (int) ($todas[Solicitud::INCIDENCIA] ?? 0),
            ],
        ]);
    }

    /* "Autorizar": correo y contraseña de un gerente o administrador → se hace lo que se pidió */
    public function autorizar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        abort_unless(in_array($solicitud->tipoSolicitud, self::TIPOS, true)
            && (int) $solicitud->fk_idTrabajadorSolicitante === (int) $request->user()->idTrabajador, 404);

        $volver = redirect()->to(url()->previous(route('almacenista.solicitudes.index')));

        $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
        if (is_string($autorizo)) {
            return $volver->with('alerta', ['danger', $autorizo]);
        }

        $producto = $solicitud->producto?->nombre;

        try {
            if ($solicitud->tipoSolicitud === Solicitud::INCIDENCIA) {
                // El gerente la resuelve aquí como en sus Alertas: cómo se resolvió y cuántas piezas dar de baja
                $datos = validator($request->all(), [
                    'comentario' => ['required', 'string', 'min:5', 'max:500'],
                    'piezasDeBaja' => ['nullable', 'integer', 'min:0', 'max:9999'],
                ], [
                    'comentario.required' => 'Escribe cómo se resolvió.',
                    'comentario.min' => 'Escribe un poco más de cómo se resolvió.',
                    'piezasDeBaja.integer' => 'Las piezas a dar de baja deben ser un número entero.',
                    'piezasDeBaja.min' => 'Las piezas a dar de baja no pueden ser negativas.',
                ])->validate();
                $piezas = (int) ($datos['piezasDeBaja'] ?? 0);
                Incidencias::resolver($solicitud, trim($datos['comentario']), $piezas, $autorizo);
                return $volver->with('alerta', ['success', "Incidencia {$solicitud->folio} resuelta por {$autorizo->nombreCompleto()}" . match (true) {
                    $piezas === 0 => ', sin dar de baja piezas.',
                    $piezas === 1 => ": se dio de baja 1 pieza de «{$producto}».",
                    default => ": se dieron de baja {$piezas} piezas de «{$producto}».",
                }]);
            } else {
                EdicionProducto::aprobar($solicitud, $autorizo);
                $hecho = $solicitud->tipoSolicitud === Solicitud::EDITAR_PRODUCTO ? "«{$producto}» ya tiene los cambios." : "«{$producto}» se eliminó del inventario.";
            }
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['danger', "No se pudo aplicar {$solicitud->folio}: " . collect($e->errors())->flatten()->first()]);
        }

        return $volver->with('alerta', ['success', "Solicitud {$solicitud->folio} autorizada por {$autorizo->nombreCompleto()}: {$hecho}"]);
    }
}
