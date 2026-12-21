<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\Team;

class TeamsReady extends BaseNotification
{
    public function __construct(public Event $event, public ?Team $team) {}

    protected function payload(): array
    {
        return ['icon' => '👕', 'title' => 'Times definidos', 'url' => route('events.live', $this->event),
            'body' => $this->team ? "Você joga no {$this->team->name} em \"{$this->event->title}\"." : "Os times de \"{$this->event->title}\" foram montados."];
    }
}
