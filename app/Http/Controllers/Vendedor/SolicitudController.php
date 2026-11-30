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
    "Consultar solicitudes"). No se hacen al momento: llegan a Ventas → Solicitudes y un gerente
    o administrador las acepta o rechaza. La lógica está en App\Support\SolicitudesVendedor.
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

    /* Ventana "Solicitar devolución" */
    public function devolucion(Request $request, Venta $venta): RedirectResponse
    {
        $this->revisarQueSeaSuya($request, $venta);

        try {
            $datos = validator($request->all(), [
                'producto' => ['required', 'integer'],
                'cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
                'motivo' => ['required', 'integer', Rule::exists('motivos', 'idMotivo')->where('categoriaMotivo', Motivo::DEVOLUCION)->where('activo', true)],
                'comentario' => ['nullable', 'string', 'max:500'],
            ], [
                'producto.required' => 'Elige el producto que se devuelve.',
                'cantidad.required' => 'Escribe cuántas piezas se devuelven.',
                'cantidad.min' => 'Se debe devolver al menos 1 pieza.',
                'cantidad.integer' => 'La cantidad debe ser un número entero.',
                'motivo.required' => 'Elige el motivo de la devolución.',
                'motivo.exists' => 'Elige un motivo de la lista.',
                'comentario.max' => 'El comentario puede tener hasta 500 caracteres.',
            ])->validate();

            $solicitud = SolicitudesVendedor::solicitarDevolucion($venta, (int) $datos['producto'], (int) $datos['cantidad'],
                (int) $datos['motivo'], $datos['comentario'] ?? null, $request->boolean('regresaInventario'), $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('vendedor.inicio')
                ->withErrors(['devolucion' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput()->with('modalDevolucion', $venta->idVenta);
        }

        return redirect()->route('vendedor.inicio')->with('alerta', ['success',
            "Solicitud {$solicitud->folio} enviada: un gerente o administrador la revisa. Ve cómo va en «Consultar solicitudes»."]);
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
