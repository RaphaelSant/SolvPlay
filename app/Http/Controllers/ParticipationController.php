<?php

namespace App\Http\Controllers;

use App\Enums\ParticipantStatus;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Services\ParticipationService;

class ParticipationController extends Controller
{
    public function __construct(private ParticipationService $service) {}

    public function store(Event $event)
    {
        $p = $this->service->request($event, auth()->user());

        $msg = match ($p->status) {
            ParticipantStatus::Approved => 'Você está na lista! Confirme sua presença perto do jogo.',
            ParticipantStatus::Requested => 'Pedido enviado. Aguarde a aprovação do organizador.',
            ParticipantStatus::Waitlist => 'Partida lotada: você entrou na lista de espera.',
            default => 'Pedido registrado.',
        };

        return back()->with('success', $msg);
    }

    public function confirm(EventParticipant $participant)
    {
        abort_unless($participant->user_id === auth()->id(), 403);
        $this->service->confirm($participant);

        return back()->with('success', 'Presença confirmada. Bom jogo! ⚽');
    }

    public function destroy(EventParticipant $participant)
    {
        abort_unless($participant->user_id === auth()->id(), 403);
        $this->service->cancel($participant);

        return back()->with('success', 'Sua participação foi cancelada.');
    }
}
