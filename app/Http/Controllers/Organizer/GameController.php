<?php

namespace App\Http\Controllers\Organizer;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\Game;
use App\Models\GameEvent;
use App\Services\EventReportService;
use App\Services\GameService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class GameController extends Controller
{
    use Concerns;

    public function __construct(private GameService $games) {}

    public function round(Request $request, Event $event)
    {
        Gate::authorize('manage', $event);
        $d = $request->validate([
            'format' => ['required', 'in:round_robin,single'],
            'home_team_id' => ['nullable', 'integer'],
            'away_team_id' => ['nullable', 'integer'],
        ]);
        $round = $this->games->createRound($event, $d['format'], $d['home_team_id'] ?? null, $d['away_team_id'] ?? null);

        return $this->done($event, "Rodada {$round->number} criada com {$round->games()->count()} jogo(s).");
    }

    public function next(Event $event)
    {
        Gate::authorize('manage', $event);
        $g = $this->games->nextWinnerStays($event)->load(['homeTeam', 'awayTeam']);

        return $this->done($event, "Jogo {$g->sequence}: {$g->homeTeam->name} x {$g->awayTeam->name}.");
    }

    public function start(Game $game)
    {
        Gate::authorize('manage', $game->event);
        $this->games->start($game);

        return $this->done($game->event, 'Bola rolando! ⏱️');
    }

    public function timer(Request $request, Game $game)
    {
        Gate::authorize('manage', $game->event);
        $action = $request->validate(['action' => ['required', 'in:pause,resume,add,sub']])['action'];
        $this->games->timer($game, $action);

        return $this->done($game->event, match ($action) {
            'pause' => 'Cronômetro pausado.',
            'resume' => 'Cronômetro retomado.',
            'add' => '+1 minuto.',
            'sub' => '−1 minuto.',
        });
    }

    public function substitute(Request $request, Game $game)
    {
        Gate::authorize('manage', $game->event);
        $d = $request->validate([
            'out_id' => ['required', 'integer'],
            'in_id' => ['nullable', 'integer', 'required_without:guest_name'],
            'guest_name' => ['nullable', 'string', 'min:2', 'max:80', 'required_without:in_id'],
            'leaves' => ['boolean'],
        ]);
        [$in, $out] = $this->games->substitute($game, (int) $d['out_id'], $d['in_id'] ?? null, $d['guest_name'] ?? null, (bool) ($d['leaves'] ?? false), auth()->id());

        return $this->done($game->event, 'Entrou '.$in->short_name.', saiu '.rtrim($out->short_name, '.').'.'.(($d['leaves'] ?? false) ? ' 🚑' : ''));
    }

    public function play(Request $request, Game $game)
    {
        Gate::authorize('manage', $game->event);
        $d = $request->validate([
            'type' => ['required', Rule::in(GameEvent::TYPES)],
            'team_id' => ['required', 'integer'],
            'participant_id' => ['nullable', 'integer'],
            'assist_participant_id' => ['nullable', 'integer'],
            'value' => ['nullable', 'integer', 'between:1,3'],
            'minute' => ['nullable', 'integer', 'between:0,600'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $play = $this->games->addPlay($game, $d, auth()->id());

        $msg = match ($play->type) {
            'score' => ucfirst($game->event->sport->score_label).' registrado!',
            'own_goal' => 'Gol contra registrado.',
            'highlight' => 'Lance de destaque salvo. 🎬',
            'save' => 'Defesa registrada. 🧤',
            'card' => 'Cartão registrado.',
            default => 'Lance registrado.',
        };

        return $this->done($game->event, $msg);
    }

    public function removePlay(GameEvent $play)
    {
        $event = $play->game->event;
        Gate::authorize('manage', $event);
        $this->games->removePlay($play);

        return $this->done($event, 'Lance removido.');
    }

    public function finish(\Illuminate\Http\Request $request, Game $game)
    {
        Gate::authorize('manage', $game->event);
        $d = $request->validate(['draw_winner_team_id' => ['nullable', 'integer'], 'draw_random' => ['nullable', 'boolean']]);
        $random = (bool) ($d['draw_random'] ?? false);
        $g = $this->games->finish($game, isset($d['draw_winner_team_id']) ? (int) $d['draw_winner_team_id'] : null, $random)
            ->load(['homeTeam', 'awayTeam', 'winnerTeam', 'drawWinnerTeam', 'event']);
        $msg = $g->result === 'draw' ? "Empate em {$g->home_score} x {$g->away_score}." : "Vitória do {$g->winnerTeam->name}! ({$g->home_score} x {$g->away_score})";
        if ($g->drawWinnerTeam) {
            $msg .= ($random ? ' 🎲 Sorteio: ' : ' ').$g->drawWinnerTeam->name.' venceu o par ou ímpar'
                .($g->event->draw_rule === 'stays' ? ' e fica.' : ' e volta primeiro na fila.');
        }
        if ($g->rotation) {
            $names = \App\Models\EventParticipant::whereIn('id', array_column($g->rotation, 'participant_id'))->get()->map->short_name->join(', ');
            $to = \App\Models\Team::whereIn('id', array_unique(array_column($g->rotation, 'to')))->pluck('name')->join(' e ');
            $msg .= " {$names} completaram o {$to}.";
        }

        return $this->done($game->event, $msg);
    }

    public function drawRule(\Illuminate\Http\Request $request, \App\Models\Event $event)
    {
        Gate::authorize('manage', $event);
        $rule = $request->validate(['rule' => ['required', 'in:both_leave,stays']])['rule'];
        $event->update(['draw_rule' => $rule]);

        return $this->done($event, $rule === 'stays' ? 'Empate: quem ganhar o par ou ímpar fica.' : 'Empate: saem os dois; quem ganhar o par ou ímpar volta primeiro.');
    }

    /** Link secreto do telão para mandar no grupo; regenerate=1 invalida o anterior. */
    public function liveLink(Request $request, Event $event)
    {
        Gate::authorize('manage', $event);
        $regenerate = $request->boolean('regenerate');

        return response()->json([
            'url' => $event->liveShareUrl($regenerate),
            'message' => $regenerate ? 'Novo link gerado. O anterior parou de funcionar.' : null,
        ]);
    }

    public function reopen(Game $game)
    {
        Gate::authorize('manage', $game->event);
        $this->games->reopen($game);

        return $this->done($game->event, 'Jogo reaberto para correções.');
    }

    public function destroy(Game $game)
    {
        $event = $game->event;
        Gate::authorize('manage', $event);
        $this->games->deleteGame($game);

        return $this->done($event, 'Jogo removido.');
    }

    public function finishEvent(Event $event)
    {
        Gate::authorize('manage', $event);
        $this->games->finishEvent($event);
        $event->load('report');

        if (request()->expectsJson()) {
            return response()->json(['message' => 'Evento finalizado!', 'redirect' => route('reports.show', [$event->report, 'avaliar' => 1])]);
        }

        return redirect()->route('reports.show', [$event->report, 'avaliar' => 1])->with('success', 'Evento finalizado! Confira o relatório. 🏆');
    }

    public function regenerateReport(Event $event, EventReportService $reports)
    {
        Gate::authorize('manage', $event);
        abort_unless($event->status->value === 'finished', 422);
        $report = $reports->generate($event);

        return redirect()->route('reports.show', $report)->with('success', 'Relatório atualizado.');
    }
}
