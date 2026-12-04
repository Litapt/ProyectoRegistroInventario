<?php

namespace App\Support;

use App\Models\Bitacora;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\ModeloVehiculo;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Models\Trabajador;
use App\Models\Ubicacion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/*
    Editar y eliminar productos desde el ALMACENISTA (Figma: "Editar producto · 1 Editar / 2 Motivo /
    3 Autorización" y "Eliminar producto · 1 Confirmación / 2 Motivo / 3 Autorización").

    Siempre llevan un MOTIVO. En el paso 3:
      - "Autorizar": un gerente o administrador pone su correo y contraseña y el cambio se hace ya;
      - "Guardar solicitud": queda PENDIENTE (tabla solicitudes, tipo EDITAR_PRODUCTO o
        ELIMINAR_PRODUCTO). Después la autoriza un gerente o administrador, en "Consultar
        solicitudes" del almacenista (con su contraseña) o en su panel (Productos → Solicitudes).

    datosPropuestos de EDITAR_PRODUCTO:
      { "datos": {lo que se escribió}, "imagen": "foto-nueva.jpg" o null,
        "cambios": [{"campo": "Precio de venta", "antes": "$850.00", "despues": "$900.00"}, ...] }
    "Eliminar" no borra: desactiva el producto (se puede reactivar).
*/
class EdicionProducto
{
    /* La solicitud que todavía espera respuesta para ese producto (sólo puede haber una) */
    public static function pendienteDe(Producto $producto): ?Solicitud
    {
        return Solicitud::whereIn('tipoSolicitud', Solicitud::DE_INVENTARIO)->pendientes()
            ->where('fk_idProducto', $producto->idProducto)->latest('idSolicitud')->first();
    }

    /* Editar YA (con la autorización que se revisó antes) */
    public static function aplicar(Producto $producto, array $datos, ?string $imagenNueva, string $motivo, ?Trabajador $autorizo, ?Solicitud $solicitud = null): void
    {
        $imagenVieja = $producto->imagen;

        DB::transaction(function () use ($producto, $datos, $imagenNueva, $motivo, $autorizo, $solicitud) {
            $producto->fill(DatosProducto::columnas($datos, true));
            if ($imagenNueva !== null) {
                $producto->imagen = $imagenNueva;
            }

            $cambios = [];
            foreach ($producto->getDirty() as $campo => $nuevo) {
                $cambios[$campo] = ['antes' => $producto->getOriginal($campo), 'despues' => $nuevo];
            }

            $producto->fechaActualizacion = now();
            $producto->save();

            $producto->compatibilidades()->delete();
            DatosProducto::guardarVehiculos($producto, $datos['vehiculos'] ?? []);

            Bitacora::registrar('EDITAR', 'productos', $producto->idProducto, $cambios + array_filter([
                'motivo' => $motivo,
                'solicitud' => $solicitud?->folio,
            ]), $autorizo);
        });

        if ($imagenNueva !== null) {
            DatosProducto::borrarImagen($imagenVieja);
        }
    }

    /* "Guardar solicitud de cambios": no cambia nada todavía */
    public static function solicitarEdicion(Producto $producto, array $datos, ?string $imagenNueva, string $motivo, Trabajador $quien): Solicitud
    {
        return DB::transaction(function () use ($producto, $datos, $imagenNueva, $motivo, $quien) {
            self::revisarQueNoHayaOtra($producto);
            unset($datos['imagen']);

            $solicitud = Solicitud::create([
                'folio' => Folios::siguiente('SOLICITUD'),
                'tipoSolicitud' => Solicitud::EDITAR_PRODUCTO,
                'fk_idProducto' => $producto->idProducto,
                'fk_idTrabajadorSolicitante' => $quien->idTrabajador,
                'estado' => Solicitud::PENDIENTE,
                'motivo' => $motivo,
                'datosPropuestos' => [
                    'datos' => $datos,
                    'imagen' => $imagenNueva,
                    'cambios' => self::cambios($producto, $datos, $imagenNueva !== null),
                ],
            ]);

            Bitacora::registrar('SOLICITAR_EDICION', 'solicitudes', $solicitud->idSolicitud, [
                'folio' => $solicitud->folio, 'producto' => $producto->codigoInterno,
            ]);

            return $solicitud;
        });
    }

