<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Controller;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Trabajador;
use App\Support\Caja;
use App\Support\RegistroVenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    "Pedidos pendientes de surtir" del almacenista (Figma). Así camina un pedido:
      1. el VENDEDOR lo arma con lo que pide el cliente y lo manda al almacén (PENDIENTE);
      2. el ALMACENISTA ve la lista, junta las piezas (el detalle dice dónde están) y
         "Entregar a caja" (SURTIDO). No descuenta inventario: eso pasa al cobrar;
      3. el CAJERO lo cobra.
    Si no se puede surtir (no hay piezas, el cliente se fue), lo cancela con su motivo.
    Pestañas: Pendientes · Completados (ya entregados a caja o cobrados) · Cancelados.
*/
class PedidoController extends Controller
{
    private const VISTAS = [
        'pendientes' => [Pedido::PENDIENTE],
        'completados' => [Pedido::SURTIDO, Pedido::CONVERTIDA],
        'cancelados' => [Pedido::CANCELADO],
    ];

    /*
        Para el aviso de "nuevo pedido" (javascript/almacenista/avisoPedidos.js): cuántos pedidos están
        pendientes de surtir y cuál es el más nuevo. No cuenta como actividad para el cierre automático de sesión.
    */
    public function pendientes(): \Illuminate\Http\JsonResponse
    {
        $pendientes = Pedido::where('tipoPedido', Pedido::PEDIDO)->where('estadoPedido', Pedido::PENDIENTE);
        $ultimo = (clone $pendientes)->with('cliente')->orderByDesc('idPedido')->first();

        return response()->json([
            'total' => $pendientes->count(),
            'ultimo' => $ultimo ? [
                'id' => $ultimo->idPedido,
                'folio' => $ultimo->folio,
                'cliente' => $ultimo->cliente?->nombre() ?? 'Público en general',
            ] : null,
        ]);
    }

    public function index(Request $request): View
    {
        $vista = array_key_exists($request->query('ver'), self::VISTAS) ? $request->query('ver') : 'pendientes';
        $filtros = [
            'folio' => mb_substr(trim((string) $request->query('folio', '')), 0, 30),
            'cliente' => mb_substr(trim((string) $request->query('cliente', '')), 0, 60),
            'trabajador' => (int) $request->query('trabajador', 0),
        ];

        $consulta = Pedido::query()->where('tipoPedido', Pedido::PEDIDO)
            ->when($filtros['folio'] !== '', fn ($q) => $q->where('folio', 'like', '%' . $filtros['folio'] . '%'))
            ->when($filtros['cliente'] !== '', function ($q) use ($filtros) {
                if (in_array(mb_strtolower($filtros['cliente']), ['público', 'publico', 'público en general', 'publico en general'], true)) {
                    return $q->whereNull('fk_idCliente');
                }

                return $q->whereHas('cliente', fn ($c) => $c->buscar($filtros['cliente']));
            })
            ->when($filtros['trabajador'] > 0, fn ($q) => $q->where('fk_idTrabajador', $filtros['trabajador']));

        $totales = collect(self::VISTAS)->map(fn ($estados) => (clone $consulta)->whereIn('estadoPedido', $estados)->count());

        $pedidos = $consulta->whereIn('estadoPedido', self::VISTAS[$vista])
            ->with(['cliente', 'trabajador.rol', 'detalles.producto.ubicacion', 'venta'])
            ->when($vista === 'pendientes',
                fn ($q) => $q->orderBy('fechaPedido')->orderBy('idPedido'),          // el que llegó primero, primero
                fn ($q) => $q->orderByDesc('fechaPedido')->orderByDesc('idPedido'))
            ->paginate(10)->withQueryString();

        // Quién lo entregó a caja (bitácora SURTIR)
        $surtio = Pedido::quienesSurtieron($pedidos->pluck('idPedido'));

        return view('almacenista.pedidos', [
            'vista' => $vista,
            'pedidos' => $pedidos,
            'totales' => $totales,
            'surtio' => $surtio,
            'filtros' => $filtros,
            'hayFiltros' => $filtros['folio'] !== '' || $filtros['cliente'] !== '' || $filtros['trabajador'] > 0,
            'trabajadores' => Trabajador::whereHas('pedidos', fn ($q) => $q->where('tipoPedido', Pedido::PEDIDO))->orderBy('nombres')->get(),
            'motivosCancelacion' => Motivo::de(Motivo::CANCELACION)->get(),
            'pedidoACancelar' => session('modalCancelarPedido') ? Pedido::find(session('modalCancelarPedido')) : null,
        ]);
    }

    /* "Entregar a caja": ya juntó las piezas */
    public function surtir(Request $request, Pedido $pedido): RedirectResponse
    {
        abort_unless($pedido->tipoPedido === Pedido::PEDIDO, 404);

        try {
            $pedido = RegistroVenta::surtirPedido($pedido, $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('almacenista.pedidos.index')->with('alerta', ['danger', collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('almacenista.pedidos.index')
            ->with('alerta', ['success', "Pedido {$pedido->folio} entregado a caja: ya lo pueden cobrar."]);
    }

    /* "Cancelar": no se puede surtir (motivo de la lista + comentario) */
    public function cancelar(Request $request, Pedido $pedido): RedirectResponse
    {
        abort_unless($pedido->tipoPedido === Pedido::PEDIDO, 404);
        if ($pedido->estadoPedido !== Pedido::PENDIENTE) {
            return redirect()->route('almacenista.pedidos.index')->with('alerta', ['warning', "El pedido {$pedido->folio} ya no está en almacén: si hay que cancelarlo, lo hace la caja."]);
        }

        try {
            $datos = validator($request->all(), [
                'motivo' => ['required', 'integer', Rule::exists('motivos', 'idMotivo')->where('categoriaMotivo', Motivo::CANCELACION)->where('activo', true)],
                'comentario' => ['nullable', 'string', 'max:300'],
            ], [
                'motivo.required' => 'Elige el motivo de la cancelación.',
                'motivo.exists' => 'Elige un motivo de la lista.',
                'comentario.max' => 'El comentario puede tener hasta 300 caracteres.',
            ])->validate();

            // Cambios del sistema, parte 41: el almacenista SIEMPRE necesita la autorización
            // de un gerente o administrador (correo y contraseña) para cancelar un pedido
            $autorizo = Caja::autorizarSiHaceFalta($request, true, 'cancelar', 'Cancelar un pedido');

            $pedido = RegistroVenta::cancelarPedido($pedido, Motivo::find($datos['motivo'])->nombre, $datos['comentario'] ?? null, $request->user(), $autorizo);
        } catch (ValidationException $e) {
            return redirect()->route('almacenista.pedidos.index')
                ->withErrors(['cancelar' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput($request->except('contrasena_autoriza'))->with('modalCancelarPedido', $pedido->idPedido);
        }

        return redirect()->route('almacenista.pedidos.index')->with('alerta', ['success', "Pedido {$pedido->folio} cancelado."]);
    }
}
