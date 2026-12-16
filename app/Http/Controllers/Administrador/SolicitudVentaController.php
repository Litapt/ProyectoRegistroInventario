<?php

namespace App\Http\Controllers\Administrador;

use App\Http\Controllers\Controller;
use App\Models\Cliente;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Venta;
use App\Support\Autorizacion;
use App\Support\EdicionVenta;
use App\Support\RegistroVenta;
use App\Support\SolicitudesVendedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    Pestaña "Solicitudes" de Ventas (Figma: "Solicitudes pendientes"): lo que otros piden y
    un gerente o administrador acepta o rechaza.
      - EDITAR_VENTA:   editar una venta ya hecha (App\Support\EdicionVenta).
      - DEVOLUCION:     el vendedor pide una devolución (App\Support\SolicitudesVendedor).
      - CANCELAR_VENTA: el vendedor pide cancelar una venta (App\Support\SolicitudesVendedor).
*/
class SolicitudVentaController extends Controller
{
    /*
        Ventana "Editar venta" → dos botones:
          accion=autorizar → un gerente o administrador pone sus datos y se aplica ya;
          accion=solicitud → queda pendiente en la pestaña "Solicitudes".
    */
    public function editar(Request $request, Venta $venta): RedirectResponse
    {
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.consultar')));
        $autorizarAhora = $request->input('accion') === 'autorizar';

        try {
            $datos = RegistroVenta::validar($request, false);

            $motivo = trim((string) $request->input('motivo'));
            if ($motivo === '' || mb_strlen($motivo) > 500) {
                throw ValidationException::withMessages(['editar' => 'Escribe por qué se edita la venta (hasta 500 caracteres).']);
            }

            $autorizo = null;
            if ($autorizarAhora) {
                $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
                if (is_string($autorizo)) {
                    throw ValidationException::withMessages(['editar' => $autorizo]);
                }
                // Si el descuento cambia, un gerente no autoriza más de su límite (ése lo autoriza un administrador)
                if (abs((float) $datos['descuento'] - EdicionVenta::porcentajeDescuento($venta)) >= 0.005) {
                    \App\Support\LimiteDescuento::revisarQuePuedaAutorizar($autorizo, (float) $datos['descuento'], 'editar');
                }
            }

            $solicitud = EdicionVenta::solicitar($venta, $datos, $motivo, $request->user(), $autorizo);
        } catch (ValidationException $e) {
            return $volver
                ->withErrors(['editar' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput($request->except(['contrasena_autoriza']))
                ->with('modalEditarVenta', $venta->idVenta);
        }

        $venta->refresh();

        return $volver->with('alerta', $autorizo
            ? ['success', "La venta {$venta->folio} se actualizó (solicitud {$solicitud->folio}). Nuevo total: " . Producto::formatoPrecio($venta->total) . '.']
            : ['success', "Se guardó la solicitud {$solicitud->folio}. La venta cambiará cuando un gerente o administrador la acepte en «Solicitudes» (menú lateral)."]);
    }

    /*
        "Solicitudes" (opción del menú lateral): pendientes (y aparte, las ya resueltas).
        Las devoluciones que piden los vendedores se terminan en caja (cambios del sistema, parte seis).
        La pestaña "Devoluciones" se puede consultar EN TODO MOMENTO (parte siete): muestra todas,
        las que esperan en caja y las ya registradas o rechazadas, la más nueva arriba (sólo consulta).
    */
    public function index(Request $request): View
    {
        $tipo = in_array($request->query('tipo'), Solicitud::DE_VENTAS, true) ? $request->query('tipo') : '';
        $soloDevoluciones = $tipo === Solicitud::DEVOLUCION;

        // Filtros (cambios del sistema, parte 39): folio de la solicitud, quién la hizo y estado
        $folio = mb_strtoupper(mb_substr(trim((string) $request->query('folio', '')), 0, 30));
        $trabajador = (int) $request->query('trabajador', 0);
        $estado = in_array($request->query('estado'), [Solicitud::PENDIENTE, Solicitud::APROBADA, Solicitud::RECHAZADA], true)
            ? (string) $request->query('estado') : '';

        // Con un estado elegido se busca en TODAS (pendientes y resueltas); si no, como antes
        $verResueltas = $estado !== '' ? $estado !== Solicitud::PENDIENTE : ($request->query('ver') === 'resueltas' && !$soloDevoluciones);
        $deEstaVista = $estado !== '' ? Solicitud::DE_VENTAS : ($verResueltas ? Solicitud::DE_VENTAS : Solicitud::QUE_DECIDE_UN_SUPERIOR);

        $solicitudes = Solicitud::with(['venta.cliente', 'solicitante.rol', 'responsable', 'producto', 'motivoDe'])
            ->whereIn('tipoSolicitud', $tipo !== '' ? [$tipo] : $deEstaVista)
            ->when($folio !== '', fn ($q) => $q->where('folio', 'like', '%' . str_replace(['%', '_'], ['\\%', '\\_'], $folio) . '%'))
            ->when($trabajador > 0, fn ($q) => $q->where('fk_idTrabajadorSolicitante', $trabajador))
            ->when($estado !== '', fn ($q) => $q->where('estado', $estado)->orderByDesc('fechaSolicitud'))
            ->when($estado === '' && !$soloDevoluciones, fn ($q) => $q->when($verResueltas,
                fn ($q) => $q->where('estado', '!=', Solicitud::PENDIENTE)->orderByDesc('fechaResolucion'),
                fn ($q) => $q->where('estado', Solicitud::PENDIENTE)->orderBy('fechaSolicitud')))
            ->when($estado === '' && $soloDevoluciones, fn ($q) => $q->orderByDesc('fechaSolicitud'))
            ->orderByDesc('idSolicitud')
            ->paginate(10)->withQueryString();

        // Nombres de productos y clientes para "Ver cambios"
        $propuestas = $solicitudes->getCollection()->map(fn ($s) => $s->datosPropuestos ?? []);
        $idsProductos = $propuestas->flatMap(fn ($p) => collect($p['productos'] ?? [])->merge($p['antes']['productos'] ?? [])->pluck('id'))->unique();
        $idsClientes = $propuestas->flatMap(fn ($p) => [$p['cliente'] ?? null, $p['antes']['cliente'] ?? null])->filter()->unique();

        return view('administrador.ventas.solicitudes', [
            'solicitudes' => $solicitudes,
            // Acceso a las solicitudes de productos (cambios del sistema, parte 42)
            'pendientesProductos' => Solicitud::whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)->pendientes()->count(),
            'verResueltas' => $verResueltas,
            'tipo' => $tipo,
            'soloDevoluciones' => $soloDevoluciones,
            'filtros' => ['folio' => $folio, 'trabajador' => $trabajador, 'estado' => $estado],
            'hayFiltros' => $folio !== '' || $trabajador > 0 || $estado !== '',
            // Para la lista «Solicitado por»: sólo quienes han hecho alguna solicitud de ventas
            'trabajadores' => \App\Models\Trabajador::whereIn('idTrabajador',
                Solicitud::whereIn('tipoSolicitud', Solicitud::DE_VENTAS)->select('fk_idTrabajadorSolicitante'))
                ->orderBy('nombres')->get(),
            'devolucionesEnCaja' => Solicitud::pendientes()->where('tipoSolicitud', Solicitud::DEVOLUCION)->count(),
            'pendientesPorTipo' => Solicitud::pendientes()->whereIn('tipoSolicitud', Solicitud::QUE_DECIDE_UN_SUPERIOR)
                ->selectRaw('tipoSolicitud, COUNT(*) AS cuantas')->groupBy('tipoSolicitud')->pluck('cuantas', 'tipoSolicitud'),
            'totalPendientes' => Solicitud::pendientes()->whereIn('tipoSolicitud', Solicitud::QUE_DECIDE_UN_SUPERIOR)->count(),
            'productos' => Producto::whereKey($idsProductos)->get()->keyBy('idProducto'),
            'clientes' => Cliente::whereKey($idsClientes)->get()->keyBy('idCliente'),
        ]);
    }

    /* "Aceptar": se aplica la edición con quien tiene la sesión como responsable */
    public function aprobar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        // Las devoluciones de los vendedores se terminan en caja
        abort_unless(in_array($solicitud->tipoSolicitud, Solicitud::QUE_DECIDE_UN_SUPERIOR, true), 404);
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.solicitudes')));

        try {
            if ($solicitud->tipoSolicitud === Solicitud::EDITAR_VENTA) {
                // Si el descuento cambia, un gerente no acepta más de su límite (ése lo acepta un administrador)
                $propuesta = $solicitud->datosPropuestos ?? [];
                if (abs((float) ($propuesta['descuento'] ?? 0) - (float) ($propuesta['antes']['descuento'] ?? 0)) >= 0.005) {
                    \App\Support\LimiteDescuento::revisarQuePuedaAutorizar($request->user(), (float) ($propuesta['descuento'] ?? 0), 'solicitud');
                }
                EdicionVenta::aprobar($solicitud, $request->user());
            } else {
                SolicitudesVendedor::aprobar($solicitud, $request->user());
            }
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['danger', "No se pudo aplicar {$solicitud->folio}: " . collect($e->errors())->flatten()->first()]);
        }

