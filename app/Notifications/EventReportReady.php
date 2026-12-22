<?php

namespace App\Notifications;

use App\Models\Event;
use App\Models\EventReport;

class EventReportReady extends BaseNotification
{
    public function __construct(public Event $event, public EventReport $report) {}

    protected function payload(): array
    {
        return ['icon' => '📊', 'title' => 'Relatório da partida pronto', 'url' => route('reports.show', $this->report),
            'body' => "Veja quem foi o artilheiro de \"{$this->event->title}\" e conte como foi a partida ⭐"];
    }
}
