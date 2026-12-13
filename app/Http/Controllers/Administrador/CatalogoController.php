<?php

namespace App\Http\Controllers\Administrador;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MarcaVehiculo;
use App\Models\ModeloVehiculo;
use App\Models\Motivo;
use App\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/*
    Configuración → "Catálogos" (sólo el administrador: permiso configuracion.editar).
    Las listas con las que se registran los productos, cada una en su tabla:
      - categorias        (Frenos, Motor...)          → productos.fk_idCategoria
      - marcas            (Bosch, NGK...)              → productos.fk_idMarca
      - marcasVehiculo    (Nissan, Chevrolet...)
      - modelosVehiculo   (Versa, Aveo...) de cada marca → productosCompatibilidades
      - unidadesMedida    (Pieza "pza", Juego "jgo"...) → productos.fk_idUnidadMedida
      - motivos           de devolución, cancelación, ajuste de stock e incidencia (las listas
                          que salen al hacer cada cosa)
    Se agregan, se les cambia el nombre (y la descripción) y se desactivan o reactivan.
    NUNCA se borran: un producto que ya la usa la conserva; sólo deja de salir en las listas
    para registrar productos nuevos.
*/
class CatalogoController extends Controller
{
    /*
        Cada catálogo: modelo, llave, cómo se llama en pantalla, largo máximo del nombre,
        si lleva descripción, y la tabla/columna que cuenta cuántos productos lo usan.
    */
    private const CATALOGOS = [
        'categorias' => [Categoria::class, 'idCategoria', 'categoría', 80, true, ['productos', 'fk_idCategoria']],
        'marcas' => [Marca::class, 'idMarca', 'marca', 80, true, ['productos', 'fk_idMarca']],
        'vehiculos' => [MarcaVehiculo::class, 'idMarcaVehiculo', 'marca de vehículo', 60, false, null],
        'modelos' => [ModeloVehiculo::class, 'idModeloVehiculo', 'modelo', 60, false, ['productosCompatibilidades', 'fk_idModeloVehiculo']],
        'motivos' => [Motivo::class, 'idMotivo', 'motivo', 80, true, null],
        'unidades' => [UnidadMedida::class, 'idUnidadMedida', 'unidad de medida', 40, false, ['productos', 'fk_idUnidadMedida']],
    ];

    // Las listas de motivos que se usan en la tienda (DESACTIVACION no sale en ninguna pantalla)
    public const TIPOS_MOTIVO = [
        Motivo::DEVOLUCION => 'Devolución',
        Motivo::CANCELACION => 'Cancelación',
        Motivo::AJUSTE => 'Ajuste de stock',
        Motivo::INCIDENCIA => 'Incidencia',
        Motivo::EDICION => 'Edición de producto',
    ];

