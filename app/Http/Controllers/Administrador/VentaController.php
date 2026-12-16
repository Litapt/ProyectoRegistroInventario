<?php

namespace App\Http\Controllers\Administrador;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\MetodoPago;
use App\Models\Motivo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Trabajador;
use App\Models\Solicitud;
use App\Models\Venta;
use App\Support\Autorizacion;
use App\Support\RegistroVenta;
use App\Support\ReporteVentas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    Ventas del administrador (Figma Page 2: "Ventas · Registrar venta").
    Las cuentas y el guardado están en App\Support\RegistroVenta y App\Support\CalculoVenta.
*/
class VentaController extends Controller
{
    // Pantalla "Cotizar" (el cajero y el vendedor la cambian por la suya)
    protected const VISTA_COTIZAR = 'administrador.ventas.cotizar';

    /* Pestaña "Registrar venta" */
    public function index(Request $request): View|RedirectResponse
    {
        $ventaRegistrada = session('ventaRegistrada') ? Venta::with('pagos')->find(session('ventaRegistrada')) : null;
        $cotizacionGuardada = session('cotizacionGuardada') ? Pedido::with('cliente')->find(session('cotizacionGuardada')) : null;

        // "Cobrar" una cotización guardada: se arma la venta con sus productos, cliente y descuento
        $cotizacion = null;
        $productos = old('productos');
        $idCliente = old('cliente');
        $descuento = old('descuento');
        $idCotizacion = old('cotizacion', $request->query('cotizacion'));
        if ($idCotizacion) {
            $cotizacion = Pedido::with('detalles')->where('tipoPedido', Pedido::COTIZACION)
                ->where('estadoPedido', Pedido::PENDIENTE)->find((int) $idCotizacion);
            // Si a la cotización le faltan existencias, no se puede cobrar (cambios del sistema, parte 39)
            if ($cotizacion && $cotizacion->faltantes()->isNotEmpty()) {
                return redirect()->to(\App\Support\Ruta::a('ventas.cotizaciones'))
                    ->with('alerta', ['danger', RegistroVenta::mensajeFaltantes($cotizacion)]);
            }
            if ($cotizacion && !old('productos')) {
                $productos = $cotizacion->detalles->map(fn ($d) => ['id' => $d->fk_idProducto, 'cantidad' => $d->cantidad])->all();
                $idCliente = $cotizacion->fk_idCliente;
                $descuento = $cotizacion->porcentajeDescuento() ?: null;
            }
        }

        // "Cobrar" un pedido que mandó un vendedor: igual, con sus productos, cliente y descuento
        $pedidoACobrar = null;
        $idPedido = old('pedido', $request->query('pedido'));
        if ($idPedido && !$cotizacion) {
            $pedidoACobrar = Pedido::with(['detalles', 'trabajador'])->where('tipoPedido', Pedido::PEDIDO)
                ->where('estadoPedido', Pedido::SURTIDO)->find((int) $idPedido);
            if ($pedidoACobrar && !old('productos')) {
                $productos = $pedidoACobrar->detalles->map(fn ($d) => ['id' => $d->fk_idProducto, 'cantidad' => $d->cantidad])->all();
                $idCliente = $pedidoACobrar->fk_idCliente;
                $descuento = $pedidoACobrar->porcentajeDescuento() ?: null;
            }
        }
        $clienteAnterior = $idCliente ? Cliente::activos()->find($idCliente) : null;

        return view('administrador.ventas.index', [
            'metodosPago' => MetodoPago::activos()->get(),
            'iva' => (float) Configuracion::valor('iva', '16'),
            'carritoAnterior' => RegistroVenta::carritoDesde($productos),
            'clienteAnterior' => $clienteAnterior ? $this->datosCliente($clienteAnterior) : null,
            'descuentoAnterior' => $descuento,
            'cotizacion' => $cotizacion,
            'pedidoACobrar' => $pedidoACobrar,
            // Si el pedido o la cotización ya traen su descuento permitido, no se vuelve a pedir
            'descuentoYaPermitido' => ($origen = $pedidoACobrar ?? $cotizacion) && (float) $origen->descuentoTotal > 0 && $origen->descuentoAutorizado()
                ? $origen->porcentajeDescuento() : '',
            'ventaRegistrada' => $ventaRegistrada,
            'cotizacionGuardada' => $cotizacionGuardada,
        ]);
    }

