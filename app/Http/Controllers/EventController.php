<?php

namespace App\Http\Controllers;

use App\Enums\ParticipantStatus;
use App\Models\Event;
use App\Services\MatchStatsService;
use Illuminate\Support\Facades\Gate;

class EventController extends Controller
{
    public function show(Event $event)
    {
        Gate::authorize('view', $event);
        $event->load(['sport', 'venue', 'organizer', 'participants.user', 'report']);
        $participation = $event->participationOf(auth()->user());

        $occupying = $event->participants->filter(fn ($p) => in_array($p->status->value, ParticipantStatus::occupying(), true));

        return view('events.show', [
            'event' => $event,
            'participation' => $participation,
            'players' => $occupying->sortBy(fn ($p) => $p->arrival_order ?? 999)->values(),
            'waitlist' => $event->participants->where('status', ParticipantStatus::Waitlist)->values(),
            'canManage' => auth()->check() && Gate::allows('manage', $event),
        ]);
    }

    public function live(Event $event)
    {
        Gate::authorize('view', $event);
        $event->load(['sport', 'venue']);

        return view('events.live', ['event' => $event]);
    }

    /** Estado ao vivo (placar, times, tabela) para polling. */
    public function liveData(Event $event, MatchStatsService $stats)
    {
        Gate::authorize('view', $event);

        return response()->json($this->liveState($event, $stats));
    }

    public static function liveState(Event $event, MatchStatsService $stats): array
    {
        $s = $stats->eventStats($event);
        $current = $s['games']->first(fn ($g) => $g->status->value === 'live')
            ?? $s['games']->first(fn ($g) => $g->status->value === 'scheduled');
        $names = collect($s['players'])->pluck('short_name', 'id');

        $mapGame = fn ($g) => [
            'id' => $g->id, 'sequence' => $g->sequence, 'round_id' => $g->round_id, 'status' => $g->status->value,
            'status_label' => $g->status->label(), 'result' => $g->result,
            'timer' => ['duration' => $g->duration_seconds, 'elapsed' => $g->elapsedSeconds(),
                'running' => $g->status->value === 'live' && ! $g->paused_at, 'paused' => (bool) $g->paused_at],
            'home' => ['id' => $g->home_team_id, 'name' => $g->homeTeam->name, 'color' => $g->homeTeam->color, 'score' => $g->home_score],
            'away' => ['id' => $g->away_team_id, 'name' => $g->awayTeam->name, 'color' => $g->awayTeam->color, 'score' => $g->away_score],
            'plays' => $g->plays->map(fn ($p) => [
                'id' => $p->id, 'type' => $p->type, 'team_id' => $p->team_id, 'value' => $p->value, 'minute' => $p->minute,
                'player' => $names[$p->participant_id] ?? null, 'assist' => $names[$p->assist_participant_id] ?? null, 'note' => $p->note,
            ])->values(),
        ];

        return [
            'status' => $event->status->value,
            'status_label' => $event->status->label(),
            'teams_locked' => $event->teams_locked,
            'score_label' => $event->sport->score_label,
            'current' => $current ? $mapGame($current) : null,
            'games' => $s['games']->map($mapGame)->values(),
            'table' => array_values($s['teams']),
            'players' => array_values(array_map(fn ($p) => array_intersect_key($p, array_flip(['id', 'name', 'short_name', 'team_id', 'team', 'color', 'games', 'wins', 'draws', 'losses', 'scores', 'assists', 'performance'])), $s['players'])),
            'totals' => $s['totals'],
            'report_url' => $event->report ? route('reports.show', $event->report) : null,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
