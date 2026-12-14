<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/*
    Una solicitud que un gerente o administrador debe aceptar (tabla: solicitudes).
    - EDITAR_VENTA: lo que se pide cambiar va en datosPropuestos (JSON):
        { "cliente": 3, "descuento": 10, "productos": [{"id": 5, "cantidad": 2}], "antes": {...} }
    - DEVOLUCION: un producto (fk_idProducto, cantidad, fk_idMotivo) que el cliente regresó;
      datosPropuestos: { "reembolso": 98.60, "regresaInventario": true }
    - CANCELAR_VENTA: el vendedor pide cancelar una venta (fk_idVenta, fk_idMotivo, comentario).
    - Las DEVOLUCION y CANCELAR_VENTA que pide el vendedor nacen PENDIENTES; un gerente o
      administrador las acepta (se hace la devolución o la cancelación) o las rechaza.
      Su respuesta al rechazar va en datosPropuestos["respuesta"].
    - EDITAR_PRODUCTO / ELIMINAR_PRODUCTO: el almacenista guardó la edición o la eliminación de un
      producto sin autorización en el momento. motivo = por qué; datosPropuestos de la edición:
      { "datos": {...}, "imagen": "foto.jpg", "cambios": [{"campo", "antes", "despues"}] }
      (App\Support\EdicionProducto).
    - INCIDENCIA: un producto con un problema (dañado, defectuoso, diferencia de inventario...).
      motivo = la descripción; prioridad ALTA/MEDIA/BAJA; estado PENDIENTE → EN_REVISION → RESUELTA;
      comentario = cómo se resolvió; datosPropuestos: { "piezasDadasDeBaja": 2 }
*/
class Solicitud extends Model
{
    public const EDITAR_VENTA = 'EDITAR_VENTA';
    public const DEVOLUCION = 'DEVOLUCION';
    public const INCIDENCIA = 'INCIDENCIA';
    public const CANCELAR_VENTA = 'CANCELAR_VENTA';
    public const EDITAR_PRODUCTO = 'EDITAR_PRODUCTO';
    public const ELIMINAR_PRODUCTO = 'ELIMINAR_PRODUCTO';

    // Las que se deciden en «Solicitudes» (menú lateral) (las incidencias van en Alertas)
    public const DE_VENTAS = [self::EDITAR_VENTA, self::DEVOLUCION, self::CANCELAR_VENTA];
    // Las que un gerente o administrador acepta o rechaza ahí. Las DEVOLUCIONES que pide el vendedor
    // se terminan en CAJA (cambios del sistema, parte seis): el cajero regresa el dinero.
    public const QUE_DECIDE_UN_SUPERIOR = [self::EDITAR_VENTA, self::CANCELAR_VENTA];
    // Las del almacenista que se autorizan después (App\Support\EdicionProducto)
    public const DE_INVENTARIO = [self::EDITAR_PRODUCTO, self::ELIMINAR_PRODUCTO];
    public const TIPOS = [self::EDITAR_VENTA => 'Editar venta', self::DEVOLUCION => 'Devolución', self::CANCELAR_VENTA => 'Cancelar venta', self::INCIDENCIA => 'Incidencia',
        self::EDITAR_PRODUCTO => 'Edición', self::ELIMINAR_PRODUCTO => 'Eliminación'];

    public const PENDIENTE = 'PENDIENTE';
    public const APROBADA = 'APROBADA';
    public const RECHAZADA = 'RECHAZADA';
    public const EN_REVISION = 'EN_REVISION';   // incidencias
    public const RESUELTA = 'RESUELTA';         // incidencias

    public const PRIORIDADES = ['ALTA' => 'Alta', 'MEDIA' => 'Media', 'BAJA' => 'Baja'];

    protected $table = 'solicitudes';
    protected $primaryKey = 'idSolicitud';
    public $timestamps = false;

