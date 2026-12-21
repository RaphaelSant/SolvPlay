<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\ParticipantStatus as PS;
use App\Exceptions\DomainRuleException;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\User;
use App\Notifications\ParticipationUpdated;
use Illuminate\Support\Facades\DB;

/** Fluxo de inscrição, aprovação, presença e check-in (ordem de chegada). */
class ParticipationService
{
    public function request(Event $event, User $user): EventParticipant
    {
        return DB::transaction(function () use ($event, $user) {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();

            if (! $event->acceptsRequests()) {
                throw new DomainRuleException('Esta partida não está aceitando novos participantes.');
            }
            if ($event->organizer_id === $user->id) {
                throw new DomainRuleException('Você é o organizador desta partida. Adicione-se pelo painel.');
            }

            $p = EventParticipant::firstOrNew(['event_id' => $event->id, 'user_id' => $user->id]);
            if ($p->exists && ! in_array($p->status, [PS::Cancelled, PS::Rejected], true)) {
                throw new DomainRuleException('Você já está inscrito nesta partida.');
            }
            if ($p->exists && $p->status === PS::Rejected) {
                throw new DomainRuleException('O organizador recusou sua participação nesta partida.');
            }

            $hasSlot = $event->availableSlots() > 0;
            $p->status = match (true) {
                ! $event->auto_approve => PS::Requested,
                $hasSlot => PS::Approved,
                default => PS::Waitlist,
            };
            $p->checked_in_at = null;
            $p->arrival_order = null;
            $p->save();

            $event->refreshCapacityStatus();
            if ($p->status === PS::Requested) {
                $event->organizer->notify(new ParticipationUpdated($p, 'new_request'));
            }

            return $p;
        });
    }

    public function approve(EventParticipant $p): EventParticipant
    {
        return DB::transaction(function () use ($p) {
            $event = Event::whereKey($p->event_id)->lockForUpdate()->firstOrFail();
            if (! in_array($p->status, [PS::Requested, PS::Waitlist], true)) {
                throw new DomainRuleException('Este participante não está pendente.');
            }
            if ($event->availableSlots() <= 0) {
                throw new DomainRuleException('Não há vagas disponíveis. Aumente o limite ou mantenha na lista de espera.');
            }
            $p->update(['status' => PS::Approved]);
            $event->refreshCapacityStatus();
            $p->user?->notify(new ParticipationUpdated($p, 'approved'));

            return $p;
        });
    }

    public function reject(EventParticipant $p): void
    {
        DB::transaction(function () use ($p) {
            $wasOccupying = in_array($p->status->value, PS::occupying(), true);
            $p->update(['status' => PS::Rejected, 'checked_in_at' => null, 'arrival_order' => null]);
            $p->teams()->detach();
            $p->user?->notify(new ParticipationUpdated($p, 'rejected'));
            if ($wasOccupying) {
                $this->promoteWaitlist($p->event);
            }
            $p->event->refreshCapacityStatus();
        });
    }

    public function confirm(EventParticipant $p): EventParticipant
    {
        if ($p->status !== PS::Approved && $p->status !== PS::Confirmed) {
            throw new DomainRuleException('Sua participação ainda não foi aprovada.');
        }
        $p->update(['status' => PS::Confirmed, 'confirmed_at' => now()]);

        return $p;
    }

    public function cancel(EventParticipant $p): void
    {
        DB::transaction(function () use ($p) {
            if ($p->event->status === EventStatus::Finished) {
                throw new DomainRuleException('A partida já foi finalizada.');
            }
            $wasOccupying = in_array($p->status->value, PS::occupying(), true);
            $p->update(['status' => PS::Cancelled, 'checked_in_at' => null, 'arrival_order' => null, 'confirmed_at' => null]);
            $p->teams()->detach();
            if ($wasOccupying) {
                $this->promoteWaitlist($p->event);
            }
            $p->event->refreshCapacityStatus();
        });
    }

    /** Promove o primeiro da lista de espera quando abre vaga (só com aprovação automática). */
    public function promoteWaitlist(Event $event): ?EventParticipant
    {
        $event->refresh();
        if (! $event->auto_approve || $event->availableSlots() <= 0) {
            return null;
        }
        $next = $event->participants()->where('status', PS::Waitlist->value)->orderBy('created_at')->first();
        if ($next) {
            $next->update(['status' => PS::Approved]);
            $next->user?->notify(new ParticipationUpdated($next, 'promoted'));
        }

        return $next;
    }

    /** Adiciona jogador avulso (sem conta) direto como confirmado. */
    public function addGuest(Event $event, string $name): EventParticipant
    {
        return DB::transaction(function () use ($event, $name) {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            if ($event->availableSlots() <= 0) {
                throw new DomainRuleException('Não há vagas disponíveis.');
            }
            $p = $event->participants()->create([
                'guest_name' => mb_substr(trim($name), 0, 80),
                'status' => PS::Confirmed,
                'confirmed_at' => now(),
            ]);
            $event->refreshCapacityStatus();

            return $p;
        });
    }

    /** Adiciona o próprio organizador à lista. */
    public function addOrganizer(Event $event, ?int $userId = null): EventParticipant
    {
        return DB::transaction(function () use ($event, $userId) {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $p = EventParticipant::firstOrNew(['event_id' => $event->id, 'user_id' => $userId ?? $event->organizer_id]);
            if ($p->exists && in_array($p->status->value, PS::occupying(), true)) {
                return $p;
            }
            if ($event->availableSlots() <= 0) {
                throw new DomainRuleException('Não há vagas disponíveis.');
            }
            $p->fill(['status' => PS::Confirmed, 'confirmed_at' => now()])->save();
            $event->refreshCapacityStatus();

            return $p;
        });
    }

    /**
     * Check-in: registra a chegada com número sequencial. Lock pessimista no evento
     * garante ordem única mesmo com dois cliques simultâneos.
     */
    public function checkIn(EventParticipant $p): EventParticipant
    {
        return DB::transaction(function () use ($p) {
            $event = Event::whereKey($p->event_id)->lockForUpdate()->firstOrFail();
            $p->refresh();
            if (! in_array($p->status->value, PS::occupying(), true)) {
                throw new DomainRuleException('Apenas participantes aprovados podem fazer check-in.');
            }
            if ($p->checked_in_at) {
                return $p;
            }
            $next = (int) $event->participants()->max('arrival_order') + 1;
            $p->update([
                'checked_in_at' => now(),
                'arrival_order' => $next,
                'status' => PS::Confirmed,
                'confirmed_at' => $p->confirmed_at ?? now(),
            ]);

            return $p;
        });
    }

    /** Desfaz check-in e reordena os demais para não deixar buracos. */
    public function undoCheckIn(EventParticipant $p): void
    {
        DB::transaction(function () use ($p) {
            $event = Event::whereKey($p->event_id)->lockForUpdate()->firstOrFail();
            $p->refresh();
            if (! $p->arrival_order) {
                return;
            }
            $p->update(['checked_in_at' => null, 'arrival_order' => null]);
            $order = 1;
            foreach ($event->participants()->whereNotNull('arrival_order')->orderBy('arrival_order')->get() as $other) {
                if ($other->arrival_order !== $order) {
                    $other->update(['arrival_order' => $order]);
                }
                $order++;
            }
        });
    }
}
