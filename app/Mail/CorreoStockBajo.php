<?php

namespace App\Mail;

use App\Support\Tienda;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Facades\Route;

/*
    Correo de aviso de stock (App\Support\AvisoStock): los productos que llegaron a su mínimo o se agotaron.
    También el "correo de prueba" de Configuración → Notificaciones ($esPrueba).
    Quién lo manda (servidor, correo y contraseña) se escribe en el archivo .env (MAIL_...).
*/
class CorreoStockBajo extends Mailable
{
    /** @param array<int, array{nombre: string, codigo: string, quedan: string, minimo: string, ubicacion: string, agotado: bool}> $productos */
    public function __construct(public array $productos, public bool $esPrueba = false)
    {
    }

    public function envelope(): Envelope
    {
        $agotados = count(array_filter($this->productos, fn ($p) => $p['agotado']));
        $total = count($this->productos);

        $asunto = match (true) {
            $this->esPrueba => 'Correo de prueba: avisos de stock',
            $total === 1 && $agotados === 1 => 'Se agotó: ' . $this->productos[0]['nombre'],
            $total === 1 => 'Stock bajo: ' . $this->productos[0]['nombre'],
            $agotados > 0 => "Stock bajo: {$total} productos ({$agotados} " . ($agotados === 1 ? 'agotado' : 'agotados') . ')',
            default => "Stock bajo: {$total} productos",
        };

        return new Envelope(subject: $asunto . ' · ' . Tienda::nombre());
    }

    public function content(): Content
    {
        return new Content(view: 'correos.stockBajo', with: [
            'tienda' => Tienda::nombre(),
            'enlace' => Route::has('administrador.alertas.index') ? route('administrador.alertas.index') : url('/'),
        ]);
    }
}
