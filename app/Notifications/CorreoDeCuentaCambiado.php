<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso a la dirección anterior: quien robe una sesión no puede cambiar el correo en silencio. */
class CorreoDeCuentaCambiado extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('El correo de tu cuenta cambió')
            ->greeting('Hola')
            ->line('El correo de tu cuenta en '.config('app.name').' se cambió y esta dirección ya no sirve para entrar.')
            ->line('Si fuiste tú, no tienes que hacer nada.')
            ->line('Si no fuiste tú, avisa de inmediato al administrador del sitio.')
            ->salutation(config('app.name'));
    }
}
