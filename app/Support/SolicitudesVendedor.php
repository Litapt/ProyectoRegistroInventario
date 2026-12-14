<?php

namespace App\Support;

use App\Models\Bitacora;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
    Solicitudes que manda el VENDEDOR sobre una venta ya cobrada:
      - DEVOLUCION:     un producto que el cliente regresa (cantidad, motivo, si las piezas están bien).
      - CANCELAR_VENTA: cancelar toda la venta (motivo).

    Nacen PENDIENTES.
      - DEVOLUCION (cambios del sistema, parte seis): el vendedor marca uno o varios productos del pedido,
        cada uno con sus piezas y su motivo (solicitarDevoluciones). Se van a CAJA juntos (mismo "lote"):
        el cajero los revisa y, con la autorización de un gerente o administrador, regresa el dinero
        (terminarEnCaja) o los rechaza (rechazarEnCaja).
      - CANCELAR_VENTA: en Solicitudes (menú lateral) un gerente o administrador la acepta
        (RegistroVenta::cancelarVenta, con él como quien autorizó) o la rechaza.
    Si la rechazan, la venta queda igual y el vendedor ve la respuesta en "Consultar solicitudes".
*/
class SolicitudesVendedor
{
    public static function solicitarDevolucion(Venta $venta, int $idProducto, int $cantidad, int $idMotivo, ?string $comentario, bool $regresaInventario, Trabajador $quien): Solicitud
    {
        return DB::transaction(function () use ($venta, $idProducto, $cantidad, $idMotivo, $comentario, $regresaInventario, $quien) {
            $venta = Venta::with(['detalles', 'devoluciones'])->whereKey($venta->idVenta)->lockForUpdate()->firstOrFail();
            self::revisarVenta($venta, 'devolucion');
            if ($venta->tieneSaldo()) {
                throw ValidationException::withMessages(['devolucion' => "La venta {$venta->folio} todavía tiene saldo pendiente: primero que liquide."]);
            }

            $renglon = $venta->detalles->firstWhere('fk_idProducto', $idProducto);
            if (!$renglon) {
                throw ValidationException::withMessages(['devolucion' => 'Ese producto no está en la venta.']);
            }

            // Lo vendido − lo ya devuelto − lo que ya se pidió y sigue pendiente
            $pedidas = (int) Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->pendientes()
                ->where('fk_idVenta', $venta->idVenta)->where('fk_idProducto', $idProducto)->sum('cantidad');
            $disponibles = $renglon->cantidad - ($venta->piezasDevueltas()[$idProducto] ?? 0) - $pedidas;
            if ($cantidad < 1 || $cantidad > $disponibles) {
                throw ValidationException::withMessages(['devolucion' => $disponibles > 0
                    ? "De ese producto sólo se pueden pedir {$disponibles} " . ($disponibles === 1 ? 'pieza' : 'piezas') . ($pedidas > 0 ? " ({$pedidas} ya están en otra solicitud)." : '.')
                    : 'De ese producto ya no quedan piezas para devolver (o ya están en otra solicitud).']);
            }

            $solicitud = Solicitud::create([
                'folio' => Folios::siguiente('SOLICITUD'),
                'tipoSolicitud' => Solicitud::DEVOLUCION,
                'fk_idVenta' => $venta->idVenta,
                'fk_idCliente' => $venta->fk_idCliente,
                'fk_idProducto' => $idProducto,
                'cantidad' => $cantidad,
                'fk_idTrabajadorSolicitante' => $quien->idTrabajador,
                'estado' => Solicitud::PENDIENTE,
                'fk_idMotivo' => $idMotivo,
                'comentario' => self::limpio($comentario),
                'datosPropuestos' => [
                    'regresaInventario' => $regresaInventario,
                    // Aproximado para la lista; al aceptarla se calcula el exacto
                    'reembolso' => round((float) $renglon->totalLinea * $cantidad / $renglon->cantidad, 2),
                ],
            ]);

            Bitacora::registrar('SOLICITAR_DEVOLUCION', 'solicitudes', $solicitud->idSolicitud, [
                'folio' => $solicitud->folio, 'venta' => $venta->folio, 'producto' => $idProducto, 'cantidad' => $cantidad,
            ]);

            return $solicitud;
        });
    }

