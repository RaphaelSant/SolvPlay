<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\GameStatus;
use App\Exceptions\DomainRuleException;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Game;
use App\Models\GameEvent;
use App\Models\Round;
use App\Models\Team;
use App\Notifications\EventReportReady;
use Illuminate\Support\Facades\DB;

/** Rodadas, jogos sequenciais e placar ao vivo. */
class GameService
{
    public function __construct(private EventReportService $reports) {}

    public function lockTeams(Event $event, bool $locked): void
    {
        if ($locked && $event->teams()->count() < 2) {
            throw new DomainRuleException('Monte pelo menos 2 times antes de fechar.');
        }
        if (! $locked && $event->games()->exists()) {
            throw new DomainRuleException('Não é possível reabrir os times depois que os jogos começaram.');
        }
        $event->update(['teams_locked' => $locked]);
    }

    /**
     * Cria uma rodada.
     *  - round_robin: todos contra todos entre os times do evento.
     *  - single: um jogo entre dois times escolhidos.
     */
    public function createRound(Event $event, string $format, ?int $homeId = null, ?int $awayId = null): Round
    {
        $this->assertPlayable($event);

        return DB::transaction(function () use ($event, $format, $homeId, $awayId) {
            $number = (int) $event->rounds()->max('number') + 1;
            $round = $event->rounds()->create(['number' => $number]);
            $teams = $event->teams()->pluck('id')->all();

            $pairs = [];
            if ($format === 'round_robin') {
                for ($i = 0; $i < count($teams); $i++) {
                    for ($j = $i + 1; $j < count($teams); $j++) {
                        $pairs[] = [$teams[$i], $teams[$j]];
                    }
                }
            } else {
                if (! $homeId || ! $awayId || $homeId === $awayId || ! in_array($homeId, $teams) || ! in_array($awayId, $teams)) {
                    throw new DomainRuleException('Escolha dois times diferentes.');
                }
                $pairs[] = [$homeId, $awayId];
            }

            foreach ($pairs as [$h, $a]) {
                $this->newGame($event, $round, $h, $a);
            }
            $this->markInProgress($event);

            return $round;
        });
    }

    /**
     * "Quem ganha fica": cria o próximo jogo com o vencedor do último contra o time que
     * está há mais tempo esperando. Em empate, saem os dois e entram os próximos da fila.
     */
    public function nextWinnerStays(Event $event): Game
    {
        $this->assertPlayable($event);

        return DB::transaction(function () use ($event) {
            $last = $event->games()->where('status', GameStatus::Finished->value)->reorder('sequence', 'desc')->first();
            if ($event->games()->whereIn('status', [GameStatus::Scheduled->value, GameStatus::Live->value])->exists()) {
                throw new DomainRuleException('Finalize o jogo em andamento antes de chamar o próximo.');
            }
            $queue = $this->waitingQueue($event);

            if (! $last) {
                [$h, $a] = [$queue[0], $queue[1]];
            } elseif ($last->result === 'draw') {
                $rest = array_values(array_diff($queue, [$last->home_team_id, $last->away_team_id]));
                [$h, $a] = count($rest) >= 2 ? [$rest[0], $rest[1]] : [$last->home_team_id, $last->away_team_id];
            } else {
                $h = $last->winner_team_id;
                $a = collect($queue)->first(fn ($id) => $id !== $h && $id !== $last->loserTeamId()) ?? $last->loserTeamId();
            }

            $round = $event->rounds()->where('status', 'open')->reorder('number', 'desc')->first()
                ?? $event->rounds()->create(['number' => (int) $event->rounds()->max('number') + 1]);
            $game = $this->newGame($event, $round, $h, $a);
            $this->markInProgress($event);

            return $game;
        });
    }

    /** Times ordenados por quem jogou há mais tempo (ou nunca jogou). */
    public function waitingQueue(Event $event): array
    {
        $teams = $event->teams()->pluck('id')->all();
        $lastPlayed = [];
        foreach ($event->games()->get(['id', 'sequence', 'home_team_id', 'away_team_id']) as $g) {
            $lastPlayed[$g->home_team_id] = $g->sequence;
            $lastPlayed[$g->away_team_id] = $g->sequence;
        }
        usort($teams, fn ($a, $b) => ($lastPlayed[$a] ?? 0) <=> ($lastPlayed[$b] ?? 0) ?: $a <=> $b);

        return $teams;
    }

    public function start(Game $game): Game
    {
        if ($game->status === GameStatus::Finished) {
            throw new DomainRuleException('Este jogo já foi encerrado.');
        }
        if ($game->status === GameStatus::Scheduled) {
            $game->update(['status' => GameStatus::Live, 'started_at' => now()]);
        }

        return $game;
    }

