<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function view(?User $user, Event $event): bool
    {
        return $event->visibility === 'public' || $event->isOwnedBy($user) || $user?->isSuperadmin()
            || ($user && $event->participants()->where('user_id', $user->id)->exists());
    }

    public function manage(User $user, Event $event): bool
    {
        return $event->isOwnedBy($user) || $user->isSuperadmin();
    }
}