    /* Pestaña "Consultar ventas": filtros combinables */
    public function consultar(Request $request): View
    {
        // Cuatro listas separadas: realizadas · con saldo · devoluciones · canceladas
        $verCanceladas = $request->query('ver') === 'canceladas';
        $verDevoluciones = $request->query('ver') === 'devoluciones';
        $soloConSaldo = !$verCanceladas && !$verDevoluciones && $request->boolean('saldo');
        // Ventas que todavía deben algo: total > lo pagado
        $conSaldo = fn ($q) => $q->whereRaw('total - (SELECT COALESCE(SUM(p.monto), 0) FROM pagosVenta p WHERE p.fk_idVenta = ventas.idVenta) >= 0.01');

        $filtros = [
            'folio' => mb_substr(trim((string) $request->query('folio', '')), 0, 30),
            'cliente' => mb_substr(trim((string) $request->query('cliente', '')), 0, 60),
            'trabajador' => (int) $request->query('trabajador', 0),
            'desde' => $this->fecha($request->query('desde')),
            'hasta' => $this->fecha($request->query('hasta')),
        ];

        $soloDe = $this->soloDe($request);

        $consulta = Venta::query()
            ->when($soloDe, fn ($q) => $q->where('fk_idTrabajador', $soloDe))
            ->when($filtros['folio'] !== '', fn ($q) => $q->where('folio', 'like', '%' . $filtros['folio'] . '%'))
            ->when($filtros['cliente'] !== '', function ($q) use ($filtros) {
                // "público" encuentra las ventas sin cliente
                if (in_array(mb_strtolower($filtros['cliente']), ['público', 'publico', 'público en general', 'publico en general'], true)) {
                    return $q->whereNull('fk_idCliente');
                }

                return $q->whereHas('cliente', fn ($c) => $c->buscar($filtros['cliente']));
            })
            ->when($filtros['trabajador'] > 0, fn ($q) => $q->where('fk_idTrabajador', $filtros['trabajador']))
            ->when($filtros['desde'], fn ($q) => $q->where('fechaVenta', '>=', $filtros['desde']->copy()->startOfDay()))
            ->when($filtros['hasta'], fn ($q) => $q->where('fechaVenta', '<=', $filtros['hasta']->copy()->endOfDay()));

        // Lo vendido (sin canceladas) y cuántas canceladas hay, con los mismos filtros
        $totalVendido = (clone $consulta)->where('estadoVenta', Venta::COMPLETADA)->sum('total');
        $totalCanceladas = (clone $consulta)->where('estadoVenta', Venta::CANCELADA)->count();
        $totalConSaldo = $conSaldo((clone $consulta)->where('estadoVenta', Venta::COMPLETADA))->count();

        // Devoluciones: con los mismos filtros (folio de la devolución o de la venta, cliente, quién la registró, fechas)
        $consultaDevoluciones = Solicitud::query()
            ->where('tipoSolicitud', Solicitud::DEVOLUCION)->where('estado', Solicitud::APROBADA)
            ->when($soloDe, fn ($q) => $q->whereHas('venta', fn ($v) => $v->where('fk_idTrabajador', $soloDe)))
            ->when($filtros['folio'] !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('folio', 'like', '%' . $filtros['folio'] . '%')
                ->orWhereHas('venta', fn ($v) => $v->where('folio', 'like', '%' . $filtros['folio'] . '%'))))
            ->when($filtros['cliente'] !== '', function ($q) use ($filtros) {
                if (in_array(mb_strtolower($filtros['cliente']), ['público', 'publico', 'público en general', 'publico en general'], true)) {
                    return $q->whereHas('venta', fn ($v) => $v->whereNull('fk_idCliente'));
                }

                return $q->whereHas('venta.cliente', fn ($c) => $c->buscar($filtros['cliente']));
            })
            ->when($filtros['trabajador'] > 0, fn ($q) => $q->where('fk_idTrabajadorSolicitante', $filtros['trabajador']))
            ->when($filtros['desde'], fn ($q) => $q->where('fechaSolicitud', '>=', $filtros['desde']->copy()->startOfDay()))
            ->when($filtros['hasta'], fn ($q) => $q->where('fechaSolicitud', '<=', $filtros['hasta']->copy()->endOfDay()));
        $totalDevoluciones = (clone $consultaDevoluciones)->count();

