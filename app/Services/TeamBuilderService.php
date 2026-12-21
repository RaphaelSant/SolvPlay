<?php

namespace App\Services;

use App\Enums\ParticipantStatus as PS;
use App\Enums\TeamMode;
use App\Exceptions\DomainRuleException;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Team;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monta times de um evento.
 *  - Arrival:  ordena pela ordem de chegada e alterna A, B, C, A, B, C...
 *  - Random:   embaralha (Fisher-Yates com random_int, criptograficamente seguro) e alterna.
 *  - Balanced: ordena por nível (rating + aproveitamento histórico) e distribui em "serpentina"
 *              (A,B,C,C,B,A...) para equilibrar a força dos times.
 *  - Pelada:   blocos pela ordem de chegada (1º ao Nº = time 1, e assim por diante); o último
 *              time pode ficar incompleto. Ao fim de cada jogo, os primeiros do time que perdeu
 *              completam o time incompleto (ver GameService::rotatePelada).
 */
class TeamBuilderService
{
    public const PALETTE = [
        ['Azul', '#12649E'], ['Laranja', '#F17A1C'], ['Verde', '#16A34A'], ['Roxo', '#7C3AED'],
        ['Vermelho', '#DC2626'], ['Amarelo', '#CA8A04'], ['Preto', '#111827'], ['Rosa', '#DB2777'],
    ];

    /** Participantes elegíveis: com check-in; se ninguém fez check-in, todos confirmados/aprovados. */
    public function eligible(Event $event): Collection
    {
        $all = $event->participants()->with('user')->whereIn('status', PS::occupying())->whereNull('left_at')->get();
        $checked = $all->filter(fn ($p) => $p->checked_in_at)->sortBy('arrival_order')->values();

        return $checked->isNotEmpty() ? $checked : $all->sortBy('created_at')->values();
    }

    public function suggestedTeamCount(Event $event, int $players): int
    {
        return max(2, (int) ceil($players / max(1, $event->players_per_team)));
    }

    /**
     * @return Collection<int, Team>
     */
    public function build(Event $event, TeamMode $mode, ?int $teamCount = null): Collection
    {
        if ($event->teams_locked) {
            throw new DomainRuleException('Os times estão fechados. Reabra-os para montar novamente.');
        }
        if ($event->games()->exists()) {
            throw new DomainRuleException('Já existem jogos registrados com os times atuais.');
        }

        $players = $this->eligible($event);
        if ($players->count() < 2) {
            throw new DomainRuleException('São necessários pelo menos 2 participantes confirmados.');
        }
        $teamCount = max(2, min($teamCount ?: $this->suggestedTeamCount($event, $players->count()), count(self::PALETTE), $players->count()));

        $buckets = match ($mode) {
            TeamMode::Arrival => $this->alternate($players->sortBy('arrival_order')->values(), $teamCount),
            TeamMode::Random => $this->alternate($this->shuffle($players), $teamCount),
            TeamMode::Balanced => $this->snake($this->rankByStrength($event, $players), $teamCount),
            TeamMode::Pelada => $this->blocks($players->sortBy('arrival_order')->values(), (int) $event->players_per_team),
        };

        return DB::transaction(function () use ($event, $mode, $buckets) {
            $event->teams()->each(fn (Team $t) => $t->delete());
            $teams = collect();
            foreach ($buckets as $i => $members) {
                [$name, $color] = self::PALETTE[$i];
                $team = $event->teams()->create(['name' => "Time {$name}", 'color' => $color, 'position' => $i]);
                $team->members()->attach($members->pluck('id'));
                $teams->push($team);
            }
            $event->update(['team_mode' => $mode]);

            return $teams;
        });
    }

    /** Move participante para outro time (ajuste manual). */
    public function move(Event $event, EventParticipant $p, Team $target): void
    {
        if ($event->teams_locked) {
            throw new DomainRuleException('Os times estão fechados.');
        }
        if ($target->event_id !== $event->id || $p->event_id !== $event->id) {
            throw new DomainRuleException('Time ou participante inválido.');
        }
        DB::transaction(function () use ($event, $p, $target) {
            DB::table('team_members')->where('participant_id', $p->id)
                ->whereIn('team_id', $event->teams()->pluck('id'))->delete();
            $target->members()->attach($p->id);
        });
    }

    /** @return array<int, Collection> */
    private function alternate(Collection $players, int $k): array
    {
        $buckets = array_fill(0, $k, null);
        foreach ($buckets as $i => $_) {
            $buckets[$i] = collect();
        }
        foreach ($players->values() as $idx => $p) {
            $buckets[$idx % $k]->push($p);
        }

        return $buckets;
    }

    /**
     * Fatia em blocos de `players_per_team`. Com poucos jogadores divide ao meio; com muitos,
     * aumenta o bloco para não passar do número de cores disponíveis.
     *
     * @return array<int, Collection>
     */
    private function blocks(Collection $players, int $size): array
    {
        $n = $players->count();
        $size = max(1, $size);
        if ($n <= $size) {
            $size = (int) ceil($n / 2);
        }
        $size = max($size, (int) ceil($n / count(self::PALETTE)));

        return $players->values()->chunk($size)->map(fn ($c) => $c->values())->values()->all();
    }

    /** @return array<int, Collection> */
    private function snake(Collection $players, int $k): array
    {
        $buckets = [];
        for ($i = 0; $i < $k; $i++) {
            $buckets[$i] = collect();
        }
        foreach ($players->values() as $idx => $p) {
            $round = intdiv($idx, $k);
            $pos = $idx % $k;
            $buckets[$round % 2 === 0 ? $pos : $k - 1 - $pos]->push($p);
        }

        return $buckets;
    }

    private function shuffle(Collection $players): Collection
    {
        $arr = $players->values()->all();
        for ($i = count($arr) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$arr[$i], $arr[$j]] = [$arr[$j], $arr[$i]];
        }

        return collect($arr);
    }

    /** Força = rating (1-5) + bônus de aproveitamento histórico do usuário (0-2), com leve ruído para variar. */
    private function rankByStrength(Event $event, Collection $players): Collection
    {
        $stats = app(MatchStatsService::class);

        return $players->map(function (EventParticipant $p) use ($stats) {
            $career = $p->user_id ? $stats->careerStats($p->user) : null;
            $winRate = $career && $career['games'] >= 3 ? $career['win_rate'] / 100 : 0.5;
            $p->strength = $p->rating + $winRate * 2 + random_int(0, 100) / 1000;

            return $p;
        })->sortByDesc('strength')->values();
    }
}
