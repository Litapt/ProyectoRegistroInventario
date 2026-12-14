<?php

namespace App\Http\Controllers\Cajero;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Support\Autorizacion;
use App\Support\SolicitudesVendedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    CAJA · Devoluciones que mandan los vendedores (cambios del sistema, parte seis).
    El vendedor elige los productos y el motivo; aquí el cajero hace la segunda parte:
      - "Registrar devolución": recibe las piezas, dice cuáles llegaron bien (regresan al inventario)
        y, con la autorización de un gerente o administrador, regresa el dinero;
      - "Rechazar": la venta queda igual y el vendedor ve la respuesta.
    Las ve cualquier cajero (como los pedidos por cobrar). Lo que el vendedor mandó junto
    (un "lote") se revisa y se termina junto. La lógica está en App\Support\SolicitudesVendedor.
*/
class DevolucionPendienteController extends Controller
{
    public function index(Request $request): View
    {
        $verResueltas = $request->query('ver') === 'resueltas';
        $yo = $request->user()->idTrabajador;

        $solicitudes = Solicitud::with(['venta.cliente', 'producto', 'motivoDe', 'solicitante', 'responsable'])
            ->where('tipoSolicitud', Solicitud::DEVOLUCION)
            ->when($verResueltas,
                // Las que este cajero terminó o rechazó (las últimas 30)
                fn ($q) => $q->where('estado', '!=', Solicitud::PENDIENTE)->where('datosPropuestos->cajero', $yo)
                    ->orderByDesc('fechaResolucion')->limit(30),
                fn ($q) => $q->where('estado', Solicitud::PENDIENTE)->orderBy('fechaSolicitud'))
            ->orderBy('idSolicitud')
            ->get();

        return view('cajero.devoluciones.index', [
            'verResueltas' => $verResueltas,
            'lotes' => self::agrupar($solicitudes),
            'pendientes' => self::cuantasPendientes(),
            'loteAReabrir' => $this->loteAReabrir(),
            'registradas' => Solicitud::with('producto')->whereKey((array) session('devolucionesRegistradas', []))->get(),
        ]);
    }

    public function registrar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        $volver = redirect()->route('cajero.devoluciones.index');

        try {
            $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
            if (is_string($autorizo)) {
                throw ValidationException::withMessages(['devolucion' => $autorizo]);
            }

            // Las que llegaron bien regresan al inventario (palomita "Buen estado")
            $marcadas = (array) $request->input('regresa', []);
            $regresan = SolicitudesVendedor::loteDe($solicitud)
                ->mapWithKeys(fn ($s) => [$s->idSolicitud => !empty($marcadas[$s->idSolicitud])])->all();

            $hechas = SolicitudesVendedor::terminarEnCaja($solicitud, $regresan, $request->user(), $autorizo);
        } catch (ValidationException $e) {
            return $volver
                ->withErrors(['devolucion' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput($request->except('contrasena_autoriza'))
                ->with('modalDevolucionCaja', $solicitud->idSolicitud);
        }

        $total = $hechas->sum(fn ($s) => $s->reembolso());

        return $volver
            ->with('alerta', ['success', 'Devolución registrada (' . $hechas->pluck('folio')->implode(', ') . '). Regresa al cliente: ' . Producto::formatoPrecio($total) . '.'])
            ->with('devolucionesRegistradas', $hechas->pluck('idSolicitud')->all());
    }

    public function rechazar(Request $request, Solicitud $solicitud): RedirectResponse
    {
        try {
            $datos = validator($request->all(), ['respuesta' => ['required', 'string', 'max:500']], [
                'respuesta.required' => 'Escribe por qué no procede la devolución: el vendedor lo verá.',
                'respuesta.max' => 'La respuesta puede tener hasta 500 caracteres.',
            ])->validate();

            $rechazadas = SolicitudesVendedor::rechazarEnCaja($solicitud, $request->user(), $datos['respuesta']);
        } catch (ValidationException $e) {
            return redirect()->route('cajero.devoluciones.index')->with('alerta', ['warning', collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('cajero.devoluciones.index')->with('alerta', ['success',
            'Devolución rechazada (' . $rechazadas->pluck('folio')->implode(', ') . '): la venta no cambió.']);
    }

    /* Cuántas devoluciones (lotes) esperan en caja: para la pestaña de Pedidos */
    public static function cuantasPendientes(): int
    {
        return Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->pendientes()->get()
            ->map(fn ($s) => $s->fk_idVenta . '|' . $s->lote())->unique()->count();
    }

    /* Une las solicitudes del mismo lote: lo que necesita cada renglón y su ventana "Revisar" */
    private static function agrupar(Collection $solicitudes): Collection
    {
        return $solicitudes->groupBy(fn ($s) => $s->fk_idVenta . '|' . $s->lote())->map(function (Collection $grupo) {
            $primera = $grupo->first();

            return [
                'primera' => $primera,
                'solicitudes' => $grupo,
                'reembolso' => $grupo->sum(fn ($s) => $s->reembolso()),
                'datos' => [
                    'folio' => $grupo->pluck('folio')->implode(', '),
                    'venta' => $primera->venta?->folio,
                    'cliente' => $primera->venta?->nombreCliente() ?? 'Público en general',
                    'vendedor' => $primera->solicitante?->nombreCompleto(),
                    'comentario' => $primera->comentario,
                    'productos' => $grupo->map(fn ($s) => [
                        'id' => $s->idSolicitud,
                        'nombre' => $s->producto?->nombre,
                        'codigo' => $s->producto?->codigoInterno,
                        'cantidad' => (int) $s->cantidad,
                        'motivo' => $s->motivoDe?->nombre,
                        'regresaInventario' => (bool) ($s->datosPropuestos['regresaInventario'] ?? true),
                        'reembolso' => $s->reembolso(),
                    ])->values()->all(),
                ],
            ];
        })->values();
    }

    /* Si el servidor regresó un error, la ventana "Revisar" se vuelve a abrir con ese lote */
    private function loteAReabrir(): ?array
    {
        $una = session('modalDevolucionCaja') ? Solicitud::find(session('modalDevolucionCaja')) : null;
        if (!$una || $una->tipoSolicitud !== Solicitud::DEVOLUCION || !$una->estaPendiente()) {
            return null;
        }
        $lote = self::agrupar(SolicitudesVendedor::loteDe($una)->load(['venta.cliente', 'producto', 'motivoDe', 'solicitante']))->first();

        return $lote ? ['url' => route('cajero.devoluciones.registrar', $una), 'datos' => $lote['datos']] : null;
    }
}
