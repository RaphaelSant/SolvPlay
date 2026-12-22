<?php

namespace App\Http\Controllers;

use App\Enums\ParticipantStatus;
use App\Models\Event;
use App\Services\MatchStatsService;
use Illuminate\Http\Request;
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

    public function live(Request $request, Event $event)
    {
        $token = $this->authorizeLive($request, $event);
        $event->load(['sport', 'venue']);

        return view('events.live', [
            'event' => $event,
            'dataUrl' => route('events.live.data', array_filter([$event, 't' => $token])),
            'tv' => $request->boolean('tv'),
            'canView' => Gate::allows('view', $event),
        ]);
    }

    /** Estado ao vivo (placar, times, tabela) para polling. */
    public function liveData(Request $request, Event $event, MatchStatsService $stats)
    {
        $this->authorizeLive($request, $event);

        return response()->json($this->liveState($event, $stats));
    }

    /**
     * Telão: quem pode ver a partida, ou quem tem o link secreto (?t=). Devolve o token aceito
     * (para repassar ao polling) ou null quando o acesso veio pela policy.
     */
    private function authorizeLive(Request $request, Event $event): ?string
    {
        if (Gate::allows('view', $event)) {
            return $event->hasLiveToken($request->query('t')) ? $request->query('t') : null;
        }
        abort_unless($event->hasLiveToken($request->query('t')), 403);

        return $request->query('t');
    }

    public static function liveState(Event $event, MatchStatsService $stats): array
    {
        $s = $stats->eventStats($event);
        $current = $s['games']->first(fn ($g) => $g->status->value === 'live')
            ?? $s['games']->first(fn ($g) => $g->status->value === 'scheduled');
        $participants = $event->participants()->with('user:id,name')->get()->keyBy('id');
        $names = $participants->map(fn ($p) => $p->short_name);
        $lineupRows = \Illuminate\Support\Facades\DB::table('game_lineups')->whereIn('game_id', $s['games']->pluck('id'))->orderBy('id')->get()->groupBy('game_id');
        $teamMembers = $event->teams->mapWithKeys(fn ($t) => [$t->id => $t->members->pluck('id')->all()]);
        $clock = fn ($p) => $p->second !== null ? sprintf('%02d:%02d', intdiv($p->second, 60), $p->second % 60) : ($p->minute !== null ? $p->minute."'" : null);
        $lineup = function ($g, int $teamId) use ($lineupRows, $teamMembers, $participants) {
            $rows = $lineupRows->get($g->id);
            $list = $rows
                ? $rows->where('team_id', $teamId)->map(fn ($r) => ['id' => $r->participant_id, 'out' => (bool) $r->subbed_out_at, 'in' => (bool) $r->subbed_in_at])
                : collect($teamMembers[$teamId] ?? [])->map(fn ($id) => ['id' => $id, 'out' => false, 'in' => false]);

            return $list->map(fn ($r) => $r + ['name' => $participants[$r['id']]->short_name ?? '?', 'arrival_order' => $participants[$r['id']]->arrival_order ?? null])
                ->sortBy([['out', 'asc'], ['arrival_order', 'asc']])->values();
        };

        $mapGame = fn ($g) => [
            'id' => $g->id, 'sequence' => $g->sequence, 'round_id' => $g->round_id, 'status' => $g->status->value,
            'status_label' => $g->status->label(), 'result' => $g->result,
            'draw_winner' => $g->draw_winner_team_id ? ($g->draw_winner_team_id === $g->home_team_id ? $g->homeTeam->name : $g->awayTeam->name) : null,
            'timer' => ['duration' => $g->duration_seconds, 'elapsed' => $g->elapsedSeconds(),
                'running' => $g->status->value === 'live' && ! $g->paused_at, 'paused' => (bool) $g->paused_at],
            'home' => ['id' => $g->home_team_id, 'name' => $g->homeTeam->name, 'color' => $g->homeTeam->color, 'score' => $g->home_score],
            'away' => ['id' => $g->away_team_id, 'name' => $g->awayTeam->name, 'color' => $g->awayTeam->color, 'score' => $g->away_score],
            'plays' => $g->plays->map(fn ($p) => [
                'id' => $p->id, 'type' => $p->type, 'team_id' => $p->team_id, 'value' => $p->value, 'minute' => $p->minute,
                'player' => $names[$p->participant_id] ?? null, 'assist' => $names[$p->assist_participant_id] ?? null, 'note' => $p->note,
                'clock' => $clock($p),
            ])->values(),
            'lineup' => ['home' => $lineup($g, $g->home_team_id), 'away' => $lineup($g, $g->away_team_id)],
        ];

        return [
            'status' => $event->status->value,
            'status_label' => $event->status->label(),
            'teams_locked' => $event->teams_locked,
            'draw_rule' => $event->draw_rule ?? 'both_leave',
            'score_label' => $event->sport->score_label,
            'current' => $current ? $mapGame($current) : null,
            'games' => $s['games']->map($mapGame)->values(),
            'table' => array_values($s['teams']),
            'players' => array_values(array_map(fn ($p) => array_intersect_key($p, array_flip(['id', 'name', 'short_name', 'team_id', 'team', 'color', 'games', 'wins', 'draws', 'losses', 'scores', 'assists', 'performance'])), $s['players'])),
            'totals' => $s['totals'],
            'up_next' => app(\App\Services\GameService::class)->upNext($event, $current),
            'report_url' => $event->report ? route('reports.show', $event->report) : null,
            'updated_at' => now()->toIso8601String(),
        ];
    }
}
