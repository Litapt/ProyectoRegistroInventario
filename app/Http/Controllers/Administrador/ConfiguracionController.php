<?php

namespace App\Http\Controllers\Administrador;

use App\Http\Controllers\Controller;
use App\Models\Bitacora;
use App\Models\Categoria;
use App\Models\Configuracion;
use App\Models\Marca;
use App\Models\MetodoPago;
use App\Models\Producto;
use App\Support\Folios;
use App\Support\Tienda;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/*
    Configuración (Figma Page 2: "Configuración"). Cinco secciones; cada una se guarda aparte:
      1 Datos de la tienda · 2 Inventario · 3 Ventas · 4 Notificaciones · 5 Seguridad
    Los valores viven en la tabla configuraciones (clave → valor), salvo las listas
    (categorías, marcas, métodos de pago), que son sus propias tablas, y el folio (tabla folios).
*/
class ConfiguracionController extends Controller
{
    public const MINUTOS_CIERRE = [5, 10, 15, 30, 60, 120, 0];   // 0 = nunca

    private const CARPETA_LOGO = 'imagenes/tienda';

    public function index(): View
    {
        $valores = Configuracion::pluck('valor', 'clave');
        $folioVenta = DB::table('folios')->where('tipoDocumento', 'VENTA')->first();

        return view('administrador.configuracion.index', [
            'v' => fn (string $clave, ?string $porDefecto = null) => ($valores[$clave] ?? null) ?? $porDefecto,
            'tienda' => Tienda::datos(),
            // Para el resumen de "Catálogos"
            'catalogos' => [
                'categorias' => Categoria::where('activo', true)->count(),
                'marcas' => Marca::where('activo', true)->count(),
                'vehiculos' => \App\Models\MarcaVehiculo::where('activo', true)->count(),
                'modelos' => \App\Models\ModeloVehiculo::where('activo', true)->count(),
            ],
            'metodosPago' => MetodoPago::activos()->pluck('nombre')->implode(', '),
            'folioVenta' => $folioVenta,
            'siguienteNumero' => $folioVenta
                ? ((str_contains($folioVenta->formato, '{AAAA}') && (int) $folioVenta->anio !== (int) now()->year) ? 1 : $folioVenta->ultimoNumero + 1)
                : 1,
            'minutosCierre' => self::MINUTOS_CIERRE,
        ]);
    }

