<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\User;

class EventManagerAdded extends BaseNotification
{
    protected bool $mail = true;

    public function __construct(public Event $event, public User $by) {}

    protected function payload(): array
    {
        return ['icon' => '🤝', 'title' => 'Você é co-organizador', 'url' => route('organizer.events.manage', $this->event),
            'body' => "{$this->by->name} te adicionou para ajudar a organizar \"{$this->event->title}\": lista, check-in, times e placar."];
    }
}
