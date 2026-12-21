<?php

namespace App\Services;

use App\Enums\GameStatus;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Estatísticas individuais e coletivas (por evento e de carreira). */
class MatchStatsService
{
    /**
     * @return array{teams: array, players: array, games: \Illuminate\Support\Collection, totals: array}
     */
    public function eventStats(Event $event): array
    {
        $event->loadMissing(['teams.members.user', 'sport']);
        $games = $event->games()->with(['plays', 'homeTeam', 'awayTeam'])->get();
        $finished = $games->where('status', GameStatus::Finished);
        // escalação de cada jogo [game_id => [participant_id => team_id]]; jogos antigos sem escalação usam o time atual
        $lineups = [];
        foreach (DB::table('game_lineups')->whereIn('game_id', $finished->pluck('id'))->get() as $row) {
            $lineups[$row->game_id][$row->participant_id] = $row->team_id;
        }

        // ---- Times ---------------------------------------------------------
        $teams = [];
        foreach ($event->teams as $t) {
            $teams[$t->id] = ['id' => $t->id, 'name' => $t->name, 'color' => $t->color, 'played' => 0, 'wins' => 0,
                'draws' => 0, 'losses' => 0, 'gf' => 0, 'ga' => 0, 'gd' => 0, 'points' => 0, 'best_streak' => 0,
                'streak' => 0, 'members' => $t->members->map(fn ($m) => $m->short_name)->all()];
        }
        foreach ($finished as $g) {
            foreach ([[$g->home_team_id, $g->home_score, $g->away_score], [$g->away_team_id, $g->away_score, $g->home_score]] as [$tid, $for, $against]) {
                if (! isset($teams[$tid])) {
                    continue;
                }
                $t = &$teams[$tid];
                $t['played']++;
                $t['gf'] += $for;
                $t['ga'] += $against;
                if ($for > $against) {
                    $t['wins']++;
                    $t['points'] += 3;
                    $t['streak']++;
                    $t['best_streak'] = max($t['best_streak'], $t['streak']);
                } elseif ($for === $against) {
                    $t['draws']++;
                    $t['points'] += 1;
                    $t['streak'] = 0;
                } else {
                    $t['losses']++;
                    $t['streak'] = 0;
                }
                $t['gd'] = $t['gf'] - $t['ga'];
                unset($t);
            }
        }
        uasort($teams, fn ($a, $b) => [$b['points'], $b['wins'], $b['gd'], $b['gf']] <=> [$a['points'], $a['wins'], $a['gd'], $a['gf']]);

        // ---- Jogadores ------------------------------------------------------
        $players = [];
        foreach ($event->teams as $t) {
            foreach ($t->members as $m) {
                $players[$m->id] = ['id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->display_name,
                    'short_name' => $m->short_name, 'team_id' => $t->id, 'team' => $t->name, 'color' => $t->color,
                    'arrival_order' => $m->arrival_order, 'games' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0,
                    'scores' => 0, 'score_events' => 0, 'assists' => 0, 'own_goals' => 0, 'highlights' => 0,
                    'saves' => 0, 'cards' => 0, 'best_streak' => 0, 'streak' => 0, 'games_without_score' => 0];
            }
        }
        // quem jogou mas saiu dos times (foi embora / substituído sem time) continua nos números
        $lastTeam = [];
        foreach ($finished->sortBy('sequence') as $g) {
            foreach ($lineups[$g->id] ?? [] as $pid => $tid) {
                $lastTeam[$pid] = $tid;
            }
        }
        $missing = array_diff(array_keys($lastTeam), array_keys($players));
        if ($missing) {
            foreach (EventParticipant::with('user')->whereIn('id', $missing)->get() as $m) {
                $t = $event->teams->firstWhere('id', $lastTeam[$m->id]);
                $players[$m->id] = ['id' => $m->id, 'user_id' => $m->user_id, 'name' => $m->display_name,
                    'short_name' => $m->short_name, 'team_id' => $t?->id, 'team' => $t?->name ?? '—', 'color' => $t?->color ?? '#94A3B8',
                    'arrival_order' => $m->arrival_order, 'games' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0,
                    'scores' => 0, 'score_events' => 0, 'assists' => 0, 'own_goals' => 0, 'highlights' => 0,
                    'saves' => 0, 'cards' => 0, 'best_streak' => 0, 'streak' => 0, 'games_without_score' => 0];
            }
        }
        foreach ($finished as $g) {
            $scoredInGame = [];
            foreach ($g->plays as $pl) {
                if ($pl->participant_id && isset($players[$pl->participant_id])) {
                    $p = &$players[$pl->participant_id];
                    match ($pl->type) {
                        'score' => [$p['scores'] += $pl->value, $p['score_events']++],
                        'own_goal' => $p['own_goals']++,
                        'highlight' => $p['highlights']++,
                        'save' => $p['saves']++,
                        'card' => $p['cards']++,
                        default => null,
                    };
                    if ($pl->type === 'score') {
                        $scoredInGame[$pl->participant_id] = true;
                    }
                    unset($p);
                }
                if ($pl->type === 'score' && $pl->assist_participant_id && isset($players[$pl->assist_participant_id])) {
                    $players[$pl->assist_participant_id]['assists']++;
                }
            }
            foreach ($players as $pid => &$p) {
                $tid = isset($lineups[$g->id]) ? (int) ($lineups[$g->id][$pid] ?? 0) : $p['team_id'];
                if (! $tid || ! $g->involves($tid)) {
                    continue;
                }
                $p['games']++;
                if (! isset($scoredInGame[$pid])) {
                    $p['games_without_score']++;
                }
                if ($g->result === 'draw') {
                    $p['draws']++;
                    $p['streak'] = 0;
                } elseif ($g->winner_team_id === $tid) {
                    $p['wins']++;
                    $p['streak']++;
                    $p['best_streak'] = max($p['best_streak'], $p['streak']);
                } else {
                    $p['losses']++;
                    $p['streak'] = 0;
                }
            }
            unset($p);
        }
        foreach ($players as &$p) {
            $p['win_rate'] = $p['games'] ? round(($p['wins'] * 3 + $p['draws']) / ($p['games'] * 3) * 100) : 0;
            // Índice de desempenho: pontuação, assistências, vitórias, destaques e defesas pesam; gol contra/cartão penalizam.
            $p['performance'] = round($p['scores'] * 3 + $p['assists'] * 2 + $p['wins'] * 1.5 + $p['draws'] * 0.5
                + $p['highlights'] * 2 + $p['saves'] * 1.5 - $p['own_goals'] * 2 - $p['cards'], 1);
        }
        unset($p);
        uasort($players, fn ($a, $b) => [$b['performance'], $b['scores'], $b['wins']] <=> [$a['performance'], $a['scores'], $a['wins']]);

        $totalScore = $finished->sum(fn ($g) => $g->home_score + $g->away_score);

        return [
            'teams' => $teams,
            'players' => $players,
            'games' => $games,
            'totals' => [
                'games' => $finished->count(),
                'scores' => $totalScore,
                'avg_scores' => $finished->count() ? round($totalScore / $finished->count(), 1) : 0,
                'draws' => $finished->where('result', 'draw')->count(),
                'players' => count($players),
            ],
        ];
    }