    public function index(Request $request): View
    {
        $vista = in_array($request->query('ver'), ['categorias', 'marcas', 'unidades', 'vehiculos', 'motivos'], true) ? $request->query('ver') : 'categorias';
        $buscar = mb_substr(trim((string) $request->query('buscar', '')), 0, 60);

        $datos = [
            'vista' => $vista,
            'buscar' => $buscar,
            'totales' => [
                'categorias' => Categoria::count(),
                'marcas' => Marca::count(),
                'vehiculos' => MarcaVehiculo::count(),
                'unidades' => UnidadMedida::count(),
                'motivos' => Motivo::whereIn('categoriaMotivo', array_keys(self::TIPOS_MOTIVO))->count(),
            ],
        ];

        if ($vista === 'motivos') {
            $tipo = array_key_exists((string) $request->query('tipo'), self::TIPOS_MOTIVO) ? (string) $request->query('tipo') : Motivo::DEVOLUCION;
            // Veces que se ha usado: ajustes, ventas canceladas y solicitudes (devoluciones, incidencias...)
            $usos = fn (string $tabla, string $columna) => DB::table($tabla)->selectRaw('COUNT(*)')->whereColumn($columna, 'motivos.idMotivo');

            return view('administrador.configuracion.catalogos', $datos + [
                'tipoMotivo' => $tipo,
                'porTipo' => Motivo::whereIn('categoriaMotivo', array_keys(self::TIPOS_MOTIVO))->selectRaw('categoriaMotivo, COUNT(*) AS cuantos')
                    ->groupBy('categoriaMotivo')->pluck('cuantos', 'categoriaMotivo'),
                'elementos' => Motivo::query()->where('categoriaMotivo', $tipo)
                    ->addSelect(['*',
                        'usosAjustes' => $usos('ajustesInventario', 'fk_idMotivo'),
                        'usosVentas' => $usos('ventas', 'fk_idMotivoCancelacion'),
                        'usosSolicitudes' => $usos('solicitudes', 'fk_idMotivo'),
                    ])
                    ->when($buscar !== '', fn ($q) => $q->where('nombre', 'like', "%{$buscar}%"))
                    ->orderByDesc('activo')->orderBy('idMotivo')->get()
                    ->each(fn ($m) => $m->usos = (int) $m->usosAjustes + (int) $m->usosVentas + (int) $m->usosSolicitudes),
            ]);
        }

        if ($vista === 'vehiculos') {
            $marcas = MarcaVehiculo::withCount(['modelos as modelosActivos' => fn ($q) => $q->where('activo', true)])
                ->when($buscar !== '', fn ($q) => $q->where('nombre', 'like', "%{$buscar}%"))
                ->orderByDesc('activo')->orderBy('nombre')->get();
            $marca = MarcaVehiculo::find((int) $request->query('marca')) ?? $marcas->first();

            return view('administrador.configuracion.catalogos', $datos + [
                'marcasVehiculo' => $marcas,
                'marcaElegida' => $marca,
                'modelos' => $marca
                    ? ModeloVehiculo::where('fk_idMarcaVehiculo', $marca->idMarcaVehiculo)
                        ->addSelect(['usos' => DB::table('productosCompatibilidades')->selectRaw('COUNT(DISTINCT fk_idProducto)')
                            ->whereColumn('fk_idModeloVehiculo', 'modelosVehiculo.idModeloVehiculo')])
                        ->orderByDesc('activo')->orderBy('nombre')->get()
                    : collect(),
            ]);
        }

        [$modelo, $llave, , , , [$tabla, $columna]] = self::CATALOGOS[$vista];

        return view('administrador.configuracion.catalogos', $datos + [
            'elementos' => $modelo::query()
                ->addSelect(['*', 'usos' => DB::table($tabla)->selectRaw('COUNT(*)')->whereColumn($columna, (new $modelo())->getTable() . '.' . $llave)])
                ->when($buscar !== '', fn ($q) => $q->where('nombre', 'like', "%{$buscar}%"))
                ->orderByDesc('activo')->orderBy('nombre')->get(),
        ]);
    }

    /* Agregar. En "modelos" llega también la marca del vehículo. */
    public function store(Request $request, string $catalogo): RedirectResponse
    {
        [$modelo, $llave, $nombre, $maximo, $conDescripcion] = $this->catalogo($catalogo);
        $idMarca = $catalogo === 'modelos' ? (int) $request->input('marcaVehiculo') : null;
        $tipoMotivo = $catalogo === 'motivos' ? (string) $request->input('tipo') : null;
        if ($tipoMotivo !== null && !array_key_exists($tipoMotivo, self::TIPOS_MOTIVO)) {
            abort(404);
        }
        $datos = $this->validar($request, $catalogo, null, $idMarca, $tipoMotivo);

        $nuevo = new $modelo();
        $nuevo->nombre = $datos['nombre'];
        if ($conDescripcion) {
            $nuevo->descripcion = $datos['descripcion'];
        }
        if ($idMarca) {
            $nuevo->fk_idMarcaVehiculo = $idMarca;
        }
        if ($catalogo === 'unidades') {
            $nuevo->abreviatura = $datos['abreviatura'];
        }
        if ($tipoMotivo) {
            $nuevo->categoriaMotivo = $tipoMotivo;
        }
        $nuevo->activo = true;
        $nuevo->save();

        Bitacora::registrar('CREAR', $nuevo->getTable(), $nuevo->getKey(), ['nombre' => $nuevo->nombre]);

        return $this->volver($catalogo, $idMarca, $tipoMotivo)->with('alerta', ['success', 'Se agregó ' . (in_array($catalogo, ['modelos', 'motivos'], true) ? 'el ' : 'la ') . "{$nombre} «{$nuevo->nombre}»."]);
    }