    /* 1 · Datos de la tienda (y logo) */
    public function tienda(Request $request): RedirectResponse
    {
        $request->merge(['rfc' => mb_strtoupper(str_replace([' ', '-'], '', trim((string) $request->input('rfc'))))]);

        $datos = $request->validateWithBag('tienda', [
            'nombre' => ['required', 'string', 'max:120'],
            'rfc' => ['nullable', 'regex:/^[A-ZÑ&]{3,4}[0-9]{6}[A-Z0-9]{3}$/u'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{7,20}$/'],
            'pie' => ['nullable', 'string', 'max:200'],
            // Datos para transferencia: se muestran en la venta al elegir "Transferencia"
            'banco' => ['nullable', 'string', 'max:60'],
            'titular' => ['nullable', 'string', 'max:120'],
            // Número de cuenta, CLABE o tarjeta: sólo números (con espacios o guiones para leerlo mejor)
            'cuenta' => ['nullable', 'string', 'max:30', 'regex:/^[0-9][0-9 -]{6,28}[0-9]$/'],
            // Sólo imágenes de verdad (se revisa el contenido, no sólo la extensión)
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'mimetypes:image/png,image/jpeg', 'max:2048'],
        ], [
            'nombre.required' => 'Escribe el nombre de la tienda.',
            'rfc.regex' => 'El RFC no tiene un formato válido (12 o 13 caracteres, ej. RAM900101AB1).',
            'telefono.regex' => 'El teléfono sólo puede llevar números, espacios, guiones y paréntesis.',
            'logo.mimes' => 'El logo debe ser una imagen PNG o JPG.',
            'logo.mimetypes' => 'El logo debe ser una imagen PNG o JPG.',
            'logo.max' => 'El logo puede pesar hasta 2 MB.',
            'pie.max' => 'El texto del ticket puede tener hasta 200 caracteres.',
            'cuenta.regex' => 'El número de cuenta sólo lleva números (de 8 a 30, con espacios o guiones si quieres).',
            'cuenta.max' => 'El número de cuenta puede tener hasta 30 caracteres.',
        ]);

        $quien = $request->user();
        $guardar = fn (string $clave, ?string $valor) => Configuracion::guardar($clave, $valor !== null && trim($valor) !== '' ? trim($valor) : null, $quien);

        $guardar('tienda.nombreComercial', $datos['nombre']);
        $guardar('tienda.rfc', $datos['rfc'] ?? null);
        $guardar('tienda.direccion', $datos['direccion'] ?? null);
        $guardar('tienda.telefono', $datos['telefono'] ?? null);
        $guardar('tienda.textoComprobante', $datos['pie'] ?? null);
        $guardar('tienda.banco', $datos['banco'] ?? null);
        $guardar('tienda.titular', $datos['titular'] ?? null);
        $guardar('tienda.cuenta', $datos['cuenta'] ?? null);

        if ($request->hasFile('logo')) {
            $this->borrarLogo();
            $archivo = $request->file('logo');
            $nombre = 'logo-' . Str::uuid() . '.' . ($archivo->guessExtension() === 'png' ? 'png' : 'jpg');
            File::ensureDirectoryExists(public_path(self::CARPETA_LOGO));
            $archivo->move(public_path(self::CARPETA_LOGO), $nombre);
            $guardar('tienda.logo', self::CARPETA_LOGO . '/' . $nombre);
        } elseif ($request->boolean('quitarLogo')) {
            $this->borrarLogo();
            $guardar('tienda.logo', null);
        }

        Bitacora::registrar('EDITAR', 'configuraciones', null, ['seccion' => 'Datos de la tienda']);
        Tienda::olvidar();

        return $this->listo('tienda', 'Se guardaron los datos de la tienda.');
    }

    /*
        2 · Inventario: el stock mínimo por defecto. Las categorías, marcas y vehículos se manejan
        en su propia pantalla, "Catálogos" (Administrador\CatalogoController).
    */
    public function inventario(Request $request): RedirectResponse
    {
        $datos = $request->validateWithBag('inventario', [
            'stockMinimo' => ['required', 'integer', 'min:0', 'max:99999'],
        ], [
            'stockMinimo.required' => 'Escribe el stock mínimo por defecto.',
            'stockMinimo.integer' => 'El stock mínimo debe ser un número entero.',
            'stockMinimo.min' => 'El stock mínimo no puede ser negativo.',
        ]);

        DB::transaction(function () use ($request, $datos) {
            Configuracion::guardar('stockMinimoDefecto', (string) $datos['stockMinimo'], $request->user());
            Bitacora::registrar('EDITAR', 'configuraciones', null, ['seccion' => 'Inventario', 'stockMinimo' => $datos['stockMinimo']]);
        });

        return $this->listo('inventario', 'Se guardó la configuración de inventario.');
    }

