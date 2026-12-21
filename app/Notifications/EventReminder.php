<?php

namespace App\Notifications;

use App\Models\Event;

class EventReminder extends BaseNotification
{
    protected bool $mail = true;

    public function __construct(public Event $event) {}

    protected function payload(): array
    {
        return ['icon' => '⏰', 'title' => 'Partida amanhã', 'url' => route('events.show', $this->event),
            'body' => "\"{$this->event->title}\" é amanhã às {$this->event->starts_at->format('H:i')} em {$this->event->venue->name}."];
    }
}
