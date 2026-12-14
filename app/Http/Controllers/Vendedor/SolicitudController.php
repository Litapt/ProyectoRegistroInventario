<?php

namespace App\Http\Controllers\Vendedor;

use App\Http\Controllers\Controller;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Solicitud;
use App\Models\Venta;
use App\Support\SolicitudesVendedor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    Solicitudes del VENDEDOR sobre sus pedidos ya cobrados (Figma: "Solicitar devolución" y
    "Consultar solicitudes"). No se hacen al momento:
      - la devolución se manda a CAJA: el cajero la termina con la autorización de un gerente o administrador;
      - la cancelación llega a «Solicitudes» (menú lateral) y un gerente o administrador la acepta o rechaza.
    La lógica está en App\Support\SolicitudesVendedor.
*/
class SolicitudController extends Controller
{
    /* "Consultar solicitudes": las que él mandó, con su estado y la respuesta */
    public function index(Request $request): View
    {
        $estados = ['pendientes' => Solicitud::PENDIENTE, 'aceptadas' => Solicitud::APROBADA, 'rechazadas' => Solicitud::RECHAZADA];
        $estado = array_key_exists($request->query('estado'), $estados) ? $request->query('estado') : '';

        $consulta = Solicitud::query()
            ->whereIn('tipoSolicitud', [Solicitud::DEVOLUCION, Solicitud::CANCELAR_VENTA])
            ->where('fk_idTrabajadorSolicitante', $request->user()->idTrabajador);

        return view('vendedor.solicitudes', [
            'solicitudes' => (clone $consulta)
                ->when($estado !== '', fn ($q) => $q->where('estado', $estados[$estado]))
                ->with(['venta.cliente', 'producto', 'motivoDe', 'responsable'])
                ->orderByDesc('fechaSolicitud')->orderByDesc('idSolicitud')
                ->paginate(10)->withQueryString(),
            'estado' => $estado,
            'totales' => collect($estados)->map(fn ($e) => (clone $consulta)->where('estado', $e)->count()),
        ]);
    }

    /*
        Ventana "Solicitar devolución" (cambios del sistema, parte seis): ve los productos del pedido,
        marca los que se devuelven y a cada uno le pone piezas y motivo. Se manda a CAJA.
        Llega: productos[idProducto][devolver|cantidad|motivo|regresaInventario] y comentario.
    */
    public function devolucion(Request $request, Venta $venta): RedirectResponse
    {
        $this->revisarQueSeaSuya($request, $venta);

        try {
            $marcados = collect($request->input('productos', []))
                ->filter(fn ($p, $id) => is_array($p) && !empty($p['devolver']) && ctype_digit((string) $id));

            $motivoValido = Rule::exists('motivos', 'idMotivo')->where('categoriaMotivo', Motivo::DEVOLUCION)->where('activo', true);
            $productos = $marcados->map(function ($p, $id) use ($motivoValido) {
                $datos = validator($p, [
                    'cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
                    'motivo' => ['required', 'integer', $motivoValido],
                ], [
                    'cantidad.required' => 'Escribe cuántas piezas se devuelven de cada producto marcado.',
                    'cantidad.min' => 'Se debe devolver al menos 1 pieza de cada producto marcado.',
                    'cantidad.max' => 'Revisa las piezas que se devuelven.',
                    'cantidad.integer' => 'Las piezas deben ser un número entero.',
                    'motivo.required' => 'Elige el motivo de cada producto marcado.',
                    'motivo.exists' => 'Elige un motivo de la lista.',
                ])->validate();

                return ['producto' => (int) $id, 'cantidad' => (int) $datos['cantidad'], 'motivo' => (int) $datos['motivo'],
                    'regresaInventario' => !empty($p['regresaInventario'])];
            })->values()->all();

            $request->validate(['comentario' => ['nullable', 'string', 'max:500']], ['comentario.max' => 'El comentario puede tener hasta 500 caracteres.']);

            $solicitudes = SolicitudesVendedor::solicitarDevoluciones($venta, $productos, $request->input('comentario'), $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('vendedor.inicio')
                ->withErrors(['devolucion' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput()->with('modalDevolucion', $venta->idVenta);
        }

        $folios = $solicitudes->pluck('folio')->implode(', ');

        return redirect()->route('vendedor.inicio')->with('alerta', ['success',
            "Devolución enviada a caja ({$folios}): el cajero recibe las piezas y regresa el dinero. Ve cómo va en «Consultar solicitudes»."]);
    }

    /* Ventana "Solicitar cancelación" */
    public function cancelacion(Request $request, Venta $venta): RedirectResponse
    {
        $this->revisarQueSeaSuya($request, $venta);

        try {
            $datos = validator($request->all(), [
                'motivo' => ['required', 'integer', Rule::exists('motivos', 'idMotivo')->where('categoriaMotivo', Motivo::CANCELACION)->where('activo', true)],
                'comentario' => ['nullable', 'string', 'max:500'],
            ], [
                'motivo.required' => 'Elige el motivo de la cancelación.',
                'motivo.exists' => 'Elige un motivo de la lista.',
                'comentario.max' => 'El comentario puede tener hasta 500 caracteres.',
            ])->validate();

            $solicitud = SolicitudesVendedor::solicitarCancelacion($venta, (int) $datos['motivo'], $datos['comentario'] ?? null, $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('vendedor.inicio')
                ->withErrors(['cancelar' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput()->with('modalCancelarVenta', $venta->idVenta);
        }

        return redirect()->route('vendedor.inicio')->with('alerta', ['success',
            "Solicitud {$solicitud->folio} enviada: un gerente o administrador decide si se cancela la venta {$venta->folio}."]);
    }

    /* Sólo ventas que salieron de SUS pedidos */
    private function revisarQueSeaSuya(Request $request, Venta $venta): void
    {
        abort_unless(Pedido::where('tipoPedido', Pedido::PEDIDO)->where('fk_idVenta', $venta->idVenta)
            ->where('fk_idTrabajador', $request->user()->idTrabajador)->exists(), 404);
    }
}
