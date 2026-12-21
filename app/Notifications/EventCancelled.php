<?php

namespace App\Notifications;

use App\Models\Event;

class EventCancelled extends BaseNotification
{
    protected bool $mail = true;

    public function __construct(public Event $event) {}

    protected function payload(): array
    {
        return ['icon' => '❌', 'title' => 'Partida cancelada', 'url' => route('events.show', $this->event),
            'body' => "\"{$this->event->title}\" de {$this->event->starts_at->format('d/m H:i')} foi cancelada pelo organizador."];
    }
}