    /* Cambiar el nombre (y la descripción). Los productos que la usan ven el nombre nuevo. */
    public function update(Request $request, string $catalogo, int $id): RedirectResponse
    {
        [$modelo, $llave, $nombre, , $conDescripcion] = $this->catalogo($catalogo);
        $fila = $modelo::findOrFail($id);
        $idMarca = $catalogo === 'modelos' ? (int) $fila->fk_idMarcaVehiculo : null;
        $tipoMotivo = $catalogo === 'motivos' ? $fila->categoriaMotivo : null;
        $datos = $this->validar($request, $catalogo, $fila, $idMarca, $tipoMotivo);

        $antes = $fila->nombre;
        $fila->nombre = $datos['nombre'];
        if ($conDescripcion) {
            $fila->descripcion = $datos['descripcion'];
        }
        if ($catalogo === 'unidades') {
            $fila->abreviatura = $datos['abreviatura'];
        }
        $fila->save();

        Bitacora::registrar('EDITAR', $fila->getTable(), $fila->getKey(), ['antes' => $antes, 'nombre' => $fila->nombre]);

        return $this->volver($catalogo, $idMarca, $tipoMotivo)->with('alerta', ['success', "Se guardó «{$fila->nombre}»."]);
    }

    /* Desactivar o reactivar (nunca se borra) */
    public function estado(Request $request, string $catalogo, int $id): RedirectResponse
    {
        [$modelo] = $this->catalogo($catalogo);
        $fila = $modelo::findOrFail($id);
        $idMarca = $catalogo === 'modelos' ? (int) $fila->fk_idMarcaVehiculo : ($catalogo === 'vehiculos' ? $fila->getKey() : null);
        $tipoMotivo = $catalogo === 'motivos' ? $fila->categoriaMotivo : null;

        // Debe quedar al menos una categoría, una marca y una unidad activas (sin ellas no se registran productos)
        if ($fila->activo && in_array($catalogo, ['categorias', 'marcas', 'unidades'], true) && $modelo::where('activo', true)->count() <= 1) {
            return $this->volver($catalogo, $idMarca)->with('alerta', ['warning', 'Debe quedar al menos una ' . self::CATALOGOS[$catalogo][2] . ' activa.']);
        }
        // Y al menos un motivo activo de cada tipo (sin él no se puede devolver, cancelar...)
        if ($fila->activo && $tipoMotivo && Motivo::where('categoriaMotivo', $tipoMotivo)->where('activo', true)->count() <= 1) {
            return $this->volver($catalogo, null, $tipoMotivo)->with('alerta', ['warning', 'Debe quedar al menos un motivo de ' . mb_strtolower(self::TIPOS_MOTIVO[$tipoMotivo] ?? $tipoMotivo) . ' activo.']);
        }

        $fila->activo = !$fila->activo;
        $fila->save();
        Bitacora::registrar($fila->activo ? 'REACTIVAR' : 'DESACTIVAR', $fila->getTable(), $fila->getKey(), ['nombre' => $fila->nombre]);

        if ($tipoMotivo) {
            return $this->volver($catalogo, null, $tipoMotivo)->with('alerta', ['success', $fila->activo
                ? "«{$fila->nombre}» está activo otra vez: ya sale en la lista."
                : "«{$fila->nombre}» se desactivó: ya no sale en la lista; lo que ya se registró con él lo conserva."]);
        }

        $texto = $fila->activo
            ? "«{$fila->nombre}» está activa otra vez: ya sale en las listas."
            : "«{$fila->nombre}» se desactivó: ya no sale para registrar productos nuevos; los que ya la usan la conservan.";
        if ($catalogo === 'vehiculos' && !$fila->activo) {
            $texto = "«{$fila->nombre}» se desactivó: sus modelos ya no salen al elegir vehículos compatibles.";
        }

        return $this->volver($catalogo, $idMarca)->with('alerta', ['success', $texto]);
    }

