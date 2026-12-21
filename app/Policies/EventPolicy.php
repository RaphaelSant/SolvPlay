<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function view(?User $user, Event $event): bool
    {
        return $event->visibility === 'public' || $user?->isSuperadmin() || $event->isManagedBy($user)
            || ($user && $event->participants()->where('user_id', $user->id)->exists());
    }

    /** Operar a partida: lista, check-in, times, jogos e placar (dono ou co-organizador). */
    public function manage(User $user, Event $event): bool
    {
        return $user->isSuperadmin() || $event->isManagedBy($user);
    }

    /** Ações do dono: editar, cancelar, duplicar e escolher co-organizadores. */
    public function own(User $user, Event $event): bool
    {
        return $event->isOwnedBy($user) || $user->isSuperadmin();
    }
}
