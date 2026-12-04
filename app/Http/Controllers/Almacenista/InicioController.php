<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Controller;
use App\Models\Marca;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Ubicacion;
use Illuminate\Http\Request;
use Illuminate\View\View;

/*
    "Menú principal · Almacenista" (Figma): el INVENTARIO.
    Busca piezas por uno o varios datos: ID / nombre / descripción, marca, ubicación, anaquel,
    rack, precios de compra y de venta (desde / hasta) y stock mínimo.
    "Ver stock bajo" deja sólo las que están en o debajo de su mínimo.
    Opciones de cada pieza: Editar (pantalla de 3 pasos) y Eliminar (ventana de 3 pasos).
*/
class InicioController extends Controller
{
    private const POR_PAGINA = 10;

    public function index(Request $request): View
    {
        $filtros = [
            'buscar' => mb_substr(trim((string) $request->query('buscar', '')), 0, 100),
            'marca' => (int) $request->query('marca', 0),
            'zona' => mb_substr(trim((string) $request->query('zona', '')), 0, 40),
            'anaquel' => mb_substr(trim((string) $request->query('anaquel', '')), 0, 20),
            'rack' => mb_substr(trim((string) $request->query('rack', '')), 0, 20),
            'compraDesde' => $this->numero($request->query('compraDesde')),
            'compraHasta' => $this->numero($request->query('compraHasta')),
            'ventaDesde' => $this->numero($request->query('ventaDesde')),
            'ventaHasta' => $this->numero($request->query('ventaHasta')),
            'stockMinimo' => $this->numero($request->query('stockMinimo')),
        ];
        $stockBajo = $request->query('ver') === 'stock-bajo';

        $consulta = Producto::with(['marca', 'ubicacion', 'unidad'])->activos();

        if ($filtros['buscar'] !== '') {
            $buscar = $filtros['buscar'];
            $consulta->where(fn ($q) => $q->where('codigoInterno', 'like', "%{$buscar}%")
                ->orWhere('nombre', 'like', "%{$buscar}%")
                ->orWhere('descripcion', 'like', "%{$buscar}%"));
        }
        if ($filtros['marca'] > 0) {
            $consulta->where('fk_idMarca', $filtros['marca']);
        }
        // Ubicación: la zona (o el código completo, si la escribieron de corrido)
        if ($filtros['zona'] !== '') {
            $consulta->whereHas('ubicacion', fn ($q) => $q->where('pasillo', $filtros['zona'])->orWhere('codigoUbicacion', $filtros['zona']));
        }
        if ($filtros['anaquel'] !== '') {
            $consulta->whereHas('ubicacion', fn ($q) => $q->where('anaquel', 'like', "%{$filtros['anaquel']}%"));
        }
        if ($filtros['rack'] !== '') {
            $consulta->whereHas('ubicacion', fn ($q) => $q->where('rack', 'like', "%{$filtros['rack']}%"));
        }
        foreach (['compraDesde' => ['precioCompraActual', '>='], 'compraHasta' => ['precioCompraActual', '<='],
                  'ventaDesde' => ['precioVentaActual', '>='], 'ventaHasta' => ['precioVentaActual', '<=']] as $clave => [$columna, $signo]) {
            if ($filtros[$clave] !== null) {
                $consulta->where($columna, $signo, $filtros[$clave]);
            }
        }
        // Stock mínimo: el de la pieza (si no tiene, cuenta el de Configuración)
        if ($filtros['stockMinimo'] !== null) {
            $consulta->whereRaw('COALESCE(stockMinimo, ?) = ?', [Producto::stockMinimoPorDefecto(), (int) $filtros['stockMinimo']]);
        }
        if ($stockBajo) {
            $consulta->requierenAtencion();
        }

        $hayFiltros = $filtros['buscar'] !== '' || $filtros['marca'] || $filtros['zona'] !== '' || $filtros['anaquel'] !== ''
            || $filtros['rack'] !== '' || collect($filtros)->only(['compraDesde', 'compraHasta', 'ventaDesde', 'ventaHasta', 'stockMinimo'])->filter(fn ($v) => $v !== null)->isNotEmpty();

        $productos = $consulta->orderBy('nombre')->paginate(self::POR_PAGINA)->withQueryString();

        return view('almacenista.inicio', [
            'productos' => $productos,
            // Las piezas de esta página que tienen una edición o eliminación esperando autorización
            'pendientes' => Solicitud::whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)->pendientes()
                ->whereIn('fk_idProducto', $productos->pluck('idProducto'))->get()->keyBy('fk_idProducto'),
            'marcas' => Marca::activas()->get(),
            // Zonas para el filtro "Ubicación": las que tienen productos activos
            'zonas' => Ubicacion::whereHas('productos', fn ($q) => $q->where('activo', true))->get()
                ->map(fn ($u) => $u->zona())->filter()->unique()->sort()->values(),
            'filtros' => $filtros,
            'hayFiltros' => $hayFiltros,
            'stockBajo' => $stockBajo,
            'totalStockBajo' => Producto::requierenAtencion()->count(),
            'incidenciasAbiertas' => Solicitud::where('tipoSolicitud', Solicitud::INCIDENCIA)->whereIn('estado', [Solicitud::PENDIENTE, Solicitud::EN_REVISION])->count(),
            'tiposIncidencia' => \App\Models\Motivo::de(\App\Models\Motivo::INCIDENCIA)->get(),
            'pedidosPorSurtir' => \App\Models\Pedido::where('tipoPedido', \App\Models\Pedido::PEDIDO)->where('estadoPedido', \App\Models\Pedido::PENDIENTE)->count(),
        ]);
    }

    /* "12.50" → 12.5; vacío o algo raro → null (sin filtro) */
    private function numero(mixed $valor): ?float
    {
        $valor = trim((string) $valor);

        return $valor !== '' && is_numeric($valor) && (float) $valor >= 0 ? round((float) $valor, 2) : null;
    }
}
