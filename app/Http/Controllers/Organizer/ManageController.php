<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\ParticipantStatus;
use App\Enums\TeamMode;
use App\Http\Controllers\Controller;
use App\Http\Controllers\EventController as PublicEventController;
use App\Models\Event;
use App\Services\MatchStatsService;
use App\Services\PlanFeatureService;
use App\Services\TeamBuilderService;
use Illuminate\Support\Facades\Gate;

class ManageController extends Controller
{
    public function show(Event $event, MatchStatsService $stats, PlanFeatureService $plans)
    {
        Gate::authorize('manage', $event);
        $event->load(['sport', 'venue', 'report']);

        return view('organizer.events.manage', [
            'event' => $event,
            'state' => self::buildState($event, $stats),
            'canBalanced' => $plans->can($event->organizer, 'balanced_draw'),
            'canExport' => $plans->can($event->organizer, 'export_stats'),
            'modes' => TeamMode::cases(),
        ]);
    }

    public function state(Event $event, MatchStatsService $stats)
    {
        Gate::authorize('manage', $event);

        return response()->json(self::buildState($event, $stats));
    }

    public static function buildState(Event $event, MatchStatsService $stats): array
    {
        $event->loadMissing('sport');
        $teamOf = [];
        foreach ($event->teams()->with('members')->get() as $t) {
            foreach ($t->members as $m) {
                $teamOf[$m->id] = $t->id;
            }
        }
        $participants = $event->participants()->with('user:id,name,avatar_path')
            ->orderByRaw('arrival_order is null, arrival_order')->orderBy('created_at')->get();

        $queuePos = $participants->filter(fn ($p) => $p->queued_at && ! $p->left_at)
            ->sortBy(fn ($p) => [$p->queued_at->timestamp, $p->arrival_order ?? PHP_INT_MAX, $p->id])
            ->values()->mapWithKeys(fn ($p, $i) => [$p->id => $i + 1])->all();
        $games = app(\App\Services\GameService::class);
        $lateTarget = null;
        if ($event->teams_locked) {
            [$t, $full] = $games->lastTeamTarget($event);
            $lateTarget = ['name' => $t?->name, 'color' => $t?->color, 'full' => $full];
        }

        $builder = app(TeamBuilderService::class);
        $eligible = $builder->eligible($event)->count();
        $me = auth()->user();
        $event->loadMissing('venue');
        $occupying = ParticipantStatus::occupying();
        $payers = $participants->filter(fn ($p) => in_array($p->status->value, $occupying, true));
        $paidCount = $payers->filter(fn ($p) => $p->paid_at)->count();
        $feedback = \App\Models\Feedback::where('event_id', $event->id);
        $playerFb = (clone $feedback)->where('role', 'player')->with('user:id,name')->latest()->get();

        return [
            'event' => [
                'status' => $event->status->value, 'status_label' => $event->status->label(),
                'teams_locked' => $event->teams_locked, 'team_mode' => $event->team_mode?->value,
                'max' => $event->max_participants, 'occupied' => $event->occupiedSlots(),
                'players_per_team' => $event->players_per_team, 'draw_rule' => $event->draw_rule ?? 'both_leave',
                'suggested_teams' => $builder->suggestedTeamCount($event, max(2, $eligible)),
                'eligible' => $eligible,
                'uuid' => $event->uuid, 'title' => $event->title, 'url' => route('events.show', $event),
                'when' => \Illuminate\Support\Str::ucfirst($event->starts_at->translatedFormat('D, d/m · H\\hi')),
                'venue' => $event->venue?->name,
                'price_cents' => (int) $event->price_cents, 'pix_key' => $event->pix_key,
            ],
            'payments' => [
                'paid' => $paidCount, 'total' => $payers->count(),
                'collected_cents' => $paidCount * (int) $event->price_cents,
                'expected_cents' => $payers->count() * (int) $event->price_cents,
            ],
            'feedback' => [
                'given' => $me ? (clone $feedback)->where('user_id', $me->id)->where('role', 'organizer')->exists() : false,
                'players_avg' => $playerFb->count() ? round($playerFb->avg('score'), 1) : null,
                'players_count' => $playerFb->count(),
                'comments' => $playerFb->filter(fn ($f) => $f->comment)->take(20)
                    ->map(fn ($f) => ['name' => \Illuminate\Support\Str::before($f->user?->name ?? 'Jogador', ' '), 'score' => $f->score, 'comment' => $f->comment])->values(),
            ],
            'participants' => $participants->map(fn ($p) => [
                'id' => $p->id, 'name' => $p->display_name, 'short' => $p->short_name, 'guest' => (bool) $p->guest_name,
                'user_url' => $p->user_id ? route('players.show', $p->user_id) : null,
                'status' => $p->status->value, 'status_label' => $p->status->label(), 'status_color' => $p->status->color(),
                'checked_in' => (bool) $p->checked_in_at, 'arrival_order' => $p->arrival_order,
                'checked_in_at' => $p->checked_in_at?->format('H:i'), 'rating' => $p->rating,
                'team_id' => $teamOf[$p->id] ?? null,
                'left' => (bool) $p->left_at,
                'queue_pos' => $queuePos[$p->id] ?? null,
                'paid' => (bool) $p->paid_at,
            ])->values(),
            'teams' => $event->teams()->with('members')->get()->map(fn ($t) => [
                'id' => $t->id, 'name' => $t->name, 'color' => $t->color,
                'members' => $t->members->map(fn ($m) => ['id' => $m->id, 'name' => $m->short_name, 'arrival_order' => $m->arrival_order, 'rating' => $m->rating])->values(),
            ])->values(),
            'live' => PublicEventController::liveState($event, $stats),
            'organization' => [
                'owner' => $event->organizer()->value('name'),
                'is_owner' => $me && Gate::forUser($me)->allows('own', $event),
                'me' => $me?->id,
                'managers' => $event->managers()->orderBy('event_managers.created_at')->get(['users.id', 'users.name', 'users.email'])
                    ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => self::maskEmail($u->email)])->values(),
            ],
            'queue' => $event->teams_locked ? $games->waitingQueue($event) : [],
            'late_target' => $lateTarget,
        ];
    }

    private static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 2).str_repeat('•', max(1, min(6, mb_strlen($local) - 2))).'@'.$domain;
    }

    public function exportCsv(Event $event, MatchStatsService $stats, PlanFeatureService $plans)
    {
        Gate::authorize('manage', $event);
        abort_unless($plans->can($event->organizer, 'export_stats'), 403, 'Exportação disponível nos planos pagos.');
        $s = $stats->eventStats($event);

        return response()->streamDownload(function () use ($s) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
            fputcsv($out, ['Jogador', 'Time', 'Jogos', 'Vitórias', 'Empates', 'Derrotas', 'Pontos/Gols', 'Assistências', 'Gols contra', 'Destaques', 'Defesas', 'Aproveitamento %', 'Índice'], ';');
            foreach ($s['players'] as $p) {
                fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'".$v : $v, // evita injeção de fórmula
                    [$p['name'], $p['team'], $p['games'], $p['wins'], $p['draws'], $p['losses'], $p['scores'], $p['assists'], $p['own_goals'], $p['highlights'], $p['saves'], $p['win_rate'], $p['performance']]), ';');
            }
            fclose($out);
        }, 'estatisticas-'.$event->uuid.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