    protected $fillable = [
        'folio', 'tipoSolicitud', 'fk_idCliente', 'fk_idVenta', 'fk_idProducto', 'cantidad',
        'fk_idTrabajadorSolicitante', 'fk_idTrabajadorResponsable', 'estado', 'prioridad',
        'fk_idMotivo', 'motivo', 'comentario', 'datosPropuestos', 'fechaResolucion',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $modelo) {
            $modelo->fechaSolicitud ??= now();
        });
    }

    protected function casts(): array
    {
        return [
            'datosPropuestos' => 'array',
            'fechaSolicitud' => 'datetime',
            'fechaResolucion' => 'datetime',
        ];
    }

    public function tipoTexto(): string
    {
        return self::TIPOS[$this->tipoSolicitud] ?? $this->tipoSolicitud;
    }

    /* Lo que contestó el gerente o administrador al rechazar */
    public function respuesta(): ?string
    {
        return $this->tipoSolicitud === self::EDITAR_VENTA ? $this->comentario : ($this->datosPropuestos['respuesta'] ?? null);
    }

    /* [['campo' => 'Precio de venta', 'antes' => '$850.00', 'despues' => '$900.00'], ...] */
    public function cambiosProducto(): array
    {
        return $this->datosPropuestos['cambios'] ?? [];
    }

    /* Lo que la ventana "Detalle de la solicitud" (inventario) necesita */
    public function datosDetalleInventario(): array
    {
        return [
            'folio' => $this->folio,
            'tipo' => $this->tipoTexto(),
            'producto' => $this->producto?->nombre,
            'codigo' => $this->producto?->codigoInterno,
            'motivo' => $this->motivo,
            'cambios' => $this->cambiosProducto(),
            'solicito' => $this->solicitante?->nombreCompleto(),
            'fecha' => $this->fechaSolicitud?->format('d/m/Y h:i a'),
            'estado' => $this->estado,
            'responsable' => $this->responsable?->nombreCompleto(),
            'fechaResolucion' => $this->fechaResolucion?->format('d/m/Y h:i a'),
            'respuesta' => $this->respuesta() ?? ($this->tipoSolicitud === self::INCIDENCIA ? $this->comentario : null),
            // Lo que se hará al autorizar (eliminación e incidencia; la edición muestra sus cambios)
            'aviso' => match ($this->tipoSolicitud) {
                self::INCIDENCIA => 'Incidencia «' . ($this->motivoDe?->nombre ?? 'sin tipo') . '» · ' . $this->cantidad . ' ' . ((int) $this->cantidad === 1 ? 'pieza' : 'piezas')
                    . ' · prioridad ' . mb_strtolower(self::PRIORIDADES[$this->prioridad] ?? '') . '. Al resolverla, el gerente o administrador decide cuántas piezas se dan de baja.',
                self::ELIMINAR_PRODUCTO => 'Se pide eliminar (desactivar) este producto del inventario.',
                default => null,
            },
        ];
    }

    public function scopePendientes(Builder $query): Builder
    {
        return $query->where('estado', self::PENDIENTE);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'fk_idVenta', 'idVenta');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'fk_idProducto', 'idProducto');
    }

    public function motivoDe(): BelongsTo
    {
        return $this->belongsTo(Motivo::class, 'fk_idMotivo', 'idMotivo');
    }

    /*
        Las devoluciones que el vendedor manda juntas (varios productos de una venta) comparten un "lote":
        en caja se revisan y se terminan juntas. Las viejas (sin lote) son un lote ellas solas.
    */
    public function lote(): string
    {
        return (string) ($this->datosPropuestos['lote'] ?? 'S' . $this->idSolicitud);
    }

    /*
        Las devoluciones REGISTRADAS que salieron junto con ésta (mismo lote y misma venta),
        para imprimirlas en un solo comprobante. Una devolución sin lote viene sola.
    */
    public function devolucionesDelMismoLote(): \Illuminate\Support\Collection
    {
        if (!isset($this->datosPropuestos['lote'])) {
            return collect([$this]);
        }

        return self::where('tipoSolicitud', self::DEVOLUCION)->where('estado', self::APROBADA)
            ->where('fk_idVenta', $this->fk_idVenta)->orderBy('idSolicitud')->get()
            ->filter(fn ($s) => $s->lote() === $this->lote())->values();
    }

    public function reembolso(): float
    {
        return (float) ($this->datosPropuestos['reembolso'] ?? 0);
    }

    /* Lo que la ventana "Detalle de la incidencia" necesita */
    public function datosIncidencia(): array
    {
        return [
            'folio' => $this->folio,
            'estado' => $this->estado,
            'fecha' => $this->fechaSolicitud?->format('d/m/Y h:i a'),
            'tipo' => $this->motivoDe?->nombre,
            'prioridad' => self::PRIORIDADES[$this->prioridad] ?? '—',
            'producto' => $this->producto?->nombre,
            'codigo' => $this->producto?->codigoInterno,
            'existencia' => $this->producto?->existencia ?? 0,
            'cantidad' => $this->cantidad,
            'descripcion' => $this->motivo,
            'reporto' => $this->solicitante?->nombreCompleto(),
            'responsable' => $this->responsable?->nombreCompleto(),
            'resolucion' => $this->comentario,
            'fechaResolucion' => $this->fechaResolucion?->format('d/m/Y h:i a'),
            'piezasDeBaja' => (int) ($this->datosPropuestos['piezasDadasDeBaja'] ?? 0),
        ];
    }

    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class, 'fk_idTrabajadorSolicitante', 'idTrabajador');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Trabajador::class, 'fk_idTrabajadorResponsable', 'idTrabajador');
    }

    public function estaPendiente(): bool
    {
        return $this->estado === self::PENDIENTE;
    }
}
