<?php

namespace App\Http\Controllers;

use App\Enums\EventStatus;
use App\Enums\ParticipantStatus;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Organizer\Concerns;
use App\Models\Event;
use App\Models\Feedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/** Avaliação pós-partida: organizador (NPS 0–10) e jogadores (1–5 estrelas). */
class FeedbackController extends Controller
{
    use Concerns;

    public function organizer(Request $request, Event $event)
    {
        Gate::authorize('manage', $event);
        $this->assertFinished($event);
        $d = $request->validate([
            'score' => ['required', 'integer', 'between:0,10'],
            'tags' => ['nullable', 'array', 'max:10'],
            'tags.*' => [Rule::in(array_keys(Feedback::ORGANIZER_TAGS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->save($event, 'organizer', $d);

        return $this->done($event, 'Valeu pelo feedback! 💙');
    }

    public function player(Request $request, Event $event)
    {
        $this->assertFinished($event);
        $user = $request->user();
        $plays = $event->participants()->where('user_id', $user->id)
            ->whereIn('status', ParticipantStatus::occupying())->exists();
        abort_unless($plays && $event->organizer_id !== $user->id, 403, 'Só quem jogou pode avaliar a partida.');
        $d = $request->validate([
            'score' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->save($event, 'player', $d);

        return $request->expectsJson()
            ? response()->json(['message' => 'Valeu pela avaliação! ⭐'])
            : back()->with('success', 'Valeu pela avaliação! ⭐');
    }

    private function assertFinished(Event $event): void
    {
        if ($event->status !== EventStatus::Finished) {
            throw new DomainRuleException('A avaliação abre quando a partida for finalizada.');
        }
    }

    private function save(Event $event, string $role, array $d): void
    {
        Feedback::updateOrCreate(
            ['event_id' => $event->id, 'user_id' => auth()->id()],
            ['role' => $role, 'score' => $d['score'], 'tags' => array_values($d['tags'] ?? []) ?: null,
                'comment' => trim((string) ($d['comment'] ?? '')) ?: null],
        );
    }
}
