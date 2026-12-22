<?php

namespace Tests\Feature;

use App\Enums\TeamMode;
use App\Exceptions\DomainRuleException;
use App\Models\Event;
use App\Services\GameService;
use App\Services\MatchStatsService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class DrawTiebreakTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    private GameService $games;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->games = app(GameService::class);
    }

    /** 3 times; jogo 1 = A x B empatado (0 x 0) e em andamento. */
    private function scenario(string $rule, TeamMode $mode = TeamMode::Arrival, int $players = 15): array
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5, 'max_participants' => 20, 'draw_rule' => $rule]);
        $svc = app(ParticipationService::class);
        $this->addPlayers($event, $players)->each(fn ($p) => $svc->checkIn($p));
        $teams = app(TeamBuilderService::class)->build($event, $mode);
        $this->games->lockTeams($event, true);
        $game = $this->games->start($this->games->nextWinnerStays($event->fresh()));

        return [$event->fresh(), $teams->all(), $game];
    }

    public function test_stays_rule_keeps_tiebreak_winner_and_counts_as_draw(): void
    {
        [$event, [$a, $b, $c], $game] = $this->scenario('stays');

        $this->games->finish($game, $b->id);
        $next = $this->games->nextWinnerStays($event->fresh());

        $this->assertSame([$b->id, $c->id], [$next->home_team_id, $next->away_team_id]);
        $table = collect(app(MatchStatsService::class)->eventStats($event->fresh())['teams'])->keyBy('id');
        $this->assertSame(1, $table[$a->id]['draws']);
        $this->assertSame(1, $table[$b->id]['draws']);
        $this->assertSame(0, $table[$b->id]['wins']);
    }

    public function test_stays_rule_requires_tiebreak(): void
    {
        [$event, , $game] = $this->scenario('stays');
        $this->actingAs($event->organizer)->postJson(route('organizer.games.finish', $game))->assertStatus(422);

        $res = $this->postJson(route('organizer.games.finish', $game), ['draw_random' => true])->assertOk();
        $this->assertContains((int) $game->fresh()->draw_winner_team_id, [$game->home_team_id, $game->away_team_id]);
        $this->assertStringContainsString('par ou ímpar', $res->json('message'));
    }

    public function test_both_leave_tiebreak_winner_goes_first_in_queue(): void
    {
        [$event, [$a, $b, $c], $game] = $this->scenario('both_leave');

        $this->games->finish($game, $b->id);
        $this->assertSame([$c->id, $b->id, $a->id], $this->games->waitingQueue($event->fresh()));
    }

    public function test_pelada_stays_rule_only_tiebreak_loser_gives_players(): void
    {
        [$event, [$a, $b, $c], $game] = $this->scenario('stays', TeamMode::Pelada, 13);

        $preview = $this->getJson(route('events.live.data', $event))->json('up_next');
        $this->assertSame('stays', $preview['draw_rule']);
        $this->assertNull(collect($preview['fill'])->firstWhere('result', 'draw'));

        $this->games->finish($game, $a->id); // A ganhou o par ou ímpar: B cede jogadores
        $this->assertSame(5, DB::table('team_members')->where('team_id', $a->id)->count());
        $this->assertSame(5, DB::table('team_members')->where('team_id', $c->id)->count());
        $this->assertSame(3, DB::table('team_members')->where('team_id', $b->id)->count());
    }

    public function test_reopen_clears_tiebreak_and_rule_endpoint(): void
    {
        [$event, [$a, $b], $game] = $this->scenario('both_leave');
        $this->games->finish($game, $a->id);
        $this->games->reopen($game->fresh());
        $this->assertNull($game->fresh()->draw_winner_team_id);

        $this->actingAs($event->organizer)->postJson(route('organizer.events.draw-rule', $event), ['rule' => 'stays'])
            ->assertOk()->assertJsonPath('state.event.draw_rule', 'stays');
        $this->postJson(route('organizer.events.draw-rule', $event), ['rule' => 'x'])->assertStatus(422);
        $this->expectException(DomainRuleException::class);
        $this->games->finish($game->fresh(), 999999);
    }
}
