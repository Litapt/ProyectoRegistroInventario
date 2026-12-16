<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/*
    Pedido o cotización (tipoPedido). Tabla: pedidos.
    Una cotización NO descuenta inventario: sólo guarda precios para el cliente.
*/
class Pedido extends Model
{
    public const PEDIDO = 'PEDIDO';
    public const COTIZACION = 'COTIZACION';

    /*
        Camino de un PEDIDO: el vendedor lo manda al ALMACÉN (PENDIENTE) → el almacenista junta las
        piezas y lo entrega a CAJA (SURTIDO) → el cajero lo cobra (CONVERTIDA). Antes de cobrarse
        se puede cancelar (CANCELADO). Una COTIZACIÓN sólo usa PENDIENTE / CONVERTIDA.
    */
    public const PENDIENTE = 'PENDIENTE';     // pedido: en almacén, por surtir · cotización: vigente
    public const SURTIDO = 'SURTIDO';         // el almacenista ya entregó las piezas a caja: falta cobrarlo
    public const ABIERTOS = [self::PENDIENTE, self::SURTIDO];   // pedidos que todavía no se cobran ni se cancelan
    public const CONVERTIDA = 'CONVERTIDA';   // ya se cobró como venta (fk_idVenta)
    public const CANCELADO = 'CANCELADO';     // pedido que se canceló antes de cobrarlo (motivo en observaciones)

    // Días que vale una cotización
    public const DIAS_VIGENCIA = 15;

    protected $table = 'pedidos';
    protected $primaryKey = 'idPedido';
    public $timestamps = false;

    protected $fillable = [
        'folio', 'tipoPedido', 'fk_idCliente', 'fk_idTrabajador', 'fechaEntrega', 'vigencia',
        'estadoPedido', 'subtotal', 'descuentoTotal', 'impuestosTotal', 'total', 'observaciones', 'fk_idVenta',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $modelo) {
            $modelo->fechaPedido ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'descuentoTotal' => 'decimal:2',
            'impuestosTotal' => 'decimal:2',
            'total' => 'decimal:2',
            'fechaPedido' => 'datetime',
            'fechaEntrega' => 'date',
            'vigencia' => 'date',
        ];
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'fk_idPedido', 'idPedido')->orderBy('idDetallePedido');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'fk_idVenta', 'idVenta');
    }

    /* Cotización todavía pendiente y dentro de su vigencia */
    public function estaVigente(): bool
    {
        return $this->estadoPedido === self::PENDIENTE
            && $this->vigencia !== null
            && $this->vigencia->copy()->endOfDay()->gte(now());
    }

    /*
        Renglones a los que NO les alcanzan las existencias (cambios del sistema, parte 39):
        el producto ya no existe, está desactivado o pide más piezas de las que hay.
        Una cotización con faltantes no se puede cobrar ni convertir en pedido.
    */
    public function faltantes(): \Illuminate\Support\Collection
    {
        $this->loadMissing('detalles.producto');

        return $this->detalles->filter(fn ($d) => !$d->producto || !$d->producto->activo || $d->cantidad > $d->producto->existencia)->values();
    }

    /* Los faltantes en palabras: "Balatas (pide 5 pzas, hay 2 pzas), …" */
    public function textoFaltantes(): string
    {
        return $this->faltantes()->map(fn ($d) => $d->producto
            ? "{$d->producto->nombre} (pide {$d->producto->conUnidad($d->cantidad)}, hay {$d->producto->conUnidad($d->producto->activo ? $d->producto->existencia : 0)})"
            : 'un producto que ya no existe')->implode(', ');
    }

    /*
        Quién entregó cada pedido a caja y cuándo (bitácora SURTIR), por idPedido.
        Así la caja ve que el pedido sí pasó por el almacén.
    */
    public static function quienesSurtieron(iterable $idsPedidos): \Illuminate\Support\Collection
    {
        return Bitacora::with('trabajador')->where('tabla', 'pedidos')->where('accion', 'SURTIR')
            ->whereIn('idRegistro', collect($idsPedidos)->all())->orderBy('idBitacora')->get()->keyBy('idRegistro');
    }

    /* % de descuento que tenía (se guardó en pesos) */
    public function porcentajeDescuento(): float
    {
        return (float) $this->subtotal > 0 ? round((float) $this->descuentoTotal / (float) $this->subtotal * 100, 2) : 0.0;
    }

    /*
        ¿El descuento de este pedido ya lo autorizó un gerente o administrador?
        (El vendedor lo pide al armarlo; así el cajero no lo vuelve a pedir al cobrar.)
        Lo que se autoriza es el PORCENTAJE: si después cambian las cantidades con el mismo %, sigue valiendo;
        si cambia el %, hay que autorizarlo otra vez.
    */
    public function descuentoAutorizado(): bool
    {
        if ((float) $this->descuentoTotal <= 0) {
            return true;
        }

        $registro = Bitacora::where('tabla', 'pedidos')->where('idRegistro', $this->idPedido)
            ->where('accion', 'AUTORIZAR_DESCUENTO')->latest('idBitacora')->first();

        return $registro && abs((float) ($registro->detalle['descuento'] ?? -1) - $this->porcentajeDescuento()) < 0.05;
    }

    public function nombreCliente(): string
    {
        return $this->cliente?->nombre() ?? 'Público en general';
    }

    public function piezas(): int
    {
        return (int) ($this->relationLoaded('detalles') ? $this->detalles->sum('cantidad') : $this->detalles()->sum('cantidad'));
    }

    /* Con qué datos se ve en la ventana "Ver detalles del pedido" */
    public function datosParaDetalle(): array
    {
        return [
            'folio' => $this->folio,
            'fecha' => $this->fechaPedido?->format('d/m/Y h:i a'),
            'cliente' => $this->nombreCliente(),
            'codigoCliente' => $this->cliente?->codigo(),
            'telefono' => $this->cliente?->telefono,
            'trabajador' => $this->trabajador?->nombreCompleto(),
            'productos' => $this->detalles->map(fn ($d) => [
                'codigo' => $d->producto?->codigoInterno,
                'nombre' => $d->producto?->nombre,
                'cantidad' => $d->producto ? $d->producto->conUnidad($d->cantidad) : $d->cantidad,
                'precio' => Producto::formatoPrecio($d->precioUnitario),
                'subtotal' => Producto::formatoPrecio($d->subtotal),
            ])->values()->all(),
            'subtotal' => Producto::formatoPrecio($this->subtotal),
            'descuento' => (float) $this->descuentoTotal > 0 ? '−' . Producto::formatoPrecio($this->descuentoTotal) : null,
            'iva' => Producto::formatoPrecio($this->impuestosTotal),
            'total' => Producto::formatoPrecio($this->total),
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class, 'fk_idCliente', 'idCliente');
    }

    public function trabajador(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class, 'fk_idTrabajador', 'idTrabajador');
    }
}
