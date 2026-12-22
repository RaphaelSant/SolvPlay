<?php

namespace App\Http\Controllers\Organizer;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Services\ParticipationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ParticipantController extends Controller
{
    use Concerns;

    public function __construct(private ParticipationService $service) {}

    public function guest(Request $request, Event $event)
    {
        Gate::authorize('manage', $event);
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80']]);
        $this->service->addGuest($event, $data['name']);

        return $this->done($event, 'Avulso adicionado.');
    }

    public function self(Event $event)
    {
        Gate::authorize('manage', $event);
        $this->service->addOrganizer($event, auth()->id());

        return $this->done($event, 'Você foi incluído na lista.');
    }

    public function action(Request $request, EventParticipant $participant, string $action)
    {
        $event = $participant->event;
        Gate::authorize('manage', $event);

        $msg = match ($action) {
            'approve' => [$this->service->approve($participant), 'Participante aprovado.'][1],
            'reject' => [$this->service->reject($participant), 'Participante recusado.'][1],
            'checkin' => 'Chegada nº '.$this->service->checkIn($participant)->arrival_order.' registrada.',
            'undo-checkin' => [$this->service->undoCheckIn($participant), 'Check-in desfeito.'][1],
            'rating' => [$participant->update(['rating' => $request->validate(['rating' => ['required', 'integer', 'between:1,5']])['rating']]), 'Nível atualizado.'][1],
            'remove' => $this->remove($participant),
            'paid' => [$participant->update(['paid_at' => now()]), "{$participant->short_name} marcado como pago 💰"][1],
            'unpaid' => [$participant->update(['paid_at' => null]), 'Pagamento desmarcado.'][1],
        };

        return $this->done($event, $msg);
    }

    private function remove(EventParticipant $p): string
    {
        if (! $p->guest_name) {
            throw new DomainRuleException('Use "Recusar" para remover jogadores com conta.');
        }
        $event = $p->event;
        $p->teams()->detach();
        $p->delete();
        $this->service->promoteWaitlist($event);
        $event->refreshCapacityStatus();

        return 'Avulso removido.';
    }
}
