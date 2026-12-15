{{--
    Correo de aviso de stock (App\Mail\CorreoStockBajo). Los correos sólo entienden estilos escritos en cada etiqueta.
    $productos: nombre, codigo, quedan, minimo, ubicacion, agotado · $esPrueba: correo de prueba de Configuración.
--}}
<!DOCTYPE html>
<html lang="es">
<body style="margin:0;padding:24px;background:#F3F4F6;font-family:Arial,Helvetica,sans-serif;color:#374151;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr><td align="center">
            <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;background:#FFFFFF;border-radius:16px;padding:32px;">
                <tr><td style="font-size:18px;font-weight:bold;color:#111827;padding-bottom:16px;">{{ $tienda }}</td></tr>

                @if ($esPrueba)
                    <tr><td style="font-size:15px;line-height:1.5;padding-bottom:16px;">
                        Éste es un <strong>correo de prueba</strong>: los avisos de stock sí llegan a este correo.
                        @if (count($productos) > 0)
                            Así se ven; éstos son los productos que hoy están en su mínimo o agotados:
                        @else
                            Ahorita ningún producto está en su mínimo.
                        @endif
                    </td></tr>
                @else
                    <tr><td style="font-size:15px;line-height:1.5;padding-bottom:16px;">
                        {{ count($productos) === 1 ? 'Este producto llegó a su mínimo' : 'Estos productos llegaron a su mínimo' }}.
                        Conviene reponerlos pronto:
                    </td></tr>
                @endif

                @if (count($productos) > 0)
                    <tr><td style="padding-bottom:20px;">
                        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:14px;">
                            <tr>
                                <th align="left" style="padding:8px;border-bottom:2px solid #E5E7EB;color:#6B7280;font-weight:normal;">Producto</th>
                                <th align="right" style="padding:8px;border-bottom:2px solid #E5E7EB;color:#6B7280;font-weight:normal;">Quedan</th>
                                <th align="right" style="padding:8px;border-bottom:2px solid #E5E7EB;color:#6B7280;font-weight:normal;">Mínimo</th>
                                <th align="left" style="padding:8px;border-bottom:2px solid #E5E7EB;color:#6B7280;font-weight:normal;">Ubicación</th>
                            </tr>
                            @foreach ($productos as $p)
                                <tr>
                                    <td style="padding:8px;border-bottom:1px solid #F3F4F6;">
                                        <div style="font-weight:bold;color:#111827;">{{ $p['nombre'] }}</div>
                                        <div style="color:#6B7280;font-size:12px;">{{ $p['codigo'] }}</div>
                                    </td>
                                    <td align="right" style="padding:8px;border-bottom:1px solid #F3F4F6;white-space:nowrap;">
                                        @if ($p['agotado'])
                                            <span style="color:#B91C1C;font-weight:bold;">Agotado</span>
                                        @else
                                            <span style="color:#B45309;font-weight:bold;">{{ $p['quedan'] }}</span>
                                        @endif
                                    </td>
                                    <td align="right" style="padding:8px;border-bottom:1px solid #F3F4F6;white-space:nowrap;">{{ $p['minimo'] }}</td>
                                    <td style="padding:8px;border-bottom:1px solid #F3F4F6;">{{ $p['ubicacion'] }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </td></tr>
                @endif

                <tr><td align="center" style="padding-bottom:20px;">
                    <a href="{{ $enlace }}" style="display:inline-block;background:#4F46E5;color:#FFFFFF;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:10px;">Ver Alertas de stock</a>
                </td></tr>
                <tr><td style="font-size:12px;line-height:1.5;color:#9CA3AF;">
                    Te llega porque en Configuración → Notificaciones están activadas las alertas de stock bajo por correo.
                    Sólo llega un aviso por producto cada vez que baja a su mínimo o se agota.
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>
