<?php

namespace App\Support;

use App\Models\Producto;
use App\Models\Ubicacion;
use App\Models\UnidadMedida;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/*
    Los datos de un producto: cómo se revisan y cómo se guardan. Lo usan:
      - Productos del administrador y del gerente (ventana Registrar / Editar): la ubicación va en partes
        (zona, anaquel y rack), igual que con el almacenista;
      - el almacenista (pantallas Registrar / Editar), que además lleva descripción; sus ediciones pueden quedar como solicitud y aplicarse después
        (App\Support\EdicionProducto).
*/
class DatosProducto
{
    public const CARPETA_IMAGENES = 'imagenes/productos';

    // Nombres de los campos como se ven en pantalla (para los mensajes de error)
    public const CAMPOS = [
        'codigo' => 'código / SKU',
        'nombre' => 'nombre',
        'categoria' => 'categoría',
        'marca' => 'marca',
        'precioCompra' => 'precio de compra',
        'precioVenta' => 'precio de venta',
        'stockInicial' => 'stock inicial',
        'stockMinimo' => 'stock mínimo',
        'unidad' => 'unidad de medida',
        'ubicacion' => 'ubicación en almacén',
        'vehiculos' => 'vehículos compatibles',
        'vehiculos.*.modelo' => 'modelo del vehículo',
        'vehiculos.*.desde' => 'año inicial del vehículo',
        'vehiculos.*.hasta' => 'año final del vehículo',
        'imagen' => 'imagen del producto',
        'descripcion' => 'descripción',
        'zona' => 'ubicación (zona)',
        'anaquel' => 'anaquel',
        'rack' => 'rack',
    ];