    /** Registra um lance. Pontuação atualiza o placar atomicamente. */
    public function addPlay(Game $game, array $data, ?int $userId = null): GameEvent
    {
        return DB::transaction(function () use ($game, $data, $userId) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();
            if ($game->status === GameStatus::Finished) {
                throw new DomainRuleException('Jogo encerrado. Reabra-o para editar.');
            }
            if ($game->status === GameStatus::Scheduled) {
                $game->status = GameStatus::Live;
                $game->started_at = now();
            }
            $teamId = (int) $data['team_id'];
            if (! $game->involves($teamId)) {
                throw new DomainRuleException('Time não participa deste jogo.');
            }
            $type = $data['type'];
            $value = max(1, min(3, (int) ($data['value'] ?? 1)));
            $participantId = $data['participant_id'] ?? null;
            $assistId = $data['assist_participant_id'] ?? null;

            // autor de gol contra pertence ao time adversário; demais lances ao próprio time
            $authorTeam = $type === 'own_goal' ? $game->opponentOf($teamId) : $teamId;
            foreach (array_filter([$participantId, $assistId]) as $pid) {
                $this->assertMember($authorTeam, (int) $pid);
            }
            if ($assistId && $assistId == $participantId) {
                throw new DomainRuleException('O autor não pode dar assistência para si mesmo.');
            }

            if (in_array($type, ['score', 'own_goal'], true)) {
                $col = $teamId === $game->home_team_id ? 'home_score' : 'away_score';
                $game->{$col} += $value;
            }
            $game->save();

            return $game->plays()->create([
                'team_id' => $teamId,
                'participant_id' => $participantId,
                'assist_participant_id' => $type === 'score' ? $assistId : null,
                'type' => $type,
                'value' => $value,
                'minute' => $data['minute'] ?? ($game->started_at ? (int) $game->started_at->diffInMinutes(now()) : null),
                'note' => $data['note'] ?? null,
                'created_by' => $userId,
            ]);
        });
    }

    public function removePlay(GameEvent $play): void
    {
        DB::transaction(function () use ($play) {
            $game = Game::whereKey($play->game_id)->lockForUpdate()->firstOrFail();
            if ($game->status === GameStatus::Finished) {
                throw new DomainRuleException('Jogo encerrado. Reabra-o para editar.');
            }
            if (in_array($play->type, ['score', 'own_goal'], true)) {
                $col = $play->team_id === $game->home_team_id ? 'home_score' : 'away_score';
                $game->{$col} = max(0, $game->{$col} - $play->value);
                $game->save();
            }
            $play->delete();
        });
    }

    public function finish(Game $game): Game
    {
        return DB::transaction(function () use ($game) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();
            $result = $game->home_score <=> $game->away_score;
            $game->fill([
                'status' => GameStatus::Finished,
                'result' => match ($result) { 1 => 'home', -1 => 'away', default => 'draw' },
                'winner_team_id' => match ($result) { 1 => $game->home_team_id, -1 => $game->away_team_id, default => null },
                'started_at' => $game->started_at ?? now(),
                'finished_at' => now(),
            ])->save();

            $round = $game->round;
            if (! $round->games()->where('status', '!=', GameStatus::Finished->value)->exists()) {
                $round->update(['status' => 'closed']);
            }

            return $game;
        });
    }

    public function reopen(Game $game): Game
    {
        if ($game->event->status === EventStatus::Finished) {
            throw new DomainRuleException('O evento já foi finalizado.');
        }
        $game->update(['status' => GameStatus::Live, 'result' => null, 'winner_team_id' => null, 'finished_at' => null]);
        $game->round->update(['status' => 'open']);

        return $game;
    }

    public function deleteGame(Game $game): void
    {
        if ($game->status !== GameStatus::Scheduled || $game->plays()->exists()) {
            throw new DomainRuleException('Só é possível excluir jogos que ainda não começaram.');
        }
        $round = $game->round;
        $game->delete();
        if (! $round->games()->exists()) {
            $round->delete();
        }
    }

    /** Encerra o evento, finaliza jogos pendentes com o placar atual e gera o relatório. */
    public function finishEvent(Event $event): Event
    {
        if ($event->status === EventStatus::Finished) {
            return $event;
        }
        DB::transaction(function () use ($event) {
            foreach ($event->games()->where('status', GameStatus::Live->value)->get() as $g) {
                $this->finish($g);
            }
            $event->games()->where('status', GameStatus::Scheduled->value)->whereDoesntHave('plays')->delete();
            $event->rounds()->whereDoesntHave('games')->delete();
            $event->rounds()->update(['status' => 'closed']);
            $event->update(['status' => EventStatus::Finished, 'finished_at' => now()]);
        });

        $report = $this->reports->generate($event->fresh());
        foreach ($event->participants()->whereNotNull('user_id')->with('user')->get() as $p) {
            $p->user?->notify(new EventReportReady($event, $report));
        }

        return $event;
    }

    private function newGame(Event $event, Round $round, int $home, int $away): Game
    {
        return $event->games()->create([
            'round_id' => $round->id,
            'sequence' => (int) Game::where('event_id', $event->id)->max('sequence') + 1,
            'home_team_id' => $home,
            'away_team_id' => $away,
            'status' => GameStatus::Scheduled,
        ]);
    }

    private function assertPlayable(Event $event): void
    {
        if (in_array($event->status, [EventStatus::Finished, EventStatus::Cancelled], true)) {
            throw new DomainRuleException('O evento não está ativo.');
        }
        if (! $event->teams_locked) {
            throw new DomainRuleException('Feche os times antes de registrar jogos.');
        }
        if ($event->teams()->count() < 2) {
            throw new DomainRuleException('São necessários pelo menos 2 times.');
        }
    }

    private function assertMember(?int $teamId, int $participantId): void
    {
        $ok = $teamId && Team::whereKey($teamId)->whereHas('members', fn ($q) => $q->where('event_participants.id', $participantId))->exists();
        if (! $ok) {
            throw new DomainRuleException('Jogador não pertence ao time informado.');
        }
    }

    private function markInProgress(Event $event): void
    {
        if (in_array($event->status, [EventStatus::Open, EventStatus::Full], true)) {
            $event->update(['status' => EventStatus::InProgress]);
        }
    }
}
