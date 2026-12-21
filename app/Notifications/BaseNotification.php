<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base das notificações: sempre no sino (database); por e-mail quando `$mail = true`.
 * Para enviar em background basta implementar ShouldQueue e rodar `queue:work`.
 */
abstract class BaseNotification extends Notification
{
    use Queueable;

    protected bool $mail = false;

    abstract protected function payload(): array; // title, body, url, icon

    public function via(object $notifiable): array
    {
        return $this->mail ? ['database', 'mail'] : ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload();
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->payload();

        return (new MailMessage)
            ->subject($p['title'].' · SolvPlay')
            ->greeting('Olá, '.strtok($notifiable->name, ' ').'!')
            ->line($p['body'])
            ->action('Abrir no SolvPlay', $p['url'] ?? url('/'))
            ->salutation('Bom jogo! — Equipe SolvPlay');
    }
}