    /*
        Varios productos de la misma venta en una sola vez. $productos: lista de
        ['producto' => id, 'cantidad' => n, 'motivo' => id, 'regresaInventario' => bool].
        Se guardan todos o ninguno, con el mismo lote (el folio de la primera).
    */
    public static function solicitarDevoluciones(Venta $venta, array $productos, ?string $comentario, Trabajador $quien): \Illuminate\Support\Collection
    {
        if (count($productos) === 0) {
            throw ValidationException::withMessages(['devolucion' => 'Marca al menos un producto para devolver.']);
        }
        if (count(array_unique(array_column($productos, 'producto'))) !== count($productos)) {
            throw ValidationException::withMessages(['devolucion' => 'Cada producto va una sola vez.']);
        }

        return DB::transaction(function () use ($venta, $productos, $comentario, $quien) {
            $solicitudes = collect($productos)->map(fn ($p) => self::solicitarDevolucion($venta, (int) $p['producto'], (int) $p['cantidad'],
                (int) $p['motivo'], $comentario, (bool) $p['regresaInventario'], $quien));

            $lote = $solicitudes->first()->folio;
            $solicitudes->each(fn ($s) => $s->forceFill(['datosPropuestos' => array_merge($s->datosPropuestos ?? [], ['lote' => $lote])])->save());

            return $solicitudes;
        });
    }

    /* Las devoluciones PENDIENTES del mismo lote que $una (las que el vendedor mandó juntas) */
    public static function loteDe(Solicitud $una): \Illuminate\Support\Collection
    {
        abort_unless($una->tipoSolicitud === Solicitud::DEVOLUCION, 404);

        return Solicitud::where('tipoSolicitud', Solicitud::DEVOLUCION)->pendientes()
            ->where('fk_idVenta', $una->fk_idVenta)->orderBy('idSolicitud')->get()
            ->filter(fn ($s) => $s->lote() === $una->lote())->values();
    }