    /* 3 · Ventas: IVA, formato de folio y métodos de pago */
    public function ventas(Request $request): RedirectResponse
    {
        $datos = $request->validateWithBag('ventas', [
            'iva' => ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'formatoFolio' => ['required', Rule::in(Folios::FORMATOS_VENTA)],
            'metodosPago' => ['required', 'string', 'max:1000'],
            'fondoCaja' => ['nullable', 'numeric', 'min:0', 'max:999999', 'decimal:0,2'],
            // Días que tiene el cliente para devolver o cancelar una compra
            'diasDevolucion' => ['nullable', 'integer', 'min:1', 'max:365'],
        ], [
            'diasDevolucion.integer' => 'Los días para devolver deben ser un número entero.',
            'diasDevolucion.min' => 'Los días para devolver deben ser al menos 1.',
            'diasDevolucion.max' => 'Los días para devolver pueden ser hasta 365.',
            'fondoCaja.numeric' => 'El fondo de caja debe ser una cantidad en pesos.',
            'fondoCaja.min' => 'El fondo de caja no puede ser negativo.',
            'fondoCaja.max' => 'Revisa el fondo de caja.',
            'fondoCaja.decimal' => 'El fondo de caja puede tener hasta 2 decimales.',
            'iva.required' => 'Escribe el IVA.',
            'iva.numeric' => 'El IVA debe ser un número.',
            'iva.max' => 'El IVA no puede pasar de 100 %.',
            'iva.min' => 'El IVA no puede ser negativo.',
            'iva.decimal' => 'El IVA puede tener hasta 2 decimales.',
            'formatoFolio.in' => 'Elige uno de los formatos de folio.',
            'metodosPago.required' => 'Debe haber al menos un método de pago.',
        ]);

        $metodos = $this->lista($datos['metodosPago'], 40, 'métodos de pago', 'ventas');

        DB::transaction(function () use ($request, $datos, $metodos) {
            Configuracion::guardar('iva', rtrim(rtrim(number_format((float) $datos['iva'], 2, '.', ''), '0'), '.'), $request->user());
            if (isset($datos['diasDevolucion']) && $datos['diasDevolucion'] !== '') {
                Configuracion::guardar('diasDevolucion', (string) (int) $datos['diasDevolucion'], $request->user());
            }
            DB::table('folios')->where('tipoDocumento', 'VENTA')->update(['formato' => $datos['formatoFolio']]);
            if (isset($datos['fondoCaja']) && $datos['fondoCaja'] !== '') {
                Configuracion::guardar('fondoInicialCaja', number_format((float) $datos['fondoCaja'], 2, '.', ''), $request->user());
            }
            $cambios = ['metodosPago' => $this->sincronizar(MetodoPago::class, $metodos)];
            Bitacora::registrar('EDITAR', 'configuraciones', null, [
                'seccion' => 'Ventas', 'iva' => $datos['iva'], 'formatoFolio' => $datos['formatoFolio'], 'fondoCaja' => $datos['fondoCaja'] ?? null,
                'diasDevolucion' => $datos['diasDevolucion'] ?? null,
            ] + $cambios);
        });

        return $this->listo('ventas', 'Se guardó la configuración de ventas. Las ventas que ya existen no cambian.');
    }

    /*
        Ventas → «Permisos de descuento» (cambios del sistema, parte siete): el administrador pone
        hasta qué % de descuento da cada tipo de usuario sin pedir autorización (App\Support\LimiteDescuento).
    */
    public function descuentos(): View
    {
        return view('administrador.configuracion.descuentos', [
            'limites' => collect(\App\Support\LimiteDescuento::NOMBRES)
                ->map(fn ($nombre, $rol) => ['nombre' => $nombre, 'valor' => \App\Support\LimiteDescuento::deRol($rol)]),
        ]);
    }

    public function guardarDescuentos(Request $request): RedirectResponse
    {
        $reglas = [];
        $mensajes = [];
        foreach (\App\Support\LimiteDescuento::NOMBRES as $rol => $nombre) {
            $reglas["limites.{$rol}"] = ['required', 'numeric', 'min:0', 'max:100', 'decimal:0,2'];
            $mensajes["limites.{$rol}.required"] = "Escribe el descuento máximo del {$nombre}.";
            $mensajes["limites.{$rol}.numeric"] = "El descuento máximo del {$nombre} debe ser un número.";
            $mensajes["limites.{$rol}.min"] = "El descuento máximo del {$nombre} no puede ser negativo.";
            $mensajes["limites.{$rol}.max"] = "El descuento máximo del {$nombre} puede ser hasta 100 %.";
            $mensajes["limites.{$rol}.decimal"] = "El descuento máximo del {$nombre} puede tener hasta 2 decimales.";
        }
        $datos = $request->validate($reglas, $mensajes);

        DB::transaction(function () use ($request, $datos) {
            foreach ($datos['limites'] as $rol => $valor) {
                Configuracion::guardar(\App\Support\LimiteDescuento::clave($rol),
                    rtrim(rtrim(number_format((float) $valor, 2, '.', ''), '0'), '.'), $request->user());
            }
            Bitacora::registrar('EDITAR', 'configuraciones', null, ['seccion' => 'Permisos de descuento'] + $datos['limites']);
        });

        return redirect()->to(\App\Support\Ruta::a('configuracion.descuentos'))
            ->with('alerta', ['success', 'Se guardaron los permisos de descuento. Desde ahora, lo que pase del límite pide autorización.']);
    }