        $devoluciones = null;
        $totalReembolsado = 0.0;
        if ($verDevoluciones) {
            $totalReembolsado = (float) (clone $consultaDevoluciones)->get()->sum(fn ($d) => $d->reembolso());
            $devoluciones = $consultaDevoluciones
                ->with(['venta.cliente', 'producto', 'motivoDe', 'solicitante.rol', 'responsable'])
                ->orderByDesc('fechaSolicitud')->orderByDesc('idSolicitud')
                ->paginate(10)->withQueryString();
        }

        $ventas = $consulta
            ->where('estadoVenta', $verCanceladas ? Venta::CANCELADA : Venta::COMPLETADA)
            ->when($soloConSaldo, $conSaldo)
            ->with(['cliente', 'trabajador.rol', 'pagos.metodo', 'detalles.producto', 'motivoDeCancelacion', 'trabajadorCancelacion', 'solicitudPendiente', 'devoluciones.producto', 'devoluciones.motivoDe'])
            ->orderByDesc('fechaVenta')->orderByDesc('idVenta')
            ->paginate(10)->withQueryString();

        return view('administrador.ventas.consultar', [
            'ventas' => $ventas,
            'filtros' => $filtros,
            'hayFiltros' => $filtros['folio'] !== '' || $filtros['cliente'] !== '' || $filtros['trabajador'] > 0
                || $filtros['desde'] || $filtros['hasta'],
            'verCanceladas' => $verCanceladas,
            'verDevoluciones' => $verDevoluciones,
            'devoluciones' => $devoluciones,
            'totalDevoluciones' => $totalDevoluciones,
            'totalReembolsado' => $totalReembolsado,
            'soloConSaldo' => $soloConSaldo,
            'totalConSaldo' => $totalConSaldo,
            'metodosPago' => MetodoPago::activos()->get(),
            'ventaAAbonar' => session('modalAbono') ? Venta::with('pagos')->find(session('modalAbono')) : null,
            'ventaAbonada' => session('ventaAbonada') ? Venta::with('pagos')->find(session('ventaAbonada')) : null,
            'totalCanceladas' => $totalCanceladas,
            'totalVendido' => (float) $totalVendido,
            'trabajadores' => Trabajador::orderBy('nombres')->orderBy('apellidoPaterno')->get(),
            'motivosCancelacion' => Motivo::de(Motivo::CANCELACION)->get(),
            'ventaACancelar' => session('modalCancelarVenta') ? Venta::find(session('modalCancelarVenta')) : null,
            'edicionReabierta' => $this->edicionReabierta(),
            'motivosDevolucion' => Motivo::de(Motivo::DEVOLUCION)->get(),
            'ventaADevolver' => session('modalDevolucion') ? Venta::with(['detalles.producto', 'devoluciones'])->find(session('modalDevolucion')) : null,
            'devolucionRegistrada' => session('devolucionRegistrada') ? \App\Models\Solicitud::with(['producto', 'venta'])->find(session('devolucionRegistrada')) : null,
        ]);
    }

    /* Ventana "Registrar abono" (ventas a crédito) */
    public function abonar(Request $request, Venta $venta): RedirectResponse
    {
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.consultar')));

        try {
            $datos = validator($request->all(), [
                'monto' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
                'metodoPago' => ['required', 'integer', Rule::exists('metodosPago', 'idMetodoPago')->where('activo', true)],
            ], [
                'monto.required' => 'Escribe cuánto abona.',
                'monto.numeric' => 'El abono debe ser una cantidad.',
                'monto.min' => 'El abono debe ser mayor a $0.',
                'monto.decimal' => 'El abono puede tener hasta 2 decimales.',
                'metodoPago.required' => 'Elige el método de pago.',
                'metodoPago.exists' => 'Elige un método de pago de la lista.',
            ])->validate();

            RegistroVenta::abonar($venta, (float) $datos['monto'], (int) $datos['metodoPago'], $request->user());
        } catch (ValidationException $e) {
            return $volver
                ->withErrors(['abono' => collect($e->errors())->flatten()->all()])
                ->withInput()
                ->with('modalAbono', $venta->idVenta);
        }

        $venta->refresh()->load('pagos');

        return $volver
            ->with('alerta', ['success', $venta->tieneSaldo()
                ? "Abono registrado en {$venta->folio}. Todavía debe " . Producto::formatoPrecio($venta->saldo()) . '.'
                : "Abono registrado: la venta {$venta->folio} quedó liquidada."])
            ->with('ventaAbonada', $venta->idVenta);
    }

    /* Pestaña "Cotizaciones": las guardadas con "Convertir a cotización" */
    public function cotizaciones(Request $request): View
    {
        $verCobradas = $request->query('ver') === 'cobradas';
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 60);

        $soloDe = $this->soloDe($request);
        $suyas = fn ($q) => $q->where('tipoPedido', Pedido::COTIZACION)->when($soloDe, fn ($w) => $w->where('fk_idTrabajador', $soloDe));

        $cotizaciones = Pedido::with(['cliente', 'trabajador', 'venta', 'detalles.producto'])
            ->where($suyas)
            ->where('estadoPedido', $verCobradas ? Pedido::CONVERTIDA : Pedido::PENDIENTE)
            ->when($buscar !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('folio', 'like', "%{$buscar}%")
                ->orWhereHas('cliente', fn ($c) => $c->buscar($buscar))))
            ->orderByDesc('fechaPedido')->orderByDesc('idPedido')
            ->paginate(10)->withQueryString();

        return view('administrador.ventas.cotizaciones', [
            'cotizaciones' => $cotizaciones,
            'verCobradas' => $verCobradas,
            'buscar' => $buscar,
            'totalPendientes' => Pedido::where($suyas)->where('estadoPedido', Pedido::PENDIENTE)->count(),
            'totalCobradas' => Pedido::where($suyas)->where('estadoPedido', Pedido::CONVERTIDA)->count(),
        ]);
    }

    /*
        Pestaña "Pedidos" (de TODOS los vendedores): por cobrar (ya los entregó el almacenista: se
        cobran aquí mismo o se cancelan), en almacén (los están surtiendo), cobrados y cancelados.
    */
    public function pedidos(Request $request): View
    {
        $vistas = ['pendientes' => Pedido::SURTIDO, 'almacen' => Pedido::PENDIENTE, 'cobrados' => Pedido::CONVERTIDA, 'cancelados' => Pedido::CANCELADO];
        $vista = array_key_exists($request->query('ver'), $vistas) ? $request->query('ver') : 'pendientes';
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

        $totales = collect($vistas)->map(fn ($estado) => (clone $consulta)->where('estadoPedido', $estado)->count());

        $pedidos = $consulta->where('estadoPedido', $vistas[$vista])
            ->with(['cliente', 'trabajador.rol', 'detalles.producto', 'venta.trabajador'])
            ->when(in_array($vista, ['pendientes', 'almacen'], true),
                fn ($q) => $q->orderBy('fechaPedido')->orderBy('idPedido'),
                fn ($q) => $q->orderByDesc('fechaPedido')->orderByDesc('idPedido'))
            ->paginate(10)->withQueryString();

        return view('administrador.ventas.pedidos', [
            'vista' => $vista,
            'pedidos' => $pedidos,
            'surtio' => Pedido::quienesSurtieron($pedidos->pluck('idPedido')),
            'totales' => $totales,
            'filtros' => $filtros,
            'hayFiltros' => $filtros['folio'] !== '' || $filtros['cliente'] !== '' || $filtros['trabajador'] > 0,
            'trabajadores' => Trabajador::whereHas('pedidos', fn ($q) => $q->where('tipoPedido', Pedido::PEDIDO))->orderBy('nombres')->get(),
            'motivosCancelacion' => Motivo::de(Motivo::CANCELACION)->get(),
            'pedidoACancelar' => session('modalCancelarPedido') ? Pedido::find(session('modalCancelarPedido')) : null,
        ]);
    }

    /* Cancelar un pedido pendiente (el administrador y el gerente no necesitan autorización) */
    public function cancelarPedido(Request $request, Pedido $pedido): RedirectResponse
    {
        abort_unless($pedido->tipoPedido === Pedido::PEDIDO, 404);
        $volver = redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.pedidos')));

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
            return $volver->withErrors(['cancelar' => collect($e->errors())->flatten()->unique()->values()->all()])
                ->withInput()->with('modalCancelarPedido', $pedido->idPedido);
        }

        return $volver->with('alerta', ['success', "Pedido {$pedido->folio} cancelado."]);
    }

    /* Ventana "Cancelar venta" (con motivo y autorización) */
    public function cancelar(Request $request, Venta $venta): RedirectResponse
    {
        $volver = fn () => redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.consultar')));

        if ($venta->estaCancelada()) {
            return $volver()->with('alerta', ['warning', "La venta {$venta->folio} ya estaba cancelada."]);
        }

        $datos = validator($request->all(), [
            'motivo' => ['required', 'integer', Rule::exists('motivos', 'idMotivo')
                ->where('categoriaMotivo', Motivo::CANCELACION)->where('activo', true)],
            'comentario' => ['nullable', 'string', 'max:500'],
        ], [
            'motivo.required' => 'Elige el motivo de la cancelación.',
            'motivo.exists' => 'Elige un motivo de la lista.',
            'comentario.max' => 'El comentario puede tener hasta 500 caracteres.',
        ]);

        if ($datos->fails()) {
            return $this->regresarACancelar($volver(), $venta, $datos->errors()->all());
        }

        $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
        if (is_string($autorizo)) {
            return $this->regresarACancelar($volver(), $venta, [$autorizo]);
        }

        try {
            RegistroVenta::cancelarVenta($venta, (int) $request->input('motivo'), $request->input('comentario'), $request->user(), $autorizo);
        } catch (ValidationException $e) {
            return $volver()->with('alerta', ['warning', collect($e->errors())->flatten()->first()]);
        }

        return $volver()
            ->with('alerta', ['success', "La venta {$venta->folio} se canceló y sus piezas regresaron al inventario."]);
    }

    /* Buscador de clientes (lo llama ventas.js mientras se escribe o con "Consultar cliente") */
    public function buscarClientes(Request $request): JsonResponse
    {
        $texto = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        // Sin texto ("Consultar cliente" con la caja vacía): los últimos registrados
        $clientes = $texto === ''
            ? Cliente::activos()->orderByDesc('idCliente')->limit(8)->get()
            : (mb_strlen($texto) < 2 ? collect() : Cliente::activos()->buscar($texto)->orderBy('nombres')->limit(8)->get());

        return response()->json($clientes->map(fn ($c) => $this->datosCliente($c))->values());
    }

    /*
        Buscador de refacciones: por nombre, código, código de barras, número de parte o marca.
        Sin texto ("Consultar producto" con la caja vacía): todos los activos. Mientras se escribe, la
        lista se va reduciendo. Primero los que hay en existencia (por nombre) y al final los agotados.
    */
    public const MAXIMO_PRODUCTOS_LISTA = 300;

    public function buscarProductos(Request $request): JsonResponse
    {
        $texto = mb_substr(trim((string) $request->query('q', '')), 0, 60);

        $productos = Producto::with(['marca', 'unidad', 'compatibilidades.modelo.marca'])
            ->activos()
            ->when($texto !== '', fn ($consulta) => $consulta->where(function ($q) use ($texto) {
                $q->where('nombre', 'like', "%{$texto}%")
                    ->orWhere('codigoInterno', 'like', "%{$texto}%")
                    ->orWhere('codigoBarras', $texto)
                    ->orWhere('numeroParteFabricante', 'like', "%{$texto}%")
                    ->orWhereHas('marca', fn ($m) => $m->where('nombre', 'like', "%{$texto}%"));
            }))
            ->orderByRaw('CASE WHEN existencia > 0 THEN 0 ELSE 1 END')->orderBy('nombre')
            ->limit(self::MAXIMO_PRODUCTOS_LISTA)->get();

        return response()->json($productos->map(fn ($p) => RegistroVenta::datosProducto($p))->values());
    }

    /* Botón "Registrar venta" */
    public function store(Request $request): RedirectResponse
    {
        $datos = RegistroVenta::validar($request, true);
        if ($request->filled('pedido')) {
            $datos['pedido'] = (int) $request->input('pedido');   // RegistroVenta revisa que siga pendiente
        }
        $this->revisarDescuento($request, $datos);
        $venta = RegistroVenta::registrarVenta($datos, $request->user());

        $mensaje = "Venta {$venta->folio} registrada por " . Producto::formatoPrecio($venta->total) . '. El inventario ya se actualizó.';
        if ($venta->tieneSaldo()) {
            $mensaje .= ' Pagó ' . Producto::formatoPrecio($venta->pagado()) . ' y queda debiendo ' . Producto::formatoPrecio($venta->saldo()) . '.';
        }
        if (!empty($datos['pedido'])) {
            $mensaje .= ' El pedido ' . Pedido::find($datos['pedido'])?->folio . ' quedó cobrado.';
        }

        return redirect()
            ->to(\App\Support\Ruta::a('ventas.index'))
            ->with('alerta', ['success', $mensaje])
            ->with('ventaRegistrada', $venta->idVenta);
    }

    /*
        Permisos de descuento (cambios del sistema, parte siete): si el descuento pasa del límite de quien
        vende (el gerente, 20 % si no se cambió), lo autoriza un administrador. El administrador no tiene límite.
        No se vuelve a pedir si se cobra un pedido o una cotización con el MISMO descuento ya permitido.
    */
    protected function revisarDescuento(Request $request, array $datos): ?\App\Models\Trabajador
    {
        $porcentaje = (float) ($datos['descuento'] ?? 0);
        foreach ([$datos['pedido'] ?? null, $datos['cotizacion'] ?? null] as $id) {
            $origen = $id ? Pedido::find($id) : null;
            if ($origen && abs($origen->porcentajeDescuento() - $porcentaje) < 0.005 && $origen->descuentoAutorizado()) {
                return null;
            }
        }

        return \App\Support\LimiteDescuento::autorizar($request, $request->user(), $porcentaje);
    }

    /* Ticket para imprimir */
    public function ticket(Venta $venta): View
    {
        $venta->load(['detalles.producto', 'pagos.metodo', 'cliente', 'trabajador', 'motivoDeCancelacion']);

        return view('compartido.ticketVenta', [
            'venta' => $venta,
            'tienda' => $this->datosTienda(),
        ]);
    }

    /* Botón "Mostrar cotización": se abre en otra pestaña y NO se guarda nada */
    public function vistaCotizacion(Request $request): View
    {
        $datos = RegistroVenta::validar($request, false);
        $this->revisarDescuento($request, $datos);

        return view('administrador.ventas.cotizacion', [
            'folio' => null,
            'fecha' => now(),
            'vigencia' => now()->addDays(Pedido::DIAS_VIGENCIA),
            'cliente' => $datos['cliente'] ? Cliente::find($datos['cliente'])?->nombre() : null,
            'atendio' => $request->user()->nombreCompleto(),
            'cuentas' => RegistroVenta::previa($datos),
            'tienda' => $this->datosTienda(),
        ]);
    }

    /*
        Pantalla "Cotizar": como Registrar venta, pero sin límite de existencias (se pueden cotizar
        más piezas de las que hay, y también productos agotados) y sólo con los botones de cotización.
        Una cotización no aparta mercancía ni toca el inventario.
    */
    public function cotizar(Request $request): View
    {
        // Si regresó con errores, se vuelve a armar con lo que se había elegido
        $idCliente = old('cliente');
        $cliente = $idCliente ? Cliente::activos()->find((int) $idCliente) : null;

        return view(static::VISTA_COTIZAR, [
            'iva' => (float) Configuracion::valor('iva', '16'),
            'carritoAnterior' => RegistroVenta::carritoDesde(old('productos')),
            'clienteAnterior' => $cliente ? $this->datosCliente($cliente) : null,
            'descuentoAnterior' => old('descuento'),
            'cotizacionGuardada' => session('cotizacionGuardada') ? Pedido::with('cliente')->find(session('cotizacionGuardada')) : null,
        ]);
    }

    /* Botón "Convertir a cotización": se guarda con folio y se abre para imprimir */
    public function guardarCotizacion(Request $request): RedirectResponse
    {
        $datos = RegistroVenta::validar($request, false);
        $autorizo = $this->revisarDescuento($request, $datos);
        $cotizacion = RegistroVenta::guardarCotizacion($datos, $request->user());
        // Queda anotado que el descuento está permitido (al cobrarla ya no se vuelve a pedir)
        if ((float) $cotizacion->descuentoTotal > 0) {
            \App\Models\Bitacora::registrar('AUTORIZAR_DESCUENTO', 'pedidos', $cotizacion->idPedido, [
                'descuentoTotal' => (float) $cotizacion->descuentoTotal, 'folio' => $cotizacion->folio, 'descuento' => $datos['descuento'],
            ] + ($autorizo ? [] : ['dentroDelLimite' => true]), $autorizo);
        }

        // Se queda en Cotizar (sin cambiar de página); desde el aviso se imprime directo
        return redirect()->to(\App\Support\Ruta::a('ventas.cotizar'))
            ->with('alerta', ['success', "Cotización {$cotizacion->folio} guardada por " . Producto::formatoPrecio($cotizacion->total)
                . '. Vale hasta el ' . $cotizacion->vigencia->format('d/m/Y') . '. La encuentras en la pestaña «Cotizaciones».'])
            ->with('cotizacionGuardada', $cotizacion->idPedido);
    }

    public function cotizacion(Pedido $pedido): View
    {
        abort_unless($pedido->tipoPedido === Pedido::COTIZACION, 404);
        $pedido->load(['detalles.producto', 'cliente', 'trabajador']);

        $cuentas = [
            'renglones' => $pedido->detalles->map(fn ($d) => [
                'producto' => $d->producto,
                'cantidad' => $d->cantidad,
                'precio' => (float) $d->precioUnitario,
                'subtotal' => (float) $d->subtotal,
                'descuento' => (float) $d->descuento,
                'tasa' => (float) $d->tasaIVA,
                'total' => (float) $d->totalLinea,
            ])->all(),
            'subtotal' => (float) $pedido->subtotal,
            'descuento' => (float) $pedido->descuentoTotal,
            'iva' => (float) $pedido->impuestosTotal,
            'total' => (float) $pedido->total,
            'piezas' => (int) $pedido->detalles->sum('cantidad'),
        ];

        return view('administrador.ventas.cotizacion', [
            'folio' => $pedido->folio,
            'fecha' => $pedido->fechaPedido,
            'vigencia' => $pedido->vigencia,
            'cliente' => $pedido->cliente?->nombre(),
            'atendio' => $pedido->trabajador?->nombreCompleto(),
            'cuentas' => $cuentas,
            'tienda' => $this->datosTienda(),
        ]);
    }

    /*
        Botón "Imprimir ventas del día": las ventas y cobros de QUIEN lo pide, en el día elegido,
        para entregarlas con el corte de caja. Siempre lo autoriza un gerente o administrador.
        Se imprime en un marco invisible (javascript/imprimir.js): si algo falla, el error sale en la pantalla.
    */
    public function ventasDelDia(Request $request): View|RedirectResponse
    {
        $volver = fn (string $mensaje) => redirect()->to(url()->previous(\App\Support\Ruta::a('ventas.consultar')))
            ->with('alerta', ['danger', $mensaje]);

        $dia = $this->fecha($request->input('dia')) ?? now();
        if ($dia->isAfter(now()->endOfDay())) {
            return $volver('Elige un día que ya haya pasado (o el de hoy).');
        }

        $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
        if (is_string($autorizo)) {
            return $volver('Para imprimir tus ventas del día: ' . $autorizo);
        }

        Bitacora::registrar('IMPRIMIR_VENTAS_DIA', 'ventas', null, ['dia' => $dia->toDateString()], $autorizo);

        return view('compartido.ventasDelDia', ReporteVentas::delDia($request->user(), $dia) + [
            'autorizo' => $autorizo,
            'tienda' => \App\Support\Tienda::datos(),
        ]);
    }

    // ---------------------------------------------------------------------

    /*
        ¿Sólo se ven las ventas y cotizaciones de un trabajador? El administrador y el gerente
        ven todas (null); el cajero sólo las suyas (Cajero\VentaController lo cambia).
    */
    protected function soloDe(Request $request): ?int
    {
        return null;
    }

    /* Si "Editar venta" regresó con un error: la venta y lo que se había escrito */
    private function edicionReabierta(): ?array
    {
        $venta = session('modalEditarVenta') ? Venta::find(session('modalEditarVenta')) : null;
        if (!$venta) {
            return null;
        }

        $pedidos = collect(old('productos', []))
            ->filter(fn ($r) => is_array($r) && isset($r['id']))
            ->mapWithKeys(fn ($r) => [(int) $r['id'] => max(1, (int) ($r['cantidad'] ?? 1))])
            ->all();

        return [
            'url' => \App\Support\Ruta::a('ventas.editar', $venta),
            'datos' => $venta->datosParaEditar(
                $pedidos ?: null,
                old('cliente') ? (int) old('cliente') : null,
                is_numeric(old('descuento')) ? min(100, max(0, round((float) old('descuento'), 2))) : null,
            ),
        ];
    }

    private function regresarACancelar(RedirectResponse $destino, Venta $venta, array $errores): RedirectResponse
    {
        return $destino
            ->withErrors(['cancelar' => $errores])
            ->withInput($this->sinContrasena())
            ->with('modalCancelarVenta', $venta->idVenta);
    }

    private function sinContrasena(): array
    {
        return request()->except(['contrasena_autoriza']);
    }

    /* "2026-11-24" → fecha; cualquier otra cosa → null */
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

    protected function datosCliente(Cliente $cliente): array
    {
        return [
            'id' => $cliente->idCliente,
            'nombre' => $cliente->nombre(),
            'codigo' => $cliente->codigo(),
            'telefono' => $cliente->telefono,
        ];
    }

    /* Encabezado de tickets y cotizaciones (se llena en Configuración → Datos de la tienda) */
    private function datosTienda(): array
    {
        return \App\Support\Tienda::datos();
    }
}