    /* Eliminar YA = desactivar (con la autorización que se revisó antes) */
    public static function eliminar(Producto $producto, string $motivo, ?Trabajador $autorizo, ?Solicitud $solicitud = null): void
    {
        DB::transaction(function () use ($producto, $motivo, $autorizo, $solicitud) {
            $producto = Producto::whereKey($producto->idProducto)->lockForUpdate()->firstOrFail();
            if (!$producto->activo) {
                throw ValidationException::withMessages(['producto' => "«{$producto->nombre}» ya estaba eliminado (desactivado)."]);
            }

            $producto->activo = false;
            $producto->fechaActualizacion = now();
            $producto->save();

            Bitacora::registrar('DESACTIVAR', 'productos', $producto->idProducto, array_filter([
                'codigo' => $producto->codigoInterno,
                'nombre' => $producto->nombre,
                'motivo' => $motivo,
                'solicitud' => $solicitud?->folio,
            ]), $autorizo);
        });
    }

    public static function solicitarEliminacion(Producto $producto, string $motivo, Trabajador $quien): Solicitud
    {
        return DB::transaction(function () use ($producto, $motivo, $quien) {
            self::revisarQueNoHayaOtra($producto);

            $solicitud = Solicitud::create([
                'folio' => Folios::siguiente('SOLICITUD'),
                'tipoSolicitud' => Solicitud::ELIMINAR_PRODUCTO,
                'fk_idProducto' => $producto->idProducto,
                'fk_idTrabajadorSolicitante' => $quien->idTrabajador,
                'estado' => Solicitud::PENDIENTE,
                'motivo' => $motivo,
            ]);

            Bitacora::registrar('SOLICITAR_ELIMINACION', 'solicitudes', $solicitud->idSolicitud, [
                'folio' => $solicitud->folio, 'producto' => $producto->codigoInterno,
            ]);

            return $solicitud;
        });
    }

    /*
        Autorizar una solicitud guardada: se hace lo que se pidió con $responsable como quien autorizó.
        Los datos se revisan otra vez (algo pudo cambiar mientras esperaba: otro producto tomó el código...).
    */
    public static function aprobar(Solicitud $solicitud, Trabajador $responsable): Solicitud
    {
        return DB::transaction(function () use ($solicitud, $responsable) {
            $solicitud = self::bloqueada($solicitud);
            $producto = Producto::whereKey($solicitud->fk_idProducto)->lockForUpdate()->firstOrFail();

            if ($solicitud->tipoSolicitud === Solicitud::EDITAR_PRODUCTO) {
                if (!$producto->activo) {
                    throw ValidationException::withMessages(['solicitud' => "«{$producto->nombre}» está eliminado (desactivado): ya no se puede editar."]);
                }
                $datos = $solicitud->datosPropuestos['datos'] ?? [];
                $validador = DatosProducto::validador($datos, $producto, true);
                if ($validador->fails()) {
                    throw ValidationException::withMessages(['solicitud' => 'Los datos ya no son válidos: ' . $validador->errors()->first() . ' Recházala y pide que la hagan de nuevo.']);
                }
                self::aplicar($producto, $validador->validated(), $solicitud->datosPropuestos['imagen'] ?? null, (string) $solicitud->motivo, $responsable, $solicitud);
            } else {
                self::eliminar($producto, (string) $solicitud->motivo, $responsable, $solicitud);
            }

            $solicitud->fill([
                'estado' => Solicitud::APROBADA,
                'fk_idTrabajadorResponsable' => $responsable->idTrabajador,
                'fechaResolucion' => now(),
            ])->save();

            return $solicitud;
        });
    }

    /* Rechazar: el producto queda igual (y la foto nueva que se había subido se borra) */
    public static function rechazar(Solicitud $solicitud, Trabajador $responsable, ?string $respuesta): Solicitud
    {
        $solicitud = DB::transaction(function () use ($solicitud, $responsable, $respuesta) {
            $solicitud = self::bloqueada($solicitud);
            $respuesta = trim((string) $respuesta);

            $solicitud->fill([
                'estado' => Solicitud::RECHAZADA,
                'fk_idTrabajadorResponsable' => $responsable->idTrabajador,
                'fechaResolucion' => now(),
                'datosPropuestos' => array_merge($solicitud->datosPropuestos ?? [], ['respuesta' => $respuesta === '' ? null : mb_substr($respuesta, 0, 500)]),
            ])->save();

            Bitacora::registrar('RECHAZAR', 'solicitudes', $solicitud->idSolicitud, ['folio' => $solicitud->folio]);

            return $solicitud;
        });

        DatosProducto::borrarImagen($solicitud->datosPropuestos['imagen'] ?? null);

        return $solicitud;
    }