    /* 4 · Notificaciones */
    public function notificaciones(Request $request): RedirectResponse
    {
        $datos = $request->validateWithBag('notificaciones', [
            'alertasStockBajo' => ['required', Rule::in(['0', '1'])],
            'notificacionesCorreo' => ['required', Rule::in(['0', '1'])],
            'correoNotificaciones' => ['nullable', 'required_if:notificacionesCorreo,1', 'email', 'max:120'],
        ], [
            'correoNotificaciones.required_if' => 'Para mandar avisos por correo, escribe a qué correo.',
            'correoNotificaciones.email' => 'Escribe un correo válido.',
        ]);

        $quien = $request->user();
        Configuracion::guardar('alertasStockBajo', $datos['alertasStockBajo'], $quien);
        Configuracion::guardar('notificacionesCorreo', $datos['notificacionesCorreo'], $quien);
        Configuracion::guardar('correoNotificaciones', ($datos['correoNotificaciones'] ?? '') !== '' ? mb_strtolower(trim($datos['correoNotificaciones'])) : null, $quien);
        Bitacora::registrar('EDITAR', 'configuraciones', null, ['seccion' => 'Notificaciones']);

        return $this->listo('notificaciones', 'Se guardaron las notificaciones.');
    }

    /*
        4 · Notificaciones → "Mandar correo de prueba": comprueba que los avisos de stock sí llegan.
        Usa lo GUARDADO (primero hay que guardar). Lleva los productos que hoy están en su mínimo.
    */
    public function pruebaNotificaciones(Request $request): RedirectResponse
    {
        $correo = \App\Support\AvisoStock::correoDestino();
        if ($correo === null) {
            return $this->aviso('warning', 'Para mandar la prueba, activa «Alertas de stock bajo» y «Notificaciones por correo», escribe el correo y presiona «Guardar cambios».');
        }

        $productos = Producto::with(['ubicacion', 'unidad'])->requierenAtencion()
            ->orderByRaw('CASE WHEN existencia = 0 THEN 0 ELSE 1 END')->orderBy('nombre')->limit(20)->get();

        try {
            \Illuminate\Support\Facades\Mail::to($correo)->send(new \App\Mail\CorreoStockBajo(\App\Support\AvisoStock::renglones($productos), true));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Correo de prueba de notificaciones: no se pudo mandar.', ['error' => $e->getMessage()]);

            return $this->aviso('danger', 'No se pudo mandar el correo de prueba. Revisa los datos de correo (MAIL_...) del .env del servidor; el detalle quedó en storage/logs/laravel.log.');
        }

        if (config('mail.default') === 'log') {
            return $this->aviso('warning', 'El servidor tiene MAIL_MAILER=log: el correo NO sale, sólo se escribe en storage/logs/laravel.log. Configura el servicio de correo en el .env.');
        }

        return $this->aviso('success', "Se mandó un correo de prueba a {$correo}. Si no llega en unos minutos, revisa la carpeta de spam.");
    }

    private function aviso(string $tipo, string $mensaje): RedirectResponse
    {
        return redirect()->to(\App\Support\Ruta::a('configuracion.index') . '#notificaciones')->with('alerta', [$tipo, $mensaje]);
    }

