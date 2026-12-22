<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Enums\GameStatus;
use App\Enums\TeamMode;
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
        if (! $locked) {
            // com os times abertos, quem estava na fila vai para "Sem time" (arrastar)
            $event->participants()->whereNotNull('queued_at')->update(['queued_at' => null]);
        }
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
            if (count($queue) < 2) {
                throw new DomainRuleException('São necessários pelo menos 2 times com jogadores.');
            }

            if (! $last) {
                [$h, $a] = [$queue[0], $queue[1]];
            } elseif ($last->result === 'draw' && ! $last->drawStays()) {
                // saem os dois; quem ganhou o par ou ímpar volta primeiro (já vem antes na fila)
                $rest = array_values(array_diff($queue, [$last->home_team_id, $last->away_team_id]));
                $pair = $last->draw_winner_team_id && (int) $last->draw_winner_team_id === (int) $last->away_team_id
                    ? [$last->away_team_id, $last->home_team_id] : [$last->home_team_id, $last->away_team_id];
                [$h, $a] = count($rest) >= 2 ? [$rest[0], $rest[1]] : $pair;
            } else {
                $h = $last->stayingTeamId();
                $out = $h === (int) $last->home_team_id ? $last->away_team_id : $last->home_team_id;
                $a = collect($queue)->first(fn ($id) => $id !== $h && $id !== $out) ?? $out;
                if (! in_array($a, $queue, true)) {
                    $a = collect($queue)->first(fn ($id) => $id !== $h);
                }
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
        // times esvaziados pelo rodízio da pelada não entram na fila
        // times criados depois do fechamento (atrasados) entram depois do jogo em que nasceram
        $after = $event->teams()->whereHas('members')->pluck('queued_after', 'id')->all();
        $teams = array_keys($after);
        $lastPlayed = [];
        foreach ($event->games()->get(['id', 'sequence', 'home_team_id', 'away_team_id', 'draw_winner_team_id']) as $g) {
            $lastPlayed[$g->home_team_id] = $g->sequence;
            $lastPlayed[$g->away_team_id] = $g->sequence;
            if ($g->draw_winner_team_id) {
                // empate: quem ganhou o par ou ímpar fica à frente de quem saiu junto
                $lastPlayed[$g->draw_winner_team_id] = $g->sequence - 0.25;
            }
        }
        $key = fn ($id) => $lastPlayed[$id] ?? (isset($after[$id]) ? $after[$id] + 0.5 : 0);
        usort($teams, fn ($a, $b) => $key($a) <=> $key($b) ?: $a <=> $b);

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

    /**
     * Cronômetro do jogo em andamento: pausar, retomar e ajustar a duração (±1 min).
     * Em jogo sem duração definida, `add` cria uma a partir do tempo já jogado.
     */
    public function timer(Game $game, string $action): Game
    {
        return DB::transaction(function () use ($game, $action) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();
            if ($game->status !== GameStatus::Live) {
                throw new DomainRuleException('O cronômetro só funciona com o jogo em andamento.');
            }
            match ($action) {
                'pause' => $game->paused_at ??= now(),
                'resume' => $this->closePause($game),
                'add' => $game->duration_seconds = ($game->duration_seconds ?? intdiv($game->elapsedSeconds(), 60) * 60) + 60,
                'sub' => $game->duration_seconds = max(60, ($game->duration_seconds ?? 120) - 60),
                default => throw new DomainRuleException('Ação inválida.'),
            };
            $game->save();

            return $game;
        });
    }

    /**
     * Substituição no jogo atual (agendado ou em andamento).
     *  - Quem entra: participante de outro time / sem time, ou avulso novo (`$guestName`).
     *  - `$leaves`: quem saiu foi embora (sai dos times e do rodízio, `left_at`);
     *    senão troca de time com quem entrou (ou fica sem time).
     *  - Jogo agendado: troca a escalação. Em andamento: os dois contam no jogo e
     *    fica registrado um lance `sub` no histórico.
     *
     * @return array{0: EventParticipant, 1: EventParticipant} [quem entrou, quem saiu]
     */
    public function substitute(Game $game, int $outId, ?int $inId, ?string $guestName, bool $leaves, ?int $userId = null): array
    {
        return DB::transaction(function () use ($game, $outId, $inId, $guestName, $leaves, $userId) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();
            if (! in_array($game->status, [GameStatus::Scheduled, GameStatus::Live], true)) {
                throw new DomainRuleException('Só é possível substituir em jogo agendado ou em andamento.');
            }
            if (! DB::table('game_lineups')->where('game_id', $game->id)->exists()) {
                $this->snapshotLineup($game); // jogo criado antes de existir escalação
            }
            $active = fn () => DB::table('game_lineups')->where('game_id', $game->id)->whereNull('subbed_out_at');

            $outRow = $active()->where('participant_id', $outId)->first();
            if (! $outRow) {
                throw new DomainRuleException('Quem sai não está jogando este jogo.');
            }
            $out = EventParticipant::where('event_id', $game->event_id)->findOrFail($outId);
            $teamOut = (int) $outRow->team_id;

            if ($inId) {
                $in = EventParticipant::where('event_id', $game->event_id)->findOrFail($inId);
                if ($in->left_at || ! in_array($in->status->value, \App\Enums\ParticipantStatus::occupying(), true)) {
                    throw new DomainRuleException("{$in->short_name} não está disponível.");
                }
                if ($active()->where('participant_id', $in->id)->exists()) {
                    throw new DomainRuleException("{$in->short_name} já está neste jogo.");
                }
            } elseif ($guestName && mb_strlen(trim($guestName)) >= 2) {
                $in = $game->event->participants()->create([
                    'guest_name' => mb_substr(trim($guestName), 0, 80),
                    'status' => \App\Enums\ParticipantStatus::Confirmed,
                    'confirmed_at' => now(),
                ]);
            } else {
                throw new DomainRuleException('Escolha quem entra.');
            }

            // times do evento
            $teamIds = $game->event->teams()->pluck('id');
            $inFrom = DB::table('team_members')->where('participant_id', $in->id)->whereIn('team_id', $teamIds)->value('team_id');
            DB::table('team_members')->where('participant_id', $in->id)->whereIn('team_id', $teamIds)->delete();
            DB::table('team_members')->where('participant_id', $out->id)->whereIn('team_id', $teamIds)->delete();
            DB::table('team_members')->insert(['team_id' => $teamOut, 'participant_id' => $in->id, 'created_at' => now(), 'updated_at' => now()]);
            $in->update(['queued_at' => null]);
            if ($leaves) {
                $out->update(['left_at' => now()]);
            } elseif ($inFrom) {
                DB::table('team_members')->insert(['team_id' => $inFrom, 'participant_id' => $out->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            // escalação deste jogo
            if ($game->status === GameStatus::Scheduled) {
                DB::table('game_lineups')->where('game_id', $game->id)->whereIn('participant_id', [$out->id, $in->id])->delete();
                DB::table('game_lineups')->insert(['game_id' => $game->id, 'team_id' => $teamOut, 'participant_id' => $in->id]);
                if (! $leaves && $inFrom && $game->involves((int) $inFrom)) {
                    DB::table('game_lineups')->insert(['game_id' => $game->id, 'team_id' => $inFrom, 'participant_id' => $out->id]);
                }
            } else {
                DB::table('game_lineups')->where('game_id', $game->id)->where('participant_id', $out->id)->update(['subbed_out_at' => now()]);
                // quem entra pode ter jogado antes neste jogo por outro time: reaproveita a linha
                DB::table('game_lineups')->updateOrInsert(
                    ['game_id' => $game->id, 'participant_id' => $in->id],
                    ['team_id' => $teamOut, 'subbed_in_at' => now(), 'subbed_out_at' => null],
                );
                $game->plays()->create([
                    'team_id' => $teamOut,
                    'participant_id' => $in->id,
                    'assist_participant_id' => $out->id,
                    'type' => GameEvent::SUB,
                    'value' => 1,
                    'minute' => intdiv($game->elapsedSeconds(), 60),
                    'second' => $game->elapsedSeconds(),
                    'note' => $leaves ? 'foi embora' : null,
                    'created_by' => $userId,
                ]);
            }

            return [$in, $out];
        });
    }

    /** Soma a pausa em andamento ao total pausado. */
    private function closePause(Game $game): void
    {
        if ($game->paused_at) {
            $game->paused_seconds += max(0, (int) $game->paused_at->diffInSeconds(now(), false));
            $game->paused_at = null;
        }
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
                'minute' => $data['minute'] ?? ($game->started_at ? intdiv($game->elapsedSeconds(), 60) : null),
                'second' => isset($data['minute']) ? (int) $data['minute'] * 60 : ($game->started_at ? $game->elapsedSeconds() : null),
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

    /**
     * Encerra o jogo. Em empate, `$drawWinner` (ou `$randomDraw`) registra quem ganhou o par
     * ou ímpar: na regra "stays" ele fica em campo; na "both_leave" volta primeiro na fila.
     * O jogo continua contando como empate nas estatísticas.
     */
    public function finish(Game $game, ?int $drawWinner = null, bool $randomDraw = false, bool $requireTiebreak = true): Game
    {
        return DB::transaction(function () use ($game, $drawWinner, $randomDraw, $requireTiebreak) {
            $game = Game::whereKey($game->id)->lockForUpdate()->firstOrFail();
            $this->closePause($game);
            $result = $game->home_score <=> $game->away_score;
            $teams = [(int) $game->home_team_id, (int) $game->away_team_id];
            if ($result === 0 && $game->status !== GameStatus::Finished) {
                if ($randomDraw) {
                    $drawWinner = $teams[random_int(0, 1)];
                }
                if ($drawWinner !== null && ! in_array($drawWinner, $teams, true)) {
                    throw new DomainRuleException('Escolha um dos dois times do jogo.');
                }
                if ($drawWinner === null && $requireTiebreak && $game->event->draw_rule === 'stays') {
                    throw new DomainRuleException('Empate! Diga quem ganhou o par ou ímpar.');
                }
                $game->draw_winner_team_id = $drawWinner;
            }
            $game->fill([
                'status' => GameStatus::Finished,
                'result' => match ($result) { 1 => 'home', -1 => 'away', default => 'draw' },
                'winner_team_id' => match ($result) { 1 => $game->home_team_id, -1 => $game->away_team_id, default => null },
                'started_at' => $game->started_at ?? now(),
                'finished_at' => now(),
            ])->save();

            if ($game->event->team_mode === TeamMode::Pelada && $game->rotation === null) {
                $game->update(['rotation' => $this->rotatePelada($game)]);
            }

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
        DB::transaction(function () use ($game) {
            if ($game->rotation) {
                if ($game->event->games()->where('sequence', '>', $game->sequence)->exists()) {
                    throw new DomainRuleException('Os times já mudaram depois deste jogo. Só é possível reabrir o último jogo.');
                }
                foreach (array_reverse($game->rotation) as $m) {
                    if (isset($m['created_team'])) {
                        Team::whereKey($m['created_team'])->whereDoesntHave('members')->delete();
                    } elseif ($m['from'] === null) {
                        // atrasado volta para a fila de espera
                        DB::table('team_members')->where('participant_id', $m['participant_id'])->where('team_id', $m['to'])->delete();
                        EventParticipant::whereKey($m['participant_id'])->update(['queued_at' => $m['queued_at'] ?? now()]);
                    } else {
                        $this->moveMember($m['participant_id'], $m['to'], $m['from']);
                    }
                }
            }
            $game->update(['status' => GameStatus::Live, 'result' => null, 'winner_team_id' => null, 'draw_winner_team_id' => null, 'finished_at' => null, 'rotation' => null, 'paused_at' => null]);
            $game->round->update(['status' => 'open']);
        });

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
                $this->finish($g, requireTiebreak: false);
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
        $game = $event->games()->create([
            'round_id' => $round->id,
            'sequence' => (int) Game::where('event_id', $event->id)->max('sequence') + 1,
            'home_team_id' => $home,
            'away_team_id' => $away,
            'status' => GameStatus::Scheduled,
            'duration_seconds' => $event->game_minutes ? $event->game_minutes * 60 : null,
        ]);
        $this->snapshotLineup($game);

        return $game;
    }

    /** Guarda quem está em cada time no momento do jogo (o elenco muda no modo pelada). */
    private function snapshotLineup(Game $game): void
    {
        $rows = DB::table('team_members')->whereIn('team_id', [$game->home_team_id, $game->away_team_id])
            ->get(['team_id', 'participant_id'])
            ->map(fn ($r) => ['game_id' => $game->id, 'team_id' => $r->team_id, 'participant_id' => $r->participant_id])
            ->all();
        DB::table('game_lineups')->where('game_id', $game->id)->delete();
        DB::table('game_lineups')->insert($rows);
    }

    /**
     * Pelada: os primeiros (por ordem de chegada) do time que perdeu completam os times
     * incompletos que estão esperando, começando pelo próximo da fila. Em empate, os dois
     * times saem e os jogadores deles são considerados juntos, por ordem de chegada. Atrasados
     * na fila de espera (queued_at) vêm depois de quem perdeu.
     *
     * @return array<int, array{participant_id: int, from: int, to: int}> trocas aplicadas
     */
    private function rotatePelada(Game $game): array
    {
        $event = $game->event;
        $size = max(1, (int) $event->players_per_team);
        $plan = $this->planPeladaFill($game, $game->rotationResult());
        $leaving = $plan['leaving'];
        $pool = $plan['rest'];

        $moves = [];
        foreach ($plan['fills'] as $fill) {
            foreach ($fill['players'] as $p) {
                $moves[] = $this->pullFromPool($p, $fill['team_id']);
            }
        }

        // atrasados que sobraram vão para o fim da lista: completam quem perdeu (que agora é o
        // último da fila) e, se ainda sobrar um time inteiro, abrem um time novo no fim da fila
        $left = array_values(array_filter($pool, fn ($p) => $p->team_id === null));
        foreach ($leaving as $teamId) {
            $count = DB::table('team_members')->where('team_id', $teamId)->count();
            $need = $count ? $size - $count : 0;
            while ($need-- > 0 && $left) {
                $moves[] = $this->pullFromPool(array_shift($left), $teamId);
            }
        }
        while (count($left) >= $size) {
            $team = $this->createLateTeam($event, (int) $game->sequence);
            $moves[] = ['created_team' => $team->id];
            foreach (array_splice($left, 0, $size) as $p) {
                $moves[] = $this->pullFromPool($p, $team->id);
            }
        }

        return $moves;
    }

    /**
     * Plano (sem gravar nada) de como os times incompletos da fila serão completados ao fim
     * de $game com o resultado $result ('home' | 'away' | 'draw'). Usado pelo rodízio real e
     * pela prévia do telão, para os dois nunca divergirem.
     *
     * @return array{leaving: int[], fills: array<int, array{team_id: int, need: int, players: object[]}>, rest: object[]}
     */
    public function planPeladaFill(Game $game, string $result): array
    {
        $event = $game->event;
        $size = max(1, (int) $event->players_per_team);
        $leaving = match ($result) {
            'home' => [$game->away_team_id],
            'away' => [$game->home_team_id],
            default => [$game->home_team_id, $game->away_team_id],
        };

        $pool = DB::table('team_members')
            ->join('event_participants', 'event_participants.id', '=', 'team_members.participant_id')
            ->whereIn('team_members.team_id', $leaving)
            ->orderByRaw('event_participants.arrival_order is null, event_participants.arrival_order')
            ->orderBy('event_participants.id')
            ->get(['team_members.participant_id', 'team_members.team_id'])
            ->all();

        // depois do time que perdeu, os atrasados que estão na fila de espera (sem time)
        $queued = $event->participants()->whereNotNull('queued_at')->whereNull('left_at')
            ->orderBy('queued_at')->orderByRaw('arrival_order is null, arrival_order')->orderBy('id')
            ->get(['id', 'queued_at'])
            ->map(fn ($q) => (object) ['participant_id' => $q->id, 'team_id' => null, 'queued_at' => $q->queued_at->toDateTimeString()])
            ->all();
        $pool = array_merge($pool, $queued);

        $fills = [];
        $waiting = array_diff($this->waitingQueue($event), [$game->home_team_id, $game->away_team_id]);
        foreach ($waiting as $teamId) {
            $need = $size - DB::table('team_members')->where('team_id', $teamId)->count();
            if ($need > 0) {
                $fills[] = ['team_id' => (int) $teamId, 'need' => $need, 'players' => array_splice($pool, 0, $need)];
            }
        }

        return ['leaving' => $leaving, 'fills' => $fills, 'rest' => $pool];
    }

    /**
     * Prévia para o telão/painel: fila de espera (sem os times em campo) e, na pelada, como
     * os times incompletos serão completados conforme o resultado do jogo atual.
     */
    public function upNext(Event $event, ?Game $current): array
    {
        if (! $event->teams_locked) {
            return ['queue' => [], 'fill' => []];
        }
        $size = max(1, (int) $event->players_per_team);
        $teams = $event->teams()->withCount('members')->with('members.user:id,name')->get()->keyBy('id');
        $inField = $current ? [$current->home_team_id, $current->away_team_id] : [];
        $queue = collect($this->waitingQueue($event))->reject(fn ($id) => in_array($id, $inField, true))
            ->map(fn ($id) => [
                'id' => $id, 'name' => $teams[$id]->name, 'color' => $teams[$id]->color,
                'count' => $teams[$id]->members_count, 'size' => $size,
                'incomplete' => $teams[$id]->members_count < $size,
                'players' => $teams[$id]->members->map(fn ($m) => $m->short_name)->values()->all(),
            ])->values()->all();

        $fill = [];
        if ($current && $event->team_mode === TeamMode::Pelada && collect($queue)->contains('incomplete', true)) {
            $names = $event->participants()->with('user:id,name')->get()->keyBy('id');
            $results = ['home' => $current->away_team_id, 'away' => $current->home_team_id];
            if ($event->draw_rule !== 'stays') {
                $results['draw'] = null; // na regra "fica", empate = quem perder o par ou ímpar sai (igual às linhas acima)
            }
            foreach ($results as $result => $loser) {
                foreach ($this->planPeladaFill($current, $result)['fills'] as $f) {
                    $fill[] = [
                        'result' => $result,
                        'loser' => $loser ? $teams[$loser]->name : null,
                        'team' => $teams[$f['team_id']]->name, 'color' => $teams[$f['team_id']]->color,
                        'need' => $f['need'],
                        'players' => array_map(fn ($p) => $names[$p->participant_id]->short_name ?? '?', $f['players']),
                    ];
                }
            }
        }

        return ['queue' => $queue, 'fill' => $fill, 'draw_rule' => $event->draw_rule ?? 'both_leave'];
    }

    /** @return array{participant_id: int, from: ?int, to: int, queued_at?: string} */
    private function pullFromPool(object $p, int $teamId): array
    {
        if ($p->team_id === null) {
            DB::table('team_members')->insert(['team_id' => $teamId, 'participant_id' => $p->participant_id, 'created_at' => now(), 'updated_at' => now()]);
            EventParticipant::whereKey($p->participant_id)->update(['queued_at' => null]);

            return ['participant_id' => $p->participant_id, 'from' => null, 'to' => $teamId, 'queued_at' => $p->queued_at];
        }
        $this->moveMember($p->participant_id, $p->team_id, $teamId);

        return ['participant_id' => $p->participant_id, 'from' => $p->team_id, 'to' => $teamId];
    }

    /** Time aberto depois do fechamento; entra na fila depois do jogo $afterSequence. */
    private function createLateTeam(Event $event, int $afterSequence): Team
    {
        $i = (int) $event->teams()->max('position') + 1;
        $used = $event->teams()->pluck('color')->map(fn ($c) => strtoupper($c))->all();
        $free = collect(TeamBuilderService::PALETTE)->first(fn ($c) => ! in_array(strtoupper($c[1]), $used, true));
        [$name, $color] = $free ? ["Time {$free[0]}", $free[1]] : ['Time '.($i + 1), '#6B7280'];

        return $event->teams()->create(['name' => $name, 'color' => $color, 'position' => min($i, 255), 'queued_after' => $afterSequence]);
    }

    /**
     * Encaixa um atrasado com os times fechados.
     *  - queue:     fica sem time, no fim da fila de espera; o rodízio da pelada o põe no próximo
     *               time incompleto (depois dos jogadores do time que perdeu).
     *  - last_team: entra agora no último time da fila; se ele estiver cheio, abre um time novo.
     *
     * @return array{0: string, 1: ?Team, 2: bool} [modo, time, time novo?]
     */
    public function placeLate(Event $event, EventParticipant $p, string $mode): array
    {
        return DB::transaction(function () use ($event, $p, $mode) {
            $event = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            $p->refresh();
            if (! $event->teams_locked) {
                throw new DomainRuleException('Com os times abertos, arraste o jogador para um time.');
            }
            if ($p->event_id !== $event->id || ! in_array($p->status->value, \App\Enums\ParticipantStatus::occupying(), true)) {
                throw new DomainRuleException('Apenas participantes aprovados podem entrar.');
            }
            if ($p->left_at) {
                throw new DomainRuleException("{$p->short_name} já foi embora.");
            }
            if (DB::table('team_members')->where('participant_id', $p->id)->whereIn('team_id', $event->teams()->pluck('id'))->exists()) {
                throw new DomainRuleException("{$p->short_name} já está em um time.");
            }
            if (! $p->checked_in_at) {
                app(ParticipationService::class)->checkIn($p);
                $p->refresh();
            }

            if ($mode === 'queue') {
                if ($event->team_mode !== TeamMode::Pelada) {
                    throw new DomainRuleException('A fila de espera só funciona no modo pelada. Use "último time".');
                }
                $p->update(['queued_at' => now()]);

                return ['queue', null, false];
            }

            [$target, $full] = $this->lastTeamTarget($event);
            $created = false;
            if (! $target || $full) {
                $target = $this->createLateTeam($event, (int) $event->games()->max('sequence'));
                $created = true;
            }
            $p->update(['queued_at' => null]);
            $target->members()->attach($p->id);

            return ['last_team', $target, $created];
        });
    }

    /**
     * Último time da fila (o que vai jogar por último), sem contar quem está em campo.
     *
     * @return array{0: ?Team, 1: bool} [time, está cheio?]
     */
    public function lastTeamTarget(Event $event): array
    {
        $active = $event->games()->whereIn('status', [GameStatus::Scheduled->value, GameStatus::Live->value])->reorder('sequence', 'desc')->first();
        $exclude = $active ? [$active->home_team_id, $active->away_team_id] : [];
        if (! $active) {
            $last = $event->games()->where('status', GameStatus::Finished->value)->reorder('sequence', 'desc')->first();
            if ($last?->winner_team_id) {
                $exclude[] = $last->winner_team_id; // quem ganha fica em campo
            }
        }
        $queue = array_values(array_diff($this->waitingQueue($event), $exclude));
        $id = end($queue) ?: null;
        if (! $id) {
            return [null, true];
        }
        $team = Team::find($id);

        return [$team, DB::table('team_members')->where('team_id', $id)->count() >= max(1, (int) $event->players_per_team)];
    }

    private function moveMember(int $participantId, int $from, int $to): void
    {
        DB::table('team_members')->where('participant_id', $participantId)->where('team_id', $from)
            ->update(['team_id' => $to, 'updated_at' => now()]);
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