    /*
        Reglas de Registrar y Editar ($producto = null al registrar).
        $enPartes = true: zona, anaquel, rack y descripción (pantallas del almacenista).
    */
    public static function validador(array $entrada, ?Producto $producto, bool $enPartes): \Illuminate\Validation\Validator
    {
        // Antes de revisar: código en mayúsculas y sin espacios en las orillas
        $entrada['codigo'] = mb_strtoupper(trim((string) ($entrada['codigo'] ?? '')));
        $entrada['nombre'] = trim((string) ($entrada['nombre'] ?? ''));

        $anioMaximo = (int) now()->year + 1;

        $reglas = [
            'codigo' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9][A-Z0-9-]*$/',
                Rule::unique('productos', 'codigoInterno')->ignore($producto?->idProducto, 'idProducto')],
            'nombre' => ['required', 'string', 'max:150'],
            'categoria' => ['required', 'integer', Rule::exists('categorias', 'idCategoria')->where('activo', true)],
            'marca' => ['required', 'integer', Rule::exists('marcas', 'idMarca')->where('activo', true)],
            'precioCompra' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'precioVenta' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999.99'],
            'stockMinimo' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'unidad' => ['nullable', 'integer', Rule::exists('unidadesMedida', 'idUnidadMedida')->where('activo', true)],
            'vehiculos' => ['nullable', 'array', 'max:30'],
            'vehiculos.*.modelo' => ['required', 'integer', Rule::exists('modelosVehiculo', 'idModeloVehiculo')->where('activo', true)],
            'vehiculos.*.desde' => ['required', 'integer', 'min:1950', "max:{$anioMaximo}"],
            'vehiculos.*.hasta' => ['nullable', 'integer', 'min:1950', "max:{$anioMaximo}", 'gte:vehiculos.*.desde'],
            'imagen' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:5120'],
        ];

        if ($enPartes) {
            $reglas += [
                'descripcion' => ['nullable', 'string', 'max:500'],
                // Juntas forman el código de la ubicación (máximo 40 letras)
                'zona' => ['nullable', 'string', 'max:16'],
                'anaquel' => ['nullable', 'string', 'max:9', 'regex:/^[A-Za-z0-9-]*$/'],
                'rack' => ['nullable', 'string', 'max:9', 'regex:/^[A-Za-z0-9-]*$/'],
            ];
        } else {
            $reglas['ubicacion'] = ['nullable', 'string', 'max:40'];
        }

        // El stock sólo se escribe al registrar; después cambia con "Ajuste de stock"
        if ($producto === null) {
            $reglas['stockInicial'] = ['required', 'integer', 'min:0', 'max:999999'];
        }

        $mensajes = MensajesValidacion::MENSAJES + [
            'codigo.regex' => 'El código / SKU sólo puede llevar letras, números y guiones (ej. FR-BOS-001).',
            'vehiculos.*.hasta.gte' => 'El año final del vehículo no puede ser menor que el inicial.',
            'imagen.mimes' => 'La imagen debe ser PNG o JPG.',
            'imagen.max' => 'La imagen no puede pesar más de 5 MB.',
            'anaquel.regex' => 'El anaquel sólo puede llevar letras, números y guiones (ej. A-01).',
            'rack.regex' => 'El rack sólo puede llevar letras, números y guiones (ej. R-01).',
            'unidad.exists' => 'Elige una unidad de medida de la lista.',
        ];

        return Validator::make($entrada, $reglas, $mensajes, self::CAMPOS);
    }

    /* Lo que llegó del formulario → columnas de la tabla productos */
    public static function columnas(array $datos, bool $enPartes): array
    {
        $columnas = [
            'codigoInterno' => $datos['codigo'],
            'nombre' => $datos['nombre'],
            'fk_idCategoria' => (int) $datos['categoria'],
            'fk_idMarca' => (int) $datos['marca'],
            'precioCompraActual' => $datos['precioCompra'],
            'precioVentaActual' => $datos['precioVenta'],
            'stockMinimo' => isset($datos['stockMinimo']) && $datos['stockMinimo'] !== '' ? (int) $datos['stockMinimo'] : null,
            // Si no eligieron unidad, pieza
            'fk_idUnidadMedida' => !empty($datos['unidad']) ? (int) $datos['unidad'] : UnidadMedida::pieza()?->idUnidadMedida,
        ];

        if ($enPartes) {
            // La ventana del administrador no tiene descripción: si no vino, se deja la que ya tenía
            if (array_key_exists('descripcion', $datos)) {
                $descripcion = trim((string) $datos['descripcion']);
                $columnas['descripcion'] = $descripcion === '' ? null : $descripcion;
            }
            $columnas['fk_idUbicacion'] = Ubicacion::desdePartes($datos['zona'] ?? '', $datos['anaquel'] ?? '', $datos['rack'] ?? '')->idUbicacion;
        } else {
            $columnas['fk_idUbicacion'] = Ubicacion::desdeTexto($datos['ubicacion'] ?? '')->idUbicacion;
        }

        return $columnas;
    }

    /* Un renglón en productosCompatibilidades por cada vehículo (sin repetidos) */
    public static function guardarVehiculos(Producto $producto, array $vehiculos): void
    {
        $vistos = [];

        foreach ($vehiculos as $vehiculo) {
            $modelo = (int) $vehiculo['modelo'];
            $desde = (int) $vehiculo['desde'];
            $hasta = isset($vehiculo['hasta']) && $vehiculo['hasta'] !== '' ? (int) $vehiculo['hasta'] : null;

            $llave = "{$modelo}|{$desde}|{$hasta}";
            if (isset($vistos[$llave])) {
                continue;
            }
            $vistos[$llave] = true;

            $producto->compatibilidades()->create([
                'fk_idModeloVehiculo' => $modelo,
                'anioDesde' => $desde,
                'anioHasta' => $hasta,
            ]);
        }
    }

    /* Guarda la foto en public/imagenes/productos con un nombre al azar; regresa el nombre */
    public static function guardarImagen(?UploadedFile $archivo): ?string
    {
        if ($archivo === null) {
            return null;
        }

        // La extensión sale del CONTENIDO del archivo, no del nombre que trae
        $nombre = Str::uuid() . '.' . ($archivo->guessExtension() === 'png' ? 'png' : 'jpg');
        $archivo->move(public_path(self::CARPETA_IMAGENES), $nombre);

        return $nombre;
    }

    public static function borrarImagen(?string $nombre): void
    {
        // basename() evita que un nombre raro apunte fuera de la carpeta
        if ($nombre !== null && $nombre !== '') {
            $ruta = public_path(self::CARPETA_IMAGENES . '/' . basename($nombre));
            if (is_file($ruta)) {
                @unlink($ruta);
            }
        }
    }
}
