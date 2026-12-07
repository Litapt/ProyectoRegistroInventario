<?php

namespace App\Http\Controllers\Login;

use App\Http\Controllers\Controller;
use App\Mail\CorreoCodigoRecuperacion;
use App\Models\Bitacora;
use App\Models\Trabajador;
use App\Support\CodigoRecuperacion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/*
    "¿Olvidaste tu contraseña?" (Figma: Flujo · Recuperar contraseña), en 3 pasos:
      1. Escribe su correo        → se le manda un código de 7 números (dura 10 minutos)
      2. Escribe el código        → si es correcto pasa al paso 3
      3. Escribe la nueva contraseña (2 veces) → "¡Contraseña actualizada!"

    Lo que va pasando se guarda en la sesión, en 'recuperar':
      correo, idTrabajador (null si el correo no existe), enviado (hora del último código)
      y verificado (hora en que puso bien el código).

    Para no decirle a un extraño qué correos existen, si el correo no está registrado
    (o el usuario está inactivo) la pantalla se ve igual, sólo que nunca llega un código.
*/
class RecuperarContrasenaController extends Controller
{
    // Segundos de espera para "Reenviar" (Figma: 00:45)
    public const SEGUNDOS_REENVIO = 45;
    // Máximo de códigos que se mandan a una cuenta en una hora
    private const MAX_CODIGOS_POR_HORA = 5;

    /* Paso 1: ¿Olvidaste tu contraseña? */
    public function correo(Request $request): View
    {
        return view('recuperar.correo', ['correo' => $request->session()->get('recuperar.correo')]);
    }

    /* Paso 1 → "Enviar código" */
    public function enviar(Request $request): RedirectResponse
    {
        $request->validate(
            ['correoElectronico' => ['required', 'email', 'max:120']],
            [
                'correoElectronico.required' => 'Escribe el correo electrónico de tu cuenta.',
                'correoElectronico.email' => 'Escribe un correo electrónico válido (ej. tu@email.com).',
            ]
        );

        $correo = trim((string) $request->input('correoElectronico'));
        $trabajador = $this->trabajadorActivo($correo);

        $request->session()->put('recuperar', [
            'correo' => $correo,
            'idTrabajador' => $trabajador?->idTrabajador,
            'enviado' => null,
            'verificado' => null,
        ]);

        if ($error = $this->mandarCodigo($request, $trabajador)) {
            return redirect()->route('recuperar.correo')->withInput()->with('alerta', ['danger', $error]);
        }

        return redirect()->route('recuperar.codigo');
    }

    /* Paso 2: Revisa tu correo */
    public function codigo(Request $request): View|RedirectResponse
    {
        $datos = $request->session()->get('recuperar');
        if (!$datos || !$datos['enviado']) {
            return redirect()->route('recuperar.correo');
        }

        return view('recuperar.codigo', [
            'correo' => $datos['correo'],
            'esperar' => max(0, $datos['enviado'] + self::SEGUNDOS_REENVIO - now()->getTimestamp()),
        ]);
    }

    /* Paso 2 → "Reenviar" */
    public function reenviar(Request $request): RedirectResponse
    {
        $datos = $request->session()->get('recuperar');
        if (!$datos || !$datos['enviado']) {
            return redirect()->route('recuperar.correo');
        }

        if (now()->getTimestamp() < $datos['enviado'] + self::SEGUNDOS_REENVIO) {
            return redirect()->route('recuperar.codigo')->with('alerta', ['warning', 'Espera unos segundos antes de pedir otro código.']);
        }

        $trabajador = $datos['idTrabajador'] ? $this->trabajadorActivo($datos['correo']) : null;
        if ($error = $this->mandarCodigo($request, $trabajador)) {
            return redirect()->route('recuperar.codigo')->with('alerta', ['danger', $error]);
        }

        return redirect()->route('recuperar.codigo')->with('alerta', ['success', 'Te mandamos un código nuevo. El anterior ya no sirve.']);
    }

    /* Paso 2 → "Verificar código" */
    public function verificar(Request $request): RedirectResponse
    {
        $datos = $request->session()->get('recuperar');
        if (!$datos || !$datos['enviado']) {
            return redirect()->route('recuperar.correo');
        }

        // Se quitan espacios por si lo copiaron del correo con espacios
        $codigo = preg_replace('/\s+/', '', (string) $request->input('codigo'));
        if (!preg_match('/^\d{' . CodigoRecuperacion::DIGITOS . '}$/', $codigo)) {
            return back()->withErrors(['codigo' => 'Escribe los ' . CodigoRecuperacion::DIGITOS . ' números del código.']);
        }

        $trabajador = $datos['idTrabajador'] ? $this->trabajadorActivo($datos['correo']) : null;
        $resultado = CodigoRecuperacion::verificar($trabajador, $codigo);
        if ($resultado !== true) {
            return back()->withErrors(['codigo' => $resultado]);
        }

        $request->session()->put('recuperar.verificado', now()->getTimestamp());

        return redirect()->route('recuperar.nueva');
    }