    /*
        CAJA: el cajero termina la devolución que mandó el vendedor (todo el lote), con la autorización
        de un gerente o administrador ($autorizo). En $regresan (idSolicitud => bool) dice si las piezas
        que recibió están bien y vuelven al inventario. Se registra con App\Support\DevolucionVenta.
    */
    public static function terminarEnCaja(Solicitud $una, array $regresan, Trabajador $cajero, Trabajador $autorizo): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($una, $regresan, $cajero, $autorizo) {
            $lote = self::loteDe($una);
            if ($lote->isEmpty()) {
                throw ValidationException::withMessages(['devolucion' => "La solicitud {$una->folio} ya se había resuelto."]);
            }

            return $lote->map(function (Solicitud $s) use ($regresan, $cajero, $autorizo) {
                $loteDeEsta = $s->lote();
                $hecha = DevolucionVenta::registrar(
                    $s->venta,
                    (int) $s->fk_idProducto,
                    (int) $s->cantidad,
                    (int) $s->fk_idMotivo,
                    $s->comentario,
                    (bool) ($regresan[$s->idSolicitud] ?? ($s->datosPropuestos['regresaInventario'] ?? true)),
                    Trabajador::find($s->fk_idTrabajadorSolicitante) ?? $cajero,
                    $autorizo,
                    $s,
                );
                $hecha->forceFill(['datosPropuestos' => array_merge($hecha->datosPropuestos ?? [], ['lote' => $loteDeEsta, 'cajero' => $cajero->idTrabajador])])->save();

                return $hecha;
            });
        });
    }

    /* CAJA: el cajero rechaza todo el lote (la venta queda igual; el vendedor ve la respuesta) */
    public static function rechazarEnCaja(Solicitud $una, Trabajador $cajero, ?string $respuesta): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($una, $cajero, $respuesta) {
            $lote = self::loteDe($una);
            if ($lote->isEmpty()) {
                throw ValidationException::withMessages(['devolucion' => "La solicitud {$una->folio} ya se había resuelto."]);
            }

            return $lote->map(function (Solicitud $s) use ($cajero, $respuesta) {
                $hecha = self::rechazar($s, $cajero, $respuesta);
                $hecha->forceFill(['datosPropuestos' => array_merge($hecha->datosPropuestos ?? [], ['cajero' => $cajero->idTrabajador])])->save();

                return $hecha;
            });
        });
    }

    public static function solicitarCancelacion(Venta $venta, int $idMotivo, ?string $comentario, Trabajador $quien): Solicitud
    {
        return DB::transaction(function () use ($venta, $idMotivo, $comentario, $quien) {
            $venta = Venta::whereKey($venta->idVenta)->lockForUpdate()->firstOrFail();
            self::revisarVenta($venta, 'cancelar');

            if (Solicitud::where('tipoSolicitud', Solicitud::CANCELAR_VENTA)->pendientes()->where('fk_idVenta', $venta->idVenta)->exists()) {
                throw ValidationException::withMessages(['cancelar' => "Ya pediste cancelar la venta {$venta->folio}: está esperando respuesta."]);
            }

            $solicitud = Solicitud::create([
                'folio' => Folios::siguiente('SOLICITUD'),
                'tipoSolicitud' => Solicitud::CANCELAR_VENTA,
                'fk_idVenta' => $venta->idVenta,
                'fk_idCliente' => $venta->fk_idCliente,
                'fk_idTrabajadorSolicitante' => $quien->idTrabajador,
                'estado' => Solicitud::PENDIENTE,
                'fk_idMotivo' => $idMotivo,
                'comentario' => self::limpio($comentario),
            ]);

            Bitacora::registrar('SOLICITAR_CANCELACION', 'solicitudes', $solicitud->idSolicitud, [
                'folio' => $solicitud->folio, 'venta' => $venta->folio,
            ]);

            return $solicitud;
        });
    }

    /* "Aceptar" en Solicitudes: se hace lo que se pidió, con $responsable como quien autorizó */
    public static function aprobar(Solicitud $solicitud, Trabajador $responsable): Solicitud
    {
        $solicitante = Trabajador::find($solicitud->fk_idTrabajadorSolicitante) ?? $responsable;

        if ($solicitud->tipoSolicitud === Solicitud::CANCELAR_VENTA) {
            return DB::transaction(function () use ($solicitud, $solicitante, $responsable) {
                $solicitud = Solicitud::whereKey($solicitud->idSolicitud)->lockForUpdate()->firstOrFail();
                if ($solicitud->estado !== Solicitud::PENDIENTE) {
                    throw ValidationException::withMessages(['solicitud' => "La solicitud {$solicitud->folio} ya se había resuelto."]);
                }

                // Se pidió dentro del plazo: aunque se apruebe después, se respeta
                RegistroVenta::cancelarVenta($solicitud->venta, (int) $solicitud->fk_idMotivo, $solicitud->comentario, $solicitante, $responsable, false);

                $solicitud->fill([
                    'estado' => Solicitud::APROBADA,
                    'fk_idTrabajadorResponsable' => $responsable->idTrabajador,
                    'fechaResolucion' => now(),
                ])->save();

                return $solicitud;
            });
        }

        throw ValidationException::withMessages(['solicitud' => $solicitud->tipoSolicitud === Solicitud::DEVOLUCION
            ? 'Las devoluciones que piden los vendedores se terminan en caja.'
            : 'Esa solicitud no se resuelve aquí.']);
    }

    /* "Rechazar": la venta queda igual; la respuesta la ve el vendedor */
    public static function rechazar(Solicitud $solicitud, Trabajador $responsable, ?string $respuesta): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $responsable, $respuesta) {
            $solicitud = Solicitud::whereKey($solicitud->idSolicitud)->lockForUpdate()->firstOrFail();
            if ($solicitud->estado !== Solicitud::PENDIENTE) {
                throw ValidationException::withMessages(['solicitud' => "La solicitud {$solicitud->folio} ya se había resuelto."]);
            }

            $solicitud->fill([
                'estado' => Solicitud::RECHAZADA,
                'fk_idTrabajadorResponsable' => $responsable->idTrabajador,
                'fechaResolucion' => now(),
                'datosPropuestos' => array_merge($solicitud->datosPropuestos ?? [], ['respuesta' => self::limpio($respuesta)]),
            ])->save();

            Bitacora::registrar('RECHAZAR', 'solicitudes', $solicitud->idSolicitud, ['folio' => $solicitud->folio]);

            return $solicitud;
        });
    }

    private static function revisarVenta(Venta $venta, string $campo): void
    {
        if ($venta->estaCancelada()) {
            throw ValidationException::withMessages([$campo => "La venta {$venta->folio} ya está cancelada."]);
        }
        // Pasado el plazo de Configuración (30 días si no se ha cambiado), ya no se puede pedir
        if (!$venta->dentroDelPlazo()) {
            throw ValidationException::withMessages([$campo => $venta->mensajeFueraDePlazo()]);
        }
    }

    private static function limpio(?string $texto): ?string
    {
        return $texto !== null && trim($texto) !== '' ? mb_substr(trim($texto), 0, 500) : null;
    }
}
