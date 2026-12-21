<?php

namespace App\Http\Controllers\Organizer;

use App\Enums\TeamMode;
use App\Exceptions\DomainRuleException;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Team;
use App\Notifications\TeamsReady;
use App\Services\GameService;
use App\Services\PlanFeatureService;
use App\Services\TeamBuilderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    use Concerns;

    public function __construct(private TeamBuilderService $builder) {}

    public function build(Request $request, Event $event, PlanFeatureService $plans)
    {
        Gate::authorize('manage', $event);
        $data = $request->validate([
            'mode' => ['required', Rule::enum(TeamMode::class)],
            'teams' => ['nullable', 'integer', 'min:2', 'max:8'],
        ]);
        $mode = TeamMode::from($data['mode']);
        if ($mode === TeamMode::Balanced && ! $plans->can($event->organizer, 'balanced_draw')) {
            throw new DomainRuleException('O sorteio equilibrado é um recurso dos planos pagos.');
        }
        $teams = $this->builder->build($event, $mode, $data['teams'] ?? null);

        $how = $mode === TeamMode::Pelada ? 'no modo pelada' : 'por '.mb_strtolower($mode->label());

        return $this->done($event, $teams->count()." times montados {$how}.");
    }

    public function move(Request $request, Event $event)
    {
        Gate::authorize('manage', $event);
        $data = $request->validate(['participant_id' => ['required', 'integer'], 'team_id' => ['required', 'integer']]);
        $p = EventParticipant::where('event_id', $event->id)->findOrFail($data['participant_id']);
        $t = Team::where('event_id', $event->id)->findOrFail($data['team_id']);
        $this->builder->move($event, $p, $t);

        return $this->done($event, "{$p->short_name} foi para o {$t->name}.");
    }

    /** Jogador atrasado com os times fechados: fila de espera ou último time da fila. */
    public function placeLate(Request $request, Event $event, EventParticipant $participant, GameService $games)
    {
        Gate::authorize('manage', $event);
        abort_unless($participant->event_id === $event->id, 404);
        $data = $request->validate(['mode' => ['required', Rule::in(['queue', 'last_team'])]]);
        [$mode, $team, $created] = $games->placeLate($event, $participant, $data['mode']);

        $msg = match (true) {
            $mode === 'queue' => "{$participant->short_name} entrou na fila (".$event->participants()->whereNotNull('queued_at')->whereNull('left_at')->count().'º).',
            $created => "{$participant->short_name} abriu o {$team->name} (fim da fila).",
            default => "{$participant->short_name} entrou no {$team->name}.",
        };

        return $this->done($event, $msg);
    }

    public function lock(Request $request, Event $event, GameService $games)
    {
        Gate::authorize('manage', $event);
        $lock = $request->boolean('locked');
        $games->lockTeams($event, $lock);

        if ($lock) {
            foreach ($event->teams()->with('members.user')->get() as $team) {
                foreach ($team->members as $m) {
                    $m->user?->notify(new TeamsReady($event, $team));
                }
            }
        }

        return $this->done($event, $lock ? 'Times fechados! Bora jogar. 🏁' : 'Times reabertos para ajustes.');
    }

    public function rename(Request $request, Team $team)
    {
        Gate::authorize('manage', $team->event);
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:40'],
            'color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);
        $team->update(array_filter($data));

        return $this->done($team->event, 'Time atualizado.');
    }
}
