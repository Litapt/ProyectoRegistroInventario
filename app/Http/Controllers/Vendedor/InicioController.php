<?php

namespace App\Http\Controllers\Vendedor;

use App\Http\Controllers\Controller;
use App\Models\Motivo;
use App\Models\Pedido;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/*
    "Menú principal · Vendedor" (Figma): SUS pedidos, con sus estados.
      - En almacén (PENDIENTE): el almacenista está juntando las piezas (lo puede editar o cancelar).
      - En caja (SURTIDO): el almacenista ya lo entregó; falta que el cajero lo cobre.
      - Cobrado: el cajero ya lo cobró. De aquí puede "Solicitar devolución" o "Solicitar cancelación"
        (la cancelación la decide un gerente o administrador en «Solicitudes»; la devolución se termina en caja).
      - Cancelado.
    El vendedor sólo ve los pedidos que él armó; el gerente y el administrador ven todo.
*/
class InicioController extends Controller
{
    private const ESTADOS = ['pendientes' => Pedido::PENDIENTE, 'encaja' => Pedido::SURTIDO, 'cobrados' => Pedido::CONVERTIDA, 'cancelados' => Pedido::CANCELADO];

    public function index(Request $request): View
    {
        $filtros = [
            'folio' => mb_substr(trim((string) $request->query('folio', '')), 0, 30),
            'cliente' => mb_substr(trim((string) $request->query('cliente', '')), 0, 60),
            'estado' => array_key_exists($request->query('estado'), self::ESTADOS) ? $request->query('estado') : '',
            'fecha' => $this->fecha($request->query('fecha')),
        ];

        $pedidos = Pedido::with(['cliente', 'trabajador', 'detalles.producto', 'venta.cliente', 'venta.pagos', 'venta.detalles.producto', 'venta.devoluciones'])
            ->where('tipoPedido', Pedido::PEDIDO)
            ->where('fk_idTrabajador', $request->user()->idTrabajador)
            ->when($filtros['folio'] !== '', fn ($q) => $q->where('folio', 'like', '%' . $filtros['folio'] . '%'))
            ->when($filtros['cliente'] !== '', function ($q) use ($filtros) {
                if (in_array(mb_strtolower($filtros['cliente']), ['público', 'publico', 'público en general', 'publico en general'], true)) {
                    return $q->whereNull('fk_idCliente');
                }

                return $q->whereHas('cliente', fn ($c) => $c->buscar($filtros['cliente']));
            })
            ->when($filtros['estado'] !== '', fn ($q) => $q->where('estadoPedido', self::ESTADOS[$filtros['estado']]))
            ->when($filtros['fecha'], fn ($q) => $q->whereDate('fechaPedido', $filtros['fecha']->toDateString()))
            ->orderByDesc('fechaPedido')->orderByDesc('idPedido')
            ->paginate(10)->withQueryString();

        return view('vendedor.inicio', [
            'pedidos' => $pedidos,
            'filtros' => $filtros,
            'hayFiltros' => $filtros['folio'] !== '' || $filtros['cliente'] !== '' || $filtros['estado'] !== '' || $filtros['fecha'],
            'motivosCancelacion' => Motivo::de(Motivo::CANCELACION)->get(),
            'pedidoACancelar' => session('modalCancelarPedido') ? Pedido::find(session('modalCancelarPedido')) : null,
            'pedidoGuardado' => session('pedidoGuardado') ? Pedido::with('cliente')->find(session('pedidoGuardado')) : null,
            // Solicitudes que ya mandó y siguen esperando (para no pedir lo mismo dos veces)
            'pendientesPorVenta' => \App\Models\Solicitud::pendientes()
                ->whereIn('tipoSolicitud', [\App\Models\Solicitud::DEVOLUCION, \App\Models\Solicitud::CANCELAR_VENTA])
                ->whereIn('fk_idVenta', $pedidos->getCollection()->pluck('fk_idVenta')->filter())
                ->get()->groupBy('fk_idVenta'),
            // Ventanas "Solicitar devolución" y "Solicitar cancelación" (las mismas de Ventas, como solicitud)
            'motivosDevolucion' => Motivo::de(Motivo::DEVOLUCION)->get(),
            'ventaADevolver' => session('modalDevolucion') ? \App\Models\Venta::with(['detalles.producto', 'devoluciones'])->find(session('modalDevolucion')) : null,
            'ventaACancelar' => session('modalCancelarVenta') ? \App\Models\Venta::find(session('modalCancelarVenta')) : null,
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
