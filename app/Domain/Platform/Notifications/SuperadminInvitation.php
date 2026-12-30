<?php

namespace App\Domain\Platform\Notifications;

use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent when another administrator creates a platform administrator. The link
 * sets the first password through the regular password reset flow.
 */
class SuperadminInvitation extends Notification
{
    public function __construct(private readonly string $token) {}

    /**
     * @return list<string>
     */
    public function via(User $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(User $notifiable): MailMessage
    {
        $url = route('password.reset', ['token' => $this->token, 'email' => $notifiable->email]);
        $minutes = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject('Tu acceso de administración al portal de agentes')
            ->greeting("Hola, {$notifiable->name}")
            ->line('Te dimos acceso de administración al portal de agentes de Mister Co.: empresas, agentes, módulos y usuarios de todas las cuentas.')
            ->action('Definir mi contraseña', $url)
            ->line("El enlace vence en {$minutes} minutos. Si venció, entrá al panel y elegí «¿Olvidaste tu contraseña?».")
            ->salutation('Mister Co.');
    }
}
