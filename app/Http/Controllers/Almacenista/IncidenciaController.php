<?php

namespace App\Http\Controllers\Almacenista;

use App\Http\Controllers\Controller;
use App\Models\Motivo;
use App\Models\Producto;
use App\Models\Solicitud;
use App\Support\Autorizacion;
use App\Support\Incidencias;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/*
    "Registrar incidencia" desde el inventario del almacenista (Figma: Confirmar → Autorización).
    Una incidencia = piezas con un problema (dañadas, defectuosas...). En el paso de autorización:
      - "Autorizar" (correo y contraseña de un gerente o administrador): se registra y se resuelve
        en ese momento, dando de BAJA del inventario esas piezas (App\Support\Incidencias);
      - "Guardar solicitud": se registra ABIERTA y el gerente o administrador decide después en
        Alertas → Incidencias (en revisión, resolver, cuántas dar de baja).
    La lista del almacenista ("Administración de incidencias") es la misma de Alertas, sólo para ver.
*/
class IncidenciaController extends Controller
{
    public function store(Request $request, Producto $producto): RedirectResponse
    {
        $volver = redirect()->to($this->inventario());

        if (!$producto->activo) {
            return $volver->with('alerta', ['warning', 'Ese producto está eliminado (desactivado).']);
        }

        try {
            $datos = validator($request->all(), [
                'tipo' => ['required', 'integer', Rule::exists('motivos', 'idMotivo')->where('categoriaMotivo', Motivo::INCIDENCIA)->where('activo', true)],
                'cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
                'prioridad' => ['required', Rule::in(array_keys(Solicitud::PRIORIDADES))],
                'descripcion' => ['required', 'string', 'min:5', 'max:500'],
            ], [
                'tipo.required' => 'Elige el tipo de incidencia.',
                'tipo.exists' => 'Elige un tipo de la lista.',
                'cantidad.required' => 'Escribe cuántas piezas tienen el problema.',
                'cantidad.min' => 'Debe ser al menos 1 pieza.',
                'cantidad.integer' => 'Las piezas deben ser un número entero.',
                'prioridad.in' => 'Elige la prioridad.',
                'prioridad.required' => 'Elige la prioridad.',
                'descripcion.required' => 'Describe el problema.',
                'descripcion.min' => 'Describe un poco más el problema.',
            ])->validate();
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['danger', collect($e->errors())->flatten()->first()]);
        }

        $descripcion = trim($datos['descripcion']);
        $quien = $request->user();

        if ($request->input('accion') === 'solicitud') {
            $incidencia = Incidencias::registrar($producto->idProducto, (int) $datos['tipo'], (int) $datos['cantidad'], $datos['prioridad'], $descripcion, $quien);

            return $volver->with('solicitudGuardada', [
                'folio' => $incidencia->folio, 'producto' => $producto->nombre, 'tipo' => 'Incidencia: está en tus solicitudes y en las Alertas del gerente',
            ]);
        }

        $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
        if (is_string($autorizo)) {
            return $volver->with('alerta', ['danger', $autorizo]);
        }

        try {
            // Las dos cosas o ninguna: registrar y dar de baja
            $incidencia = DB::transaction(function () use ($producto, $datos, $descripcion, $quien, $autorizo) {
                $incidencia = Incidencias::registrar($producto->idProducto, (int) $datos['tipo'], (int) $datos['cantidad'], $datos['prioridad'], $descripcion, $quien);

                return Incidencias::resolver($incidencia, "Autorizó {$autorizo->nombreCompleto()} al registrarla: se dieron de baja las piezas.", (int) $datos['cantidad'], $autorizo);
            });
        } catch (ValidationException $e) {
            return $volver->with('alerta', ['danger', collect($e->errors())->flatten()->first()]);
        }

        $piezas = (int) $datos['cantidad'] === 1 ? '1 pieza de «' . $producto->nombre . '» se dio' : "{$datos['cantidad']} piezas de «{$producto->nombre}» se dieron";

        return $volver->with('alerta', ['success', "Incidencia {$incidencia->folio} registrada: {$piezas} de baja del inventario (autorizó {$autorizo->nombreCompleto()})."]);
    }

    /*
        "Resolver" en Administración de incidencias: como en Alertas del gerente (cómo se resolvió y
        cuántas piezas dar de baja), con el correo y la contraseña del gerente o administrador.
        Si algo falla, la ventana se vuelve a abrir con lo escrito (igual que en Alertas).
    */
    public function resolver(Request $request, Solicitud $incidencia): RedirectResponse
    {
        abort_unless($incidencia->tipoSolicitud === Solicitud::INCIDENCIA, 404);

        try {
            $datos = validator($request->all(), [
                'comentario' => ['required', 'string', 'min:5', 'max:500'],
                'piezasDeBaja' => ['nullable', 'integer', 'min:0', 'max:9999'],
            ], [
                'comentario.required' => 'Escribe cómo se resolvió.',
                'comentario.min' => 'Escribe un poco más de cómo se resolvió.',
                'piezasDeBaja.integer' => 'Las piezas a dar de baja deben ser un número entero.',
                'piezasDeBaja.min' => 'Las piezas a dar de baja no pueden ser negativas.',
            ])->validate();

            $autorizo = Autorizacion::verificar($request, 'correo_autoriza', 'contrasena_autoriza');
            if (is_string($autorizo)) {
                throw ValidationException::withMessages(['correo_autoriza' => $autorizo]);
            }

            $piezas = (int) ($datos['piezasDeBaja'] ?? 0);
            Incidencias::resolver($incidencia, trim($datos['comentario']), $piezas, $autorizo);
        } catch (ValidationException $e) {
            return redirect()->route('almacenista.alertas.incidencias')
                ->withErrors(['incidencia' => collect($e->errors())->flatten()->all()], 'resolver')
                ->withInput($request->except('contrasena_autoriza'))
                ->with('modalIncidencia', $incidencia->idSolicitud);
        }

        return redirect()->route('almacenista.alertas.incidencias')->with('alerta', ['success', "Incidencia {$incidencia->folio} resuelta por {$autorizo->nombreCompleto()}" . match (true) {
            $piezas === 0 => ', sin dar de baja piezas.',
            $piezas === 1 => ': se dio de baja 1 pieza del inventario.',
            default => ": se dieron de baja {$piezas} piezas del inventario.",
        }]);
    }

    /* Regresa al inventario como estaba (con sus filtros) */
    private function inventario(): string
    {
        $anterior = url()->previous();
        $ruta = (string) parse_url($anterior, PHP_URL_PATH);

        return preg_match('#/almacenista(/inventario)?/?$#', $ruta) ? $anterior : route('almacenista.inicio');
    }
}
