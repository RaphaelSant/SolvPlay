<?php

namespace App\Http\Controllers\Organizer;

use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\User;
use App\Notifications\EventManagerAdded;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Co-organizadores de uma partida: o dono adiciona/remove; o co-organizador pode sair. */
class ManagerController extends Controller
{
    use Concerns;

    public const MAX_PER_EVENT = 5;

    public function store(Request $request, Event $event, AuditLogger $audit)
    {
        Gate::authorize('own', $event);
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        $user = User::where('email', mb_strtolower(trim($data['email'])))->first();
        if (! $user || $user->is_blocked) {
            throw new DomainRuleException('Nenhum usuário cadastrado com esse e-mail. Peça para a pessoa criar a conta no SolvPlay.');
        }
        if ($event->isOwnedBy($user)) {
            throw new DomainRuleException('Você já é o dono desta partida.');
        }
        if ($event->managers()->whereKey($user->id)->exists()) {
            throw new DomainRuleException("{$user->name} já ajuda a organizar esta partida.");
        }
        if ($event->managers()->count() >= self::MAX_PER_EVENT) {
            throw new DomainRuleException('Limite de '.self::MAX_PER_EVENT.' co-organizadores por partida.');
        }

        $event->managers()->attach($user->id, ['added_by' => $request->user()->id]);
        $audit->log('event.manager_added', $event, [], ['user_id' => $user->id]);
        $user->notify(new EventManagerAdded($event, $request->user()));

        return $this->done($event, "{$user->name} agora ajuda a organizar a partida.");
    }

    public function destroy(Request $request, Event $event, User $user, AuditLogger $audit)
    {
        $leaving = $request->user()->id === $user->id;
        if (! $leaving) {
            Gate::authorize('own', $event);
        }
        $event->managers()->detach($user->id);
        $audit->log('event.manager_removed', $event, ['user_id' => $user->id], []);

        if ($leaving) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Você saiu da organização.', 'redirect' => route('dashboard')]);
            }

            return redirect()->route('dashboard')->with('success', 'Você saiu da organização.');
        }

        return $this->done($event, "{$user->name} não organiza mais a partida.");
    }
}