    /* 5 · Seguridad: cambiar MI contraseña y el cierre de sesión automático */
    public function seguridad(Request $request): RedirectResponse
    {
        $yo = $request->user();
        $cambiaContrasena = $request->filled('contrasenaNueva') || $request->filled('contrasenaActual');

        $request->validateWithBag('seguridad', [
            'minutosCierre' => ['required', 'integer', Rule::in(self::MINUTOS_CIERRE)],
            'contrasenaActual' => $cambiaContrasena ? ['required', 'current_password'] : ['nullable'],
            'contrasenaNueva' => $cambiaContrasena
                ? ['required', 'confirmed', 'different:contrasenaActual', Password::min(8)->letters()->numbers()]
                : ['nullable'],
        ], [
            'contrasenaActual.required' => 'Escribe tu contraseña actual.',
            'contrasenaActual.current_password' => 'Tu contraseña actual no es correcta.',
            'contrasenaNueva.required' => 'Escribe la nueva contraseña.',
            'contrasenaNueva.confirmed' => 'La confirmación no coincide con la nueva contraseña.',
            'contrasenaNueva.different' => 'La nueva contraseña debe ser distinta de la actual.',
            'contrasenaNueva.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'contrasenaNueva.letters' => 'La nueva contraseña debe llevar al menos una letra.',
            'contrasenaNueva.numbers' => 'La nueva contraseña debe llevar al menos un número.',
        ]);

        Configuracion::guardar('minutosCierreSesion', (string) (int) $request->input('minutosCierre'), $yo);

        if ($cambiaContrasena) {
            $yo->hashContrasena = $request->input('contrasenaNueva'); // se cifra sola
            $yo->save();

            // Se cierran sus otras sesiones abiertas (otra computadora, otro navegador)
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $yo->idTrabajador)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }
        }

        Bitacora::registrar('EDITAR', 'configuraciones', null, [
            'seccion' => 'Seguridad', 'minutosCierre' => (int) $request->input('minutosCierre'),
            'cambioSuContrasena' => $cambiaContrasena,
        ]);

        return $this->listo('seguridad', $cambiaContrasena
            ? 'Se guardó la seguridad y tu contraseña cambió. Tus otras sesiones abiertas se cerraron.'
            : 'Se guardó la seguridad.');
    }

    // ---------------------------------------------------------------------

    /* "Frenos, filtros,  encendido" → ['Frenos', 'Filtros', 'Encendido'] (sin repetidos) */
    private function lista(string $texto, int $maximo, string $nombre, string $bolsa): array
    {
        $elementos = collect(explode(',', $texto))
            ->map(fn ($t) => preg_replace('/\s+/u', ' ', trim($t)))
            ->filter(fn ($t) => $t !== '')
            ->unique(fn ($t) => mb_strtolower($t))
            ->values();

        $largo = $elementos->first(fn ($t) => mb_strlen($t) > $maximo);
        if ($elementos->isEmpty() || $largo !== null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                $nombre => $elementos->isEmpty()
                    ? "Debe haber al menos un elemento en {$nombre}."
                    : "«{$largo}» es muy largo: máximo {$maximo} letras.",
            ])->errorBag($bolsa);
        }

        return $elementos->all();
    }

    /*
        La lista escrita manda: los que están se activan (o se crean), los que se quitaron
        se DESACTIVAN (no se borran: los productos y ventas que los usan los conservan).
    */
    private function sincronizar(string $modelo, array $nombres): array
    {
        /** @var Model $modelo */
        $existentes = $modelo::all();
        $buscados = collect($nombres)->keyBy(fn ($n) => mb_strtolower($n));
        $resultado = ['nuevos' => [], 'desactivados' => [], 'reactivados' => []];

        foreach ($existentes as $fila) {
            $clave = mb_strtolower($fila->nombre);
            $debeEstar = $buscados->has($clave);

            if ($debeEstar && !$fila->activo) {
                $resultado['reactivados'][] = $fila->nombre;
            } elseif (!$debeEstar && $fila->activo) {
                $resultado['desactivados'][] = $fila->nombre;
            }
            if ((bool) $fila->activo !== $debeEstar) {
                $fila->activo = $debeEstar;
                $fila->save();
            }
            $buscados->forget($clave);
        }

        foreach ($buscados as $nombre) {
            $nuevo = new $modelo();
            $nuevo->nombre = $nombre;
            $nuevo->activo = true;
            $nuevo->save();
            $resultado['nuevos'][] = $nombre;
        }

        return array_filter($resultado);
    }

    private function borrarLogo(): void
    {
        $actual = Configuracion::valor('tienda.logo');
        // Sólo se borra si está dentro de la carpeta del logo (nunca otro archivo)
        if ($actual && str_starts_with($actual, self::CARPETA_LOGO . '/') && !str_contains($actual, '..')) {
            File::delete(public_path($actual));
        }
    }

    private function listo(string $seccion, string $mensaje): RedirectResponse
    {
        return redirect()->to(\App\Support\Ruta::a('configuracion.index') . '#' . $seccion)
            ->with('alerta', ['success', $mensaje])
            ->with('seccionGuardada', $seccion);
    }
}