    /*
        Lo que cambiaría, en palabras, para mostrarlo antes de autorizar:
        [['campo' => 'Precio de venta', 'antes' => '$850.00', 'despues' => '$900.00'], ...]
    */
    public static function cambios(Producto $producto, array $datos, bool $imagenNueva): array
    {
        $producto->loadMissing(['categoria', 'marca', 'ubicacion', 'compatibilidades', 'unidad']);
        $dinero = fn ($n) => Producto::formatoPrecio((float) $n);
        $minimo = fn ($n) => $n === null || $n === '' ? 'General (' . Producto::stockMinimoPorDefecto() . ')' : (string) (int) $n;
        $ubicacionNueva = implode(' · ', array_filter([trim((string) ($datos['zona'] ?? '')), mb_strtoupper(trim((string) ($datos['anaquel'] ?? ''))), mb_strtoupper(trim((string) ($datos['rack'] ?? '')))]));

        $comparar = [
            'Código / SKU' => [$producto->codigoInterno, $datos['codigo'] ?? ''],
            'Nombre' => [$producto->nombre, $datos['nombre'] ?? ''],
            'Categoría' => [$producto->categoria?->nombre, Categoria::find($datos['categoria'] ?? 0)?->nombre],
            'Marca' => [$producto->marca?->nombre, Marca::find($datos['marca'] ?? 0)?->nombre],
            'Precio de compra' => [$dinero($producto->precioCompraActual), $dinero($datos['precioCompra'] ?? 0)],
            'Precio de venta' => [$dinero($producto->precioVentaActual), $dinero($datos['precioVenta'] ?? 0)],
            'Stock mínimo' => [$minimo($producto->stockMinimo), $minimo($datos['stockMinimo'] ?? null)],
            'Unidad de medida' => [$producto->unidad?->nombre ?? 'Pieza', \App\Models\UnidadMedida::find($datos['unidad'] ?? 0)?->nombre ?? 'Pieza'],
            'Ubicación' => [self::textoUbicacion($producto->ubicacion), $ubicacionNueva ?: 'Sin asignar'],
            'Descripción' => [(string) $producto->descripcion ?: '—', trim((string) ($datos['descripcion'] ?? '')) ?: '—'],
            'Vehículos compatibles' => [self::textoVehiculos($producto->compatibilidades->map(fn ($c) => ['modelo' => $c->fk_idModeloVehiculo, 'desde' => $c->anioDesde, 'hasta' => $c->anioHasta])->all()),
                self::textoVehiculos($datos['vehiculos'] ?? [])],
        ];

        $cambios = [];
        foreach ($comparar as $campo => [$antes, $despues]) {
            if ((string) $antes !== (string) $despues) {
                $cambios[] = ['campo' => $campo, 'antes' => (string) $antes, 'despues' => (string) $despues];
            }
        }
        if ($imagenNueva) {
            $cambios[] = ['campo' => 'Imagen', 'antes' => $producto->imagen ? 'La actual' : 'Sin imagen', 'despues' => 'Imagen nueva'];
        }

        return $cambios;
    }

    private static function textoUbicacion(?Ubicacion $ubicacion): string
    {
        if (!$ubicacion || $ubicacion->texto() === '') {
            return 'Sin asignar';
        }

        return $ubicacion->pasillo !== null || $ubicacion->anaquel !== null || $ubicacion->rack !== null
            ? implode(' · ', array_filter([$ubicacion->pasillo, $ubicacion->anaquel, $ubicacion->rack]))
            : $ubicacion->texto();
    }

    private static function textoVehiculos(array $vehiculos): string
    {
        if ($vehiculos === []) {
            return 'Universal';
        }

        $modelos = ModeloVehiculo::with('marca')->whereKey(array_column($vehiculos, 'modelo'))->get()->keyBy('idModeloVehiculo');

        return collect($vehiculos)->map(function ($v) use ($modelos) {
            $modelo = $modelos[(int) $v['modelo']] ?? null;
            $anios = $v['desde'] . (!empty($v['hasta']) ? '–' . $v['hasta'] : '');

            return trim(($modelo?->marca?->nombre ?? '') . ' ' . ($modelo?->nombre ?? '?')) . ' ' . $anios;
        })->sort()->implode(', ');
    }

    private static function revisarQueNoHayaOtra(Producto $producto): void
    {
        $otra = self::pendienteDe($producto);
        if ($otra) {
            throw ValidationException::withMessages(['producto' => "«{$producto->nombre}» ya tiene la solicitud {$otra->folio} esperando autorización. Espera a que la resuelvan."]);
        }
    }

    private static function bloqueada(Solicitud $solicitud): Solicitud
    {
        $solicitud = Solicitud::whereKey($solicitud->idSolicitud)->lockForUpdate()->firstOrFail();
        abort_unless(in_array($solicitud->tipoSolicitud, Solicitud::DE_INVENTARIO, true), 404);

        if ($solicitud->estado !== Solicitud::PENDIENTE) {
            throw ValidationException::withMessages(['solicitud' => "La solicitud {$solicitud->folio} ya se había resuelto."]);
        }

        return $solicitud;
    }
}
