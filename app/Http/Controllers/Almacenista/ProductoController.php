<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Administrador\ProductoController as ProductoAdministrador;
use App\Models\Categoria;
use App\Models\Marca;
use App\Models\MarcaVehiculo;
use App\Models\Producto;
use App\Models\Ubicacion;
use App\Support\Autorizacion;
use App\Support\DatosProducto;
use App\Support\EdicionProducto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/*
    Productos del ALMACENISTA (Figma):
      - "Registrar nuevo producto": lo guarda el MISMO código del administrador (store); aquí la
        ubicación va en tres partes (zona, anaquel y rack) y lleva descripción.
      - "Editar producto" en 3 pasos (Editar → Motivo → Autorización) y "Eliminar producto"
        (Confirmar → Motivo → Autorización). En el paso 3: "Autorizar" (correo y contraseña de un
        gerente o administrador: se hace ya) o "Guardar solicitud" (queda pendiente).
        La lógica está en App\Support\EdicionProducto.
*/
class ProductoController extends ProductoAdministrador
{
    protected const UBICACION_EN_PARTES = true;

    public function create(): View
    {
        return view('almacenista.productos.registrar', $this->catalogos());
    }

    /* "Editar producto · 1 Editar" (los pasos 2 y 3 están en la misma pantalla) */
    public function edit(Producto $producto): View|RedirectResponse
    {
        if (!$producto->activo) {
            return $this->alInventario('warning', 'Ese producto está eliminado (desactivado): ya no se puede editar.');
        }
        if ($pendiente = EdicionProducto::pendienteDe($producto)) {
            return $this->alInventario('warning', "«{$producto->nombre}» ya tiene la solicitud {$pendiente->folio} esperando autorización. Revísala en «Consultar solicitudes».");
        }

        return view('almacenista.productos.editar', $this->catalogos() + [
            'producto' => $producto->load(['ubicacion', 'compatibilidades.modelo.marca']),
            // Motivos que el administrador da de alta en Configuración → Catálogos → Motivos → Edición de producto
            'motivosEdicion' => \App\Models\Motivo::de(\App\Models\Motivo::EDICION)->pluck('nombre'),
        ]);
    }

    /* Paso 3: "Autorizar cambios" (accion=autorizar) o "Guardar solicitud de cambios" (accion=solicitud) */
    public function cambiar(Request $request, Producto $producto): RedirectResponse
    {
        if (!$producto->activo) {
            return $this->alInventario('warning', 'Ese producto está eliminado (desactivado): ya no se puede editar.');
        }

        $volver = fn (int $paso) => redirect()->route('almacenista.productos.edit', $producto)->withInput($request->except(['imagen', 'contrasena_autoriza']))->with('paso', $paso);

        $validador = DatosProducto::validador($request->all(), $producto, true);
        if ($validador->fails()) {
            return $volver(1)->withErrors($validador);
        }
        $motivo = $this->motivo($request);
        if ($motivo === null) {
            return $volver(2)->withErrors(['motivo' => 'Escribe el motivo de la modificación.']);
        }

        $datos = $validador->validated();
        $autorizo = null;
        if ($request->input('accion') !== 'solicitud') {
            $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
            if (is_string($autorizo)) {
                return $volver(3)->withErrors(['correo_autoriza' => $autorizo]);
            }
        }

        $imagen = DatosProducto::guardarImagen($request->file('imagen'));
        try {
            if ($autorizo) {
                EdicionProducto::aplicar($producto, $datos, $imagen, $motivo, $autorizo);
            } else {
                $solicitud = EdicionProducto::solicitarEdicion($producto, $datos, $imagen, $motivo, $request->user());
            }
        } catch (\Throwable $e) {
            DatosProducto::borrarImagen($imagen);
            if ($e instanceof ValidationException) {
                return $this->alInventario('warning', collect($e->errors())->flatten()->first());
            }
            throw $e;
        }

        if ($autorizo) {
            return $this->alInventario('success', "Se guardaron los cambios de «{$producto->nombre}» (autorizó {$autorizo->nombreCompleto()}).");
        }

        return redirect()->route('almacenista.inicio')->with('solicitudGuardada', [
            'folio' => $solicitud->folio, 'producto' => $producto->nombre, 'tipo' => 'Solicitud de cambios',
        ]);
    }

    /* Ventana "Eliminar producto" (3 pasos). No se borra: se desactiva. */
    public function eliminar(Request $request, Producto $producto): RedirectResponse
    {
        if (!$producto->activo) {
            return $this->alInventario('warning', 'Ese producto ya estaba eliminado (desactivado).');
        }

        $motivo = $this->motivo($request);
        if ($motivo === null) {
            return $this->alInventario('danger', 'Escribe el motivo de la eliminación.');
        }

        try {
            if ($request->input('accion') === 'solicitud') {
                $solicitud = EdicionProducto::solicitarEliminacion($producto, $motivo, $request->user());

                return redirect()->route('almacenista.inicio')->with('solicitudGuardada', [
                    'folio' => $solicitud->folio, 'producto' => $producto->nombre, 'tipo' => 'Solicitud de eliminación',
                ]);
            }

            $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
            if (is_string($autorizo)) {
                return $this->alInventario('danger', $autorizo);
            }
            EdicionProducto::eliminar($producto, $motivo, $autorizo);
        } catch (ValidationException $e) {
            return $this->alInventario('warning', collect($e->errors())->flatten()->first());
        }

        return $this->alInventario('success', "«{$producto->nombre}» se eliminó del inventario (autorizó {$autorizo->nombreCompleto()}).");
    }

    protected function regresarConErrores(\Illuminate\Validation\Validator $validador, string $modal, ?Producto $producto = null): RedirectResponse
    {
        return redirect()->route('almacenista.productos.create')->withErrors($validador)->withInput();
    }

    private function motivo(Request $request): ?string
    {
        $motivo = trim((string) $request->input('motivo'));

        return $motivo === '' ? null : mb_substr($motivo, 0, 500);
    }

    private function alInventario(string $tipo, string $texto): RedirectResponse
    {
        // Si venía del inventario regresa ahí mismo (con sus filtros); si no, al inventario
        $anterior = url()->previous();
        $inventario = preg_match('#/almacenista(/inventario)?/?$#', (string) parse_url($anterior, PHP_URL_PATH));

        return redirect()->to($inventario ? $anterior : route('almacenista.inicio'))->with('alerta', [$tipo, $texto]);
    }

    private function catalogos(): array
    {
        return [
            'categorias' => Categoria::activas()->get(),
            'unidades' => \App\Models\UnidadMedida::activas()->get(),
            'marcas' => Marca::activas()->get(),
            'marcasVehiculo' => MarcaVehiculo::activas()
                ->with(['modelos' => fn ($q) => $q->where('activo', true)])->get(),
            'zonas' => Ubicacion::whereNotNull('pasillo')->distinct()->orderBy('pasillo')->pluck('pasillo'),
        ];
    }
}