    private function catalogo(string $catalogo): array
    {
        abort_unless(array_key_exists($catalogo, self::CATALOGOS), 404);

        return self::CATALOGOS[$catalogo];
    }

    /* Nombre sin espacios de más, sin repetir (sin importar mayúsculas); en modelos, dentro de su marca */
    private function validar(Request $request, string $catalogo, ?Model $fila, ?int $idMarca, ?string $tipoMotivo = null): array
    {
        [$modelo, $llave, $nombre, $maximo, $conDescripcion] = self::CATALOGOS[$catalogo];
        $request->merge(['nombre' => preg_replace('/\s+/u', ' ', trim((string) $request->input('nombre')))]);
        if ($catalogo === 'unidades') {
            $request->merge(['abreviatura' => trim((string) $request->input('abreviatura'))]);
        }
        $tabla = (new $modelo())->getTable();

        $unico = Rule::unique($tabla, 'nombre')->ignore($fila?->getKey(), $llave);
        if ($idMarca !== null) {
            $unico->where('fk_idMarcaVehiculo', $idMarca);
        }
        if ($tipoMotivo !== null) {
            $unico->where('categoriaMotivo', $tipoMotivo);
        }

        $reglas = ['nombre' => ['required', 'string', "max:{$maximo}", $unico]];
        if ($conDescripcion) {
            $reglas['descripcion'] = ['nullable', 'string', 'max:255'];
        }
        if ($catalogo === 'unidades') {
            $reglas['abreviatura'] = ['required', 'string', 'max:10'];
        }
        if ($catalogo === 'modelos' && $fila === null) {
            $reglas['marcaVehiculo'] = ['required', 'integer', Rule::exists('marcasVehiculo', 'idMarcaVehiculo')];
        }

        $datos = $request->validateWithBag('catalogo', $reglas, [
            'nombre.required' => $catalogo === 'motivos' ? 'Escribe el motivo.' : "Escribe el nombre de la {$nombre}.",
            'nombre.max' => "El nombre puede tener hasta {$maximo} letras.",
            'nombre.unique' => match (true) {
                $idMarca !== null => 'Esa marca ya tiene un modelo con ese nombre.',
                $tipoMotivo !== null => 'Ya existe un motivo con ese nombre en esta lista (puede estar desactivado: reactívalo).',
                default => 'Ya existe una ' . $nombre . ' con ese nombre (puede estar desactivada: reactívala).',
            },
            'descripcion.max' => 'La descripción puede tener hasta 255 letras.',
            'abreviatura.required' => 'Escribe la abreviatura (ej. pza, jgo, L).',
            'abreviatura.max' => 'La abreviatura puede tener hasta 10 letras.',
            'marcaVehiculo.required' => 'Primero elige la marca del vehículo.',
            'marcaVehiculo.exists' => 'Primero elige la marca del vehículo.',
        ]);
        if ($conDescripcion) {
            $datos['descripcion'] = ($d = trim((string) ($datos['descripcion'] ?? ''))) === '' ? null : $d;
        }

        return $datos;
    }

    private function volver(string $catalogo, ?int $idMarca, ?string $tipoMotivo = null): RedirectResponse
    {
        $ver = in_array($catalogo, ['vehiculos', 'modelos'], true) ? 'vehiculos' : $catalogo;

        return redirect()->to(\App\Support\Ruta::a('configuracion.catalogos', array_filter(['ver' => $ver, 'marca' => $idMarca, 'tipo' => $tipoMotivo])));
    }
}
