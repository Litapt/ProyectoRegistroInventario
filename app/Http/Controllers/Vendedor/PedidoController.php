<?php

namespace App\Http\Controllers\Vendedor;

use App\Http\Controllers\Administrador\VentaController as VentasDelAdministrador;
use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Cliente;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Support\Caja;
use App\Support\LimiteDescuento;
use App\Support\RegistroVenta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    "Registrar nuevo pedido · Vendedor" (Figma). El vendedor NO cobra: arma el pedido y lo
    MANDA A CAJA; el cajero lo cobra (ahí se descuenta el inventario).

      - Descuento: lo autoriza un gerente o administrador (correo y contraseña). Queda anotado,
        así el cajero no lo vuelve a pedir al cobrar (Pedido::descuentoAutorizado).
      - Editar y cancelar: sólo sus pedidos que todavía no se cobran.
      - ?cotizacion=ID: "Hacer pedido" con una de sus cotizaciones.
    Lo que se guarda lo hace App\Support\RegistroVenta (el mismo código de toda la tienda).
*/
class PedidoController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        return $this->formulario($request, null);
    }

    public function store(Request $request): RedirectResponse
    {
        [$datos, $autorizo] = $this->datos($request);
        // Una cotización con faltantes no se manda a caja (cambios del sistema, parte 39)
        RegistroVenta::revisarCotizacion($datos['cotizacion'] ?? null);
        $pedido = RegistroVenta::guardarPedido($datos, $request->user());
        $this->anotarAutorizacion($pedido, $autorizo, $datos['descuento']);

        // Si salió de una cotización, la cotización queda como "convertida" (ya es pedido)
        if ($datos['cotizacion']) {
            Pedido::whereKey($datos['cotizacion'])->where('tipoPedido', Pedido::COTIZACION)->where('estadoPedido', Pedido::PENDIENTE)
                ->where('fk_idTrabajador', $request->user()->idTrabajador)
                ->update(['estadoPedido' => Pedido::CONVERTIDA, 'observaciones' => "Se hizo el pedido {$pedido->folio}"]);
        }

        return redirect()->route('vendedor.inicio')
            ->with('pedidoGuardado', $pedido->idPedido)
            ->with('alerta', ['success', "Pedido {$pedido->folio} mandado al almacén por " . Producto::formatoPrecio($pedido->total) . '.']);
    }

    public function edit(Request $request, Pedido $pedido): View|RedirectResponse
    {
        if ($respuesta = $this->revisar($request, $pedido)) {
            return $respuesta;
        }

        return $this->formulario($request, $pedido);
    }

    public function update(Request $request, Pedido $pedido): RedirectResponse
    {
        if ($respuesta = $this->revisar($request, $pedido)) {
            return $respuesta;
        }

        [$datos, $autorizo] = $this->datos($request, $pedido);
        $pedido = RegistroVenta::guardarPedido($datos, $request->user(), $pedido);
        $this->anotarAutorizacion($pedido, $autorizo, $datos['descuento']);

        return redirect()->route('vendedor.inicio')
            ->with('alerta', ['success', "Pedido {$pedido->folio} actualizado. Nuevo total: " . Producto::formatoPrecio($pedido->total) . '.']);
    }

    /* Cancelar SU pedido que todavía no se cobra (no movió dinero ni piezas) */
    public function cancelar(Request $request, Pedido $pedido): RedirectResponse
    {
        if ($respuesta = $this->revisar($request, $pedido)) {
            return $respuesta;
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

            $pedido = RegistroVenta::cancelarPedido($pedido, Motivo::find($datos['motivo'])->nombre, $datos['comentario'] ?? null, $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('vendedor.inicio')
                ->withErrors(['cancelar' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput()->with('modalCancelarPedido', $pedido->idPedido);
        }

        return redirect()->route('vendedor.inicio')->with('alerta', ['success', "Pedido {$pedido->folio} cancelado."]);
    }

    // ---------- Buscadores (los mismos del administrador) ----------

    public function buscarClientes(Request $request): JsonResponse
    {
        return app(VentasDelAdministrador::class)->buscarClientes($request);
    }

    public function buscarProductos(Request $request): JsonResponse
    {
        return app(VentasDelAdministrador::class)->buscarProductos($request);
    }

    // ---------- Ayudantes ----------

    private function formulario(Request $request, ?Pedido $pedido): View|RedirectResponse
    {
        $pedido?->load(['detalles', 'cliente']);
        $productos = old('productos');
        $idCliente = old('cliente', $pedido?->fk_idCliente);
        $descuento = old('descuento', $pedido ? ($pedido->porcentajeDescuento() ?: null) : null);

        // "Hacer pedido" con una de SUS cotizaciones
        $cotizacion = null;
        $idCotizacion = $pedido ? null : old('cotizacion', $request->query('cotizacion'));
        if ($idCotizacion) {
            $cotizacion = Pedido::with('detalles')->where('tipoPedido', Pedido::COTIZACION)->where('estadoPedido', Pedido::PENDIENTE)
                ->where('fk_idTrabajador', $request->user()->idTrabajador)->find((int) $idCotizacion);
            // Si a la cotización le faltan existencias, no se puede hacer el pedido (cambios del sistema, parte 39)
            if ($cotizacion && $cotizacion->faltantes()->isNotEmpty()) {
                return redirect()->route('vendedor.ventas.cotizaciones')
                    ->with('alerta', ['danger', RegistroVenta::mensajeFaltantes($cotizacion)]);
            }
            if ($cotizacion && $productos === null) {
                $productos = $cotizacion->detalles->map(fn ($d) => ['id' => $d->fk_idProducto, 'cantidad' => $d->cantidad])->all();
                $idCliente = $cotizacion->fk_idCliente;
                $descuento = $cotizacion->porcentajeDescuento() ?: null;
            }
        }
        if ($productos === null && $pedido) {
            $productos = $pedido->detalles->map(fn ($d) => ['id' => $d->fk_idProducto, 'cantidad' => $d->cantidad])->all();
        }
        $cliente = $idCliente ? Cliente::activos()->find((int) $idCliente) : null;

        return view('vendedor.pedidos.registrar', [
            'pedido' => $pedido,
            'cotizacion' => $cotizacion,
            'carritoAnterior' => $productos !== null ? RegistroVenta::carritoDesde($productos) : [],
            'clienteAnterior' => $cliente ? ['id' => $cliente->idCliente, 'nombre' => $cliente->nombre(), 'codigo' => $cliente->codigo(), 'telefono' => $cliente->telefono] : null,
            'descuentoAnterior' => $descuento,
            'cotizacionGuardada' => session('cotizacionGuardada') ? Pedido::with('cliente')->find(session('cotizacionGuardada')) : null,
        ]);
    }

    /* Lo que manda la pantalla, y quién autorizó el descuento (si hay) */
    private function datos(Request $request, ?Pedido $pedido = null): array
    {
        $datos = RegistroVenta::validar($request, false);

        // Sólo pide autorización si el descuento es nuevo o cambió (si ya estaba autorizado y quedó igual, no),
        // y si pasa del límite del vendedor (Configuración → Ventas → Permisos de descuento)
        $mismoDescuento = $pedido && abs($datos['descuento'] - $pedido->porcentajeDescuento()) < 0.005 && $pedido->descuentoAutorizado();
        $autorizo = $mismoDescuento ? null : LimiteDescuento::autorizar($request, $request->user(), (float) $datos['descuento']);

        if ($datos['cotizacion'] && !Pedido::whereKey($datos['cotizacion'])->where('fk_idTrabajador', $request->user()->idTrabajador)->exists()) {
            $datos['cotizacion'] = null;
        }

        return [$datos, $autorizo];
    }

    /*
        Deja anotado que el descuento está permitido (así el cajero no lo vuelve a pedir al cobrar):
        con quién lo autorizó, o "dentroDelLimite" si no pasó del límite del vendedor.
    */
    private function anotarAutorizacion(Pedido $pedido, ?\App\Models\Trabajador $autorizo, float $porcentaje): void
    {
        if ((float) $pedido->descuentoTotal <= 0) {
            return;
        }
        if ($autorizo || !LimiteDescuento::pasaDelLimite(request()->user(), $porcentaje)) {
            Bitacora::registrar('AUTORIZAR_DESCUENTO', 'pedidos', $pedido->idPedido, [
                'folio' => $pedido->folio, 'descuento' => $porcentaje, 'descuentoTotal' => (float) $pedido->descuentoTotal,
            ] + ($autorizo ? [] : ['dentroDelLimite' => true]), $autorizo);
        }
    }

    /* Sólo SUS pedidos, y mientras siguen en almacén (ya surtidos los maneja la caja) */
    private function revisar(Request $request, Pedido $pedido): ?RedirectResponse
    {
        abort_unless($pedido->tipoPedido === Pedido::PEDIDO && (int) $pedido->fk_idTrabajador === (int) $request->user()->idTrabajador, 404);
        if ($pedido->estadoPedido === Pedido::PENDIENTE) {
            return null;
        }

        return redirect()->route('vendedor.inicio')->with('alerta', ['warning', "El pedido {$pedido->folio} " . match ($pedido->estadoPedido) {
            Pedido::SURTIDO => 'ya lo entregó el almacén a caja: si hay que cambiarlo, pídeselo al cajero.',
            Pedido::CONVERTIDA => 'ya se cobró: ya no se puede cambiar.',
            default => 'ya estaba cancelado.',
        }]);
    }
}