    /** Estatísticas de carreira do usuário em todos os eventos. Cache curto. */
    public function careerStats(User $user): array
    {
        return Cache::remember("career-stats.{$user->id}", 120, function () use ($user) {
            $participantIds = EventParticipant::where('user_id', $user->id)->pluck('id');
            $teamIds = DB::table('team_members')->whereIn('participant_id', $participantIds)->pluck('team_id');

            // jogos com escalação registrada: conta pelo time em que o jogador estava naquele jogo
            $lined = DB::table('games')->join('game_lineups', 'game_lineups.game_id', '=', 'games.id')
                ->where('games.status', GameStatus::Finished->value)
                ->whereIn('game_lineups.participant_id', $participantIds)
                ->get(['games.result', 'games.winner_team_id', 'game_lineups.team_id']);

            // jogos antigos, sem escalação: conta pelo time atual
            $legacy = DB::table('games')->where('status', GameStatus::Finished->value)
                ->whereNotExists(fn ($q) => $q->from('game_lineups')->whereColumn('game_lineups.game_id', 'games.id'))
                ->where(fn ($q) => $q->whereIn('home_team_id', $teamIds)->orWhereIn('away_team_id', $teamIds));

            $total = $lined->count() + (clone $legacy)->count();
            $wins = $lined->filter(fn ($g) => $g->winner_team_id && (int) $g->winner_team_id === (int) $g->team_id)->count() + (clone $legacy)->whereIn('winner_team_id', $teamIds)->count();
            $draws = $lined->where('result', 'draw')->count() + (clone $legacy)->where('result', 'draw')->count();

            $plays = DB::table('game_events')->join('games', 'games.id', '=', 'game_events.game_id')
                ->where('games.status', GameStatus::Finished->value);
            $scores = (int) (clone $plays)->where('type', 'score')->whereIn('participant_id', $participantIds)->sum('value');
            $assists = (clone $plays)->where('type', 'score')->whereIn('assist_participant_id', $participantIds)->count();
            $highlights = (clone $plays)->where('type', 'highlight')->whereIn('participant_id', $participantIds)->count();

            $events = EventParticipant::where('user_id', $user->id)->whereIn('status', ['approved', 'confirmed'])
                ->whereHas('event', fn ($q) => $q->where('status', 'finished'))->count();

            return [
                'events' => $events,
                'games' => $total,
                'wins' => $wins,
                'draws' => $draws,
                'losses' => max(0, $total - $wins - $draws),
                'scores' => $scores,
                'assists' => $assists,
                'highlights' => $highlights,
                'win_rate' => $total ? (int) round(($wins * 3 + $draws) / ($total * 3) * 100) : 0,
                'scores_per_game' => $total ? round($scores / $total, 2) : 0,
            ];
        });
    }
}
