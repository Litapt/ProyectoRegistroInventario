<?php

namespace App\Mail;

use App\Support\CodigoRecuperacion;
use App\Support\Tienda;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/*
    Correo con el código para restablecer la contraseña.
    Quién lo manda (servidor, correo y contraseña) se escribe en el archivo .env (MAIL_...).
    Mientras MAIL_MAILER=log, el correo no sale: se escribe en storage/logs/laravel.log.
*/
class CorreoCodigoRecuperacion extends Mailable
{
    public function __construct(public string $nombre, public string $codigo)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Tu código para restablecer la contraseña · ' . Tienda::nombre());
    }

    public function content(): Content
    {
        return new Content(view: 'correos.codigoRecuperacion', with: [
            'tienda' => Tienda::nombre(),
            'minutos' => CodigoRecuperacion::MINUTOS_VIGENCIA,
        ]);
    }
}
