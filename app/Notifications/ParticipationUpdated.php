<?php

namespace App\Notifications;

use App\Models\EventParticipant;

class ParticipationUpdated extends BaseNotification
{
    public function __construct(public EventParticipant $participant, public string $kind)
    {
        $this->mail = in_array($kind, ['approved', 'promoted'], true);
    }

    protected function payload(): array
    {
        $e = $this->participant->event;
        $name = $this->participant->display_name;

        return match ($this->kind) {
            'new_request' => ['icon' => '🙋', 'title' => 'Novo pedido de participação', 'body' => "{$name} quer jogar em \"{$e->title}\".", 'url' => route('organizer.events.manage', $e)],
            'approved' => ['icon' => '✅', 'title' => 'Você está dentro!', 'body' => "Sua participação em \"{$e->title}\" foi aprovada. Confirme sua presença.", 'url' => route('events.show', $e)],
            'promoted' => ['icon' => '🎉', 'title' => 'Abriu uma vaga para você', 'body' => "Você saiu da lista de espera de \"{$e->title}\".", 'url' => route('events.show', $e)],
            'rejected' => ['icon' => '🚫', 'title' => 'Participação não aprovada', 'body' => "O organizador de \"{$e->title}\" não aprovou sua participação.", 'url' => route('events.show', $e)],
            default => ['icon' => 'ℹ️', 'title' => 'Atualização', 'body' => $e->title, 'url' => route('events.show', $e)],
        };
    }
}