        $folio = $solicitud->venta?->folio;

        return $volver->with('alerta', ['success', "Solicitud {$solicitud->folio} aceptada: " . match ($solicitud->tipoSolicitud) {
            Solicitud::DEVOLUCION => "se registró la devolución de la venta {$folio}. Reembolso: " . Producto::formatoPrecio($solicitud->refresh()->reembolso()) . '.',
            Solicitud::CANCELAR_VENTA => "la venta {$folio} quedó cancelada y sus piezas regresaron al inventario.",
            default => "la venta {$folio} ya tiene los cambios.",
        }]);
    }

    public function rechazar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        $request->validate(['comentario' => ['nullable', 'string', 'max:500']]);

        // Las devoluciones de los vendedores se terminan (o se rechazan) en caja
        abort_unless(in_array($solicitud->tipoSolicitud, Solicitud::QUE_DECIDE_UN_SUPERIOR, true), 404);
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.solicitudes')));

        try {
            if ($solicitud->tipoSolicitud === Solicitud::EDITAR_VENTA) {
                EdicionVenta::rechazar($solicitud, $request->user(), $request->input('comentario'));
            } else {
                SolicitudesVendedor::rechazar($solicitud, $request->user(), $request->input('comentario'));
            }
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['warning', collect($e->errors())->flatten()->first()]);
        }

        return $volver->with('alerta', ['success', "Solicitud {$solicitud->folio} rechazada: la venta no cambió."]);
    }
}
