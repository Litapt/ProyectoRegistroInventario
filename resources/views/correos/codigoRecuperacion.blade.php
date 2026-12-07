{{-- Correo con el código (App\Mail\CorreoCodigoRecuperacion). Los correos sólo entienden estilos escritos en cada etiqueta. --}}
<!DOCTYPE html>
<html lang="es">
<body style="margin:0;padding:24px;background:#F3F4F6;font-family:Arial,Helvetica,sans-serif;color:#374151;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td align="center">
            <table role="presentation" width="480" cellpadding="0" cellspacing="0" style="max-width:480px;background:#FFFFFF;border-radius:16px;padding:32px;">
                <tr><td style="font-size:18px;font-weight:bold;color:#111827;padding-bottom:16px;">{{ $tienda }}</td></tr>
                <tr><td style="font-size:15px;line-height:1.5;padding-bottom:16px;">
                    Hola {{ $nombre }}, alguien pidió restablecer la contraseña de tu cuenta. Tu código es:
                </td></tr>
                <tr><td align="center" style="font-size:32px;font-weight:bold;letter-spacing:8px;color:#4F46E5;padding:8px 0 16px;">{{ $codigo }}</td></tr>
                <tr><td style="font-size:14px;line-height:1.5;color:#6B7280;">
                    El código expira en {{ $minutos }} minutos. Si tú no lo pediste, ignora este correo:
                    tu contraseña no cambia y nadie puede entrar sin el código.
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
