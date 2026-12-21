<?php

namespace App\Services;

use App\Models\Event;
use App\Models\EventReport;
use Illuminate\Support\Str;

/**
 * Gera o relatório esportivo do evento: prêmios, rankings, melhores momentos e
 * curiosidades bem-humoradas. O payload é congelado em JSON para o link público.
 */
class EventReportService
{
    public function __construct(private MatchStatsService $stats) {}

    public function generate(Event $event): EventReport
    {
        $event->loadMissing(['sport', 'venue', 'organizer']);
        $s = $this->stats->eventStats($event);
        $players = array_values($s['players']);
        $teams = array_values($s['teams']);
        $games = $s['games']->where('status.value', 'finished');
        $label = $event->sport->score_label;
        $labelPl = $event->sport->score_label_plural;

        $top = fn (string $key, int $min = 1) => collect($players)->filter(fn ($p) => $p[$key] >= $min)->sortByDesc($key)->first();

        $topScorer = $top('scores');
        $mvp = collect($players)->filter(fn ($p) => $p['games'] > 0)->sortByDesc('performance')->first();
        $assistKing = $top('assists');
        $streakPlayer = $top('best_streak');
        $champion = $teams[0] ?? null;
        if ($champion && $champion['played'] === 0) {
            $champion = null;
        }
        $streakTeam = collect($teams)->sortByDesc('best_streak')->first();

        $payload = [
            'event' => [
                'title' => $event->title,
                'sport' => $event->sport->name,
                'emoji' => $event->sport->emoji,
                'venue' => $event->venue->name,
                'city' => $event->venue->city,
                'date' => $event->starts_at->translatedFormat('d \d\e F \d\e Y'),
                'organizer' => $event->organizer->name,
                'score_label' => $label,
                'score_label_plural' => $labelPl,
            ],
            'totals' => $s['totals'],
            'awards' => array_values(array_filter([
                $champion ? ['key' => 'champion', 'icon' => '🏆', 'title' => 'Time campeão', 'name' => $champion['name'], 'color' => $champion['color'],
                    'detail' => "{$champion['points']} pts · {$champion['wins']}V {$champion['draws']}E {$champion['losses']}D"] : null,
                $topScorer ? ['key' => 'top_scorer', 'icon' => '🎯', 'title' => 'Artilheiro do dia', 'name' => $topScorer['name'], 'color' => $topScorer['color'],
                    'detail' => "{$topScorer['scores']} ".($topScorer['scores'] === 1 ? $label : $labelPl)] : null,
                $mvp ? ['key' => 'mvp', 'icon' => '⭐', 'title' => 'Jogador destaque', 'name' => $mvp['name'], 'color' => $mvp['color'],
                    'detail' => "Índice de desempenho {$mvp['performance']}"] : null,
                $streakPlayer ? ['key' => 'streak', 'icon' => '🔥', 'title' => 'Maior sequência de vitórias', 'name' => $streakPlayer['name'], 'color' => $streakPlayer['color'],
                    'detail' => $streakPlayer['best_streak'] === 1 ? '1 vitória' : "{$streakPlayer['best_streak']} vitórias seguidas"] : null,
                $assistKing ? ['key' => 'assists', 'icon' => '🤝', 'title' => 'Rei das assistências', 'name' => $assistKing['name'], 'color' => $assistKing['color'],
                    'detail' => $assistKing['assists'] === 1 ? '1 assistência' : "{$assistKing['assists']} assistências"] : null,
            ])),
            'teams' => $teams,
            'players' => array_map(fn ($p) => array_intersect_key($p, array_flip([
                'name', 'short_name', 'team', 'color', 'games', 'wins', 'draws', 'losses', 'scores', 'assists',
                'own_goals', 'highlights', 'saves', 'best_streak', 'win_rate', 'performance',
            ])), $players),
            'rankings' => [
                'scorers' => collect($players)->where('scores', '>', 0)->sortByDesc('scores')->take(5)->map(fn ($p) => ['name' => $p['name'], 'value' => $p['scores'], 'color' => $p['color']])->values()->all(),
                'assists' => collect($players)->where('assists', '>', 0)->sortByDesc('assists')->take(5)->map(fn ($p) => ['name' => $p['name'], 'value' => $p['assists'], 'color' => $p['color']])->values()->all(),
                'wins' => collect($players)->where('wins', '>', 0)->sortByDesc('wins')->take(5)->map(fn ($p) => ['name' => $p['name'], 'value' => $p['wins'], 'color' => $p['color']])->values()->all(),
            ],
            'games' => $games->map(fn ($g) => [
                'sequence' => $g->sequence,
                'home' => $g->homeTeam->name, 'home_color' => $g->homeTeam->color, 'home_score' => $g->home_score,
                'away' => $g->awayTeam->name, 'away_color' => $g->awayTeam->color, 'away_score' => $g->away_score,
                'result' => $g->result,
            ])->values()->all(),
            'moments' => $this->moments($s, $label, $labelPl),
            'fun_facts' => $this->funFacts($players, $teams, $s, $label, $labelPl),
        ];

        return EventReport::updateOrCreate(
            ['event_id' => $event->id],
            ['payload' => $payload, 'generated_at' => now(), 'share_token' => $event->report?->share_token ?? Str::random(24)]
        );
    }

