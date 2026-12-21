<?php

namespace Tests\Feature;

use App\Enums\TeamMode;
use App\Exceptions\DomainRuleException;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Services\GameService;
use App\Services\MatchStatsService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class SubstitutionTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    private GameService $games;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->games = app(GameService::class);
    }

    /** 12 jogadores, pelada de 5: times 5, 5 e 2; jogo 1 = A x B (agendado). */
    private function scenario(): array
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5, 'game_minutes' => 10]);
        $ps = $this->addPlayers($event, 12);
        $svc = app(ParticipationService::class);
        $ps->each(fn ($p) => $svc->checkIn($p));
        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Pelada);
        $this->games->lockTeams($event, true);
        $game = $this->games->nextWinnerStays($event->fresh());
        $byOrder = fn (int $n) => EventParticipant::where('event_id', $event->id)->where('arrival_order', $n)->first();

        return [$event, $teams, $game, $byOrder];
    }

    private function teamOf(EventParticipant $p): ?int
    {
        return DB::table('team_members')->where('participant_id', $p->id)->value('team_id');
    }

    public function test_live_state_has_lineup_and_play_clock_in_seconds(): void
    {
        [$event, $teams, $game] = $this->scenario();
        $this->games->start($game);
        $this->travel(42)->seconds();
        $play = $this->games->addPlay($game->fresh(), ['type' => 'score', 'team_id' => $teams[0]->id]);
        $this->assertSame(42, $play->second);
        $this->assertSame(0, $play->minute);

        $res = $this->getJson(route('events.live.data', $event))->assertOk();
        $this->assertCount(5, $res->json('current.lineup.home'));
        $this->assertCount(5, $res->json('current.lineup.away'));
        $this->assertSame('00:42', $res->json('current.plays.0.clock'));
    }

    public function test_substitution_before_start_swaps_lineup_and_teams(): void
    {
        [$event, $teams, $game, $byOrder] = $this->scenario();
        [$a, $b, $c] = $teams->all();
        $out = $byOrder(2);   // time A
        $in = $byOrder(11);   // time C (esperando)

        $this->games->substitute($game, $out->id, $in->id, null, false);

        $this->assertSame($a->id, $this->teamOf($in));
        $this->assertSame($c->id, $this->teamOf($out)); // trocou de time com quem entrou
        $lineup = DB::table('game_lineups')->where('game_id', $game->id)->pluck('team_id', 'participant_id');
        $this->assertSame($a->id, (int) $lineup[$in->id]);
        $this->assertArrayNotHasKey($out->id, $lineup->all()); // não chegou a jogar
    }

    public function test_live_substitution_when_player_leaves(): void
    {
        [$event, $teams, $game, $byOrder] = $this->scenario();
        [$a] = $teams->all();
        $this->games->start($game);
        $out = $byOrder(3);
        $in = $byOrder(12);

        $this->actingAs($event->organizer)
            ->postJson(route('organizer.games.substitute', $game), ['out_id' => $out->id, 'in_id' => $in->id, 'leaves' => true])
            ->assertOk()->assertJsonPath('state.live.current.plays.0.type', 'sub');

        $this->assertNotNull($out->fresh()->left_at);
        $this->assertNull($this->teamOf($out));
        $this->assertSame($a->id, $this->teamOf($in));
        $rows = DB::table('game_lineups')->where('game_id', $game->id)->get()->keyBy('participant_id');
        $this->assertNotNull($rows[$out->id]->subbed_out_at);
        $this->assertNotNull($rows[$in->id]->subbed_in_at);

        // quem entrou pode marcar; os dois contam no jogo
        $this->games->addPlay($game->fresh(), ['type' => 'score', 'team_id' => $a->id, 'participant_id' => $in->id]);
        $this->games->finish($game->fresh());
        $stats = app(MatchStatsService::class)->eventStats($event->fresh());
        $this->assertSame(1, $stats['players'][$out->id]['wins']);
        $this->assertSame(1, $stats['players'][$in->id]['wins']);
        $this->assertSame(1, $stats['players'][$in->id]['scores']);

        // quem foi embora não entra mais na montagem de times
        $this->assertFalse(app(TeamBuilderService::class)->eligible($event->fresh())->contains('id', $out->id));
    }

    public function test_substitution_by_new_guest_and_errors(): void
    {
        [$event, $teams, $game, $byOrder] = $this->scenario();
        [$a, $b] = $teams->all();
        $this->games->start($game);

        [$in] = $this->games->substitute($game, $byOrder(7)->id, null, 'Chegou Agora', false);
        $this->assertSame('Chegou Agora', $in->guest_name);
        $this->assertSame($b->id, $this->teamOf($in));

        $this->expectException(DomainRuleException::class);
        $this->games->substitute($game->fresh(), $byOrder(1)->id, $byOrder(2)->id, null, false); // já está no jogo
    }

    public function test_cannot_substitute_finished_game_or_player_out_of_game(): void
    {
        [$event, $teams, $game, $byOrder] = $this->scenario();
        try {
            $this->games->substitute($game, $byOrder(11)->id, $byOrder(12)->id, null, false); // 11 não joga
            $this->fail('Deveria bloquear');
        } catch (DomainRuleException) {
        }
        $this->games->start($game);
        $this->games->finish($game->fresh());
        $this->expectException(DomainRuleException::class);
        $this->games->substitute($game->fresh(), $byOrder(1)->id, $byOrder(12)->id, null, false);
    }
}