    /* Paso 3: Crea una nueva contraseña */
    public function nueva(Request $request): View|RedirectResponse
    {
        if (!$this->trabajadorVerificado($request)) {
            return redirect()->route('recuperar.correo');
        }

        return view('recuperar.nueva');
    }

    /* Paso 3 → "Restablecer contraseña" */
    public function guardar(Request $request): RedirectResponse
    {
        $trabajador = $this->trabajadorVerificado($request);
        if (!$trabajador) {
            return redirect()->route('recuperar.correo')
                ->with('alerta', ['warning', 'Pasó mucho tiempo desde que pusiste el código. Vuelve a pedir uno.']);
        }

        // Las mismas reglas que se ven en pantalla con las palomitas
        $request->validate(
            ['contrasena' => ['required', 'string', 'min:8', 'max:255', 'regex:/[A-Z]/', 'regex:/[0-9]/', 'confirmed']],
            [
                'contrasena.required' => 'Escribe tu nueva contraseña.',
                'contrasena.min' => 'La contraseña debe tener al menos 8 caracteres.',
                'contrasena.regex' => 'La contraseña debe tener al menos una letra mayúscula y un número.',
                'contrasena.confirmed' => 'Las contraseñas no coinciden.',
            ]
        );

        $contrasena = (string) $request->input('contrasena');
        if (Hash::check($contrasena, $trabajador->hashContrasena)) {
            return back()->withErrors(['contrasena' => 'Tu nueva contraseña debe ser diferente a la que tenías.']);
        }

        DB::transaction(function () use ($trabajador, $contrasena) {
            $trabajador->hashContrasena = $contrasena;   // se cifra sola (cast "hashed")
            // "Recordarme" de otras computadoras deja de servir
            $trabajador->rememberToken = Str::random(60);
            $trabajador->save();

            // Si alguien tenía la sesión abierta con la contraseña vieja, se le cierra
            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))->where('user_id', $trabajador->idTrabajador)->delete();
            }

            Bitacora::create([
                'fk_idTrabajador' => $trabajador->idTrabajador,
                'accion' => 'EDITAR',
                'tabla' => 'trabajadores',
                'idRegistro' => $trabajador->idTrabajador,
                'detalle' => ['hashContrasena' => 'la restableció con código por correo'],
            ]);
        });

        CodigoRecuperacion::olvidar($trabajador);
        $request->session()->forget('recuperar');

        return redirect()->route('recuperar.listo')->with('contrasenaActualizada', true);
    }

    /* Paso 4: ¡Contraseña actualizada! (sólo se ve justo después de cambiarla) */
    public function listo(Request $request): View|RedirectResponse
    {
        if (!$request->session()->get('contrasenaActualizada')) {
            return redirect()->route('login');
        }

        return view('recuperar.listo');
    }

    /*
        Manda el código si el correo es de un usuario activo.
        Regresa un texto si el correo no se pudo mandar; null si todo bien.
    */
    private function mandarCodigo(Request $request, ?Trabajador $trabajador): ?string
    {
        $request->session()->put('recuperar.enviado', now()->getTimestamp());

        if (!$trabajador) {
            return null;
        }

        // Que nadie llene de correos la bandeja de otra persona
        $llave = 'codigosRecuperacion:' . $trabajador->idTrabajador;
        if (RateLimiter::tooManyAttempts($llave, self::MAX_CODIGOS_POR_HORA)) {
            return 'Ya se mandaron muchos códigos a esta cuenta. Espera una hora o pide ayuda al administrador.';
        }
        RateLimiter::hit($llave, 3600);

        $codigo = CodigoRecuperacion::generar($trabajador);

        try {
            Mail::to($trabajador->correoElectronico)
                ->send(new CorreoCodigoRecuperacion($trabajador->nombres, $codigo));
        } catch (\Throwable $e) {
            // Se anota en storage/logs/laravel.log para que el administrador vea qué falló
            report($e);
            CodigoRecuperacion::olvidar($trabajador);
            $request->session()->put('recuperar.enviado', null);

            return 'No se pudo mandar el correo en este momento. Inténtalo más tarde o pide al administrador que restablezca tu contraseña desde «Usuarios».';
        }

        return null;
    }

    private function trabajadorActivo(string $correo): ?Trabajador
    {
        return Trabajador::where('correoElectronico', $correo)->where('activo', true)->first();
    }

    /* El trabajador que ya puso bien su código (hace menos de 10 minutos) */
    private function trabajadorVerificado(Request $request): ?Trabajador
    {
        $datos = $request->session()->get('recuperar');
        if (!$datos || !$datos['verificado'] || !$datos['idTrabajador']) {
            return null;
        }
        if (now()->getTimestamp() > $datos['verificado'] + CodigoRecuperacion::MINUTOS_VIGENCIA * 60) {
            return null;
        }

        return Trabajador::where('idTrabajador', $datos['idTrabajador'])->where('activo', true)->first();
    }
}