    private function moments(array $s, string $label, string $labelPl): array
    {
        $moments = [];
        $finished = $s['games']->where('status.value', 'finished');

        if ($big = $finished->sortByDesc(fn ($g) => abs($g->home_score - $g->away_score))->first()) {
            $diff = abs($big->home_score - $big->away_score);
            if ($diff >= 3) {
                $w = $big->result === 'home' ? $big->homeTeam : $big->awayTeam;
                $moments[] = ['icon' => '💥', 'title' => 'Maior goleada', 'text' => "{$w->name} atropelou no jogo {$big->sequence}: {$big->home_score} x {$big->away_score}."];
            }
        }
        if ($high = $finished->sortByDesc(fn ($g) => $g->home_score + $g->away_score)->first()) {
            $sum = $high->home_score + $high->away_score;
            if ($sum > 0) {
                $moments[] = ['icon' => '🎆', 'title' => 'Jogo mais movimentado', 'text' => "{$high->homeTeam->name} {$high->home_score} x {$high->away_score} {$high->awayTeam->name} — {$sum} {$labelPl} no total."];
            }
        }
        if ($tight = $finished->filter(fn ($g) => $g->result !== 'draw' && abs($g->home_score - $g->away_score) === 1)->sortByDesc(fn ($g) => $g->home_score + $g->away_score)->first()) {
            $moments[] = ['icon' => '😰', 'title' => 'Decidido no detalhe', 'text' => "Jogo {$tight->sequence} terminou {$tight->home_score} x {$tight->away_score}. Coração na boca!"];
        }
        foreach ($finished as $g) {
            foreach ($g->plays->where('type', 'highlight') as $h) {
                $name = collect($s['players'])->firstWhere('id', $h->participant_id)['name'] ?? 'Alguém';
                $moments[] = ['icon' => '🎬', 'title' => 'Lance de cinema', 'text' => $name.($h->note ? ": {$h->note}" : ' fez um lance para o replay.')];
            }
        }

        return array_slice($moments, 0, 8);
    }

    private function funFacts(array $players, array $teams, array $s, string $label, string $labelPl): array
    {
        $facts = [];
        $c = collect($players)->filter(fn ($p) => $p['games'] > 0);

        if ($p = $c->filter(fn ($p) => $p['games'] >= 3 && $p['scores'] === 0)->sortByDesc('games')->first()) {
            $facts[] = ['icon' => '🥿', 'title' => 'Pé de chinelo', 'text' => "{$p['name']} jogou {$p['games']} partidas e não marcou nenhum {$label}. A rede agradece a gentileza."];
        }
        if ($p = $c->where('own_goals', '>', 0)->sortByDesc('own_goals')->first()) {
            $facts[] = ['icon' => '🙃', 'title' => 'Agente duplo', 'text' => "{$p['name']} marcou {$p['own_goals']} contra. Joga pelos dois lados, versatilidade é tudo."];
        }
        if ($p = $c->where('assists', '>=', 2)->sortByDesc('assists')->first()) {
            $facts[] = ['icon' => '🍽️', 'title' => 'Garçom oficial', 'text' => "{$p['name']} serviu {$p['assists']} assistências. Pedido entregue na hora, sem taxa."];
        }
        if ($p = $c->filter(fn ($p) => $p['losses'] >= 2 && $p['wins'] === 0)->sortByDesc('losses')->first()) {
            $facts[] = ['icon' => '☂️', 'title' => 'Nuvem carregada', 'text' => "{$p['name']} perdeu as {$p['losses']} que jogou. Semana que vem a sorte muda (talvez)."];
        }
        if ($p = $c->where('saves', '>=', 2)->sortByDesc('saves')->first()) {
            $facts[] = ['icon' => '🧱', 'title' => 'Muralha', 'text' => "{$p['name']} fez {$p['saves']} defesas. Passar por ali exigia visto."];
        }
        if ($p = $c->where('scores', '>=', 3)->sortByDesc('scores')->first()) {
            $perGame = round($p['scores'] / max(1, $p['games']), 1);
            $facts[] = ['icon' => '🍔', 'title' => 'Fominha', 'text' => "{$p['name']} fez {$p['scores']} {$labelPl} — média de {$perGame} por jogo. Passar a bola é opcional, né?"];
        }
        $first = collect($players)->filter(fn ($p) => $p['arrival_order'] === 1)->first();
        if ($first) {
            $facts[] = ['icon' => '⏰', 'title' => 'Despertador humano', 'text' => "{$first['name']} chegou primeiro. Provavelmente já estava lá montando a rede."];
        }
        if (($s['totals']['draws'] ?? 0) >= 2) {
            $facts[] = ['icon' => '🤝', 'title' => 'Paz mundial', 'text' => "{$s['totals']['draws']} empates no dia. Ninguém quis sair magoado."];
        }
        if ($t = collect($teams)->filter(fn ($t) => $t['played'] >= 2 && $t['wins'] === 0)->first()) {
            $facts[] = ['icon' => '🐢', 'title' => 'Time em construção', 'text' => "{$t['name']} não venceu, mas deu muito trabalho para a estatística."];
        }
        if (! $facts) {
            $facts[] = ['icon' => '😄', 'title' => 'Dia equilibrado', 'text' => 'Nenhuma curiosidade bizarra hoje. Está todo mundo jogando sério demais!'];
        }

        return $facts;
    }
}
