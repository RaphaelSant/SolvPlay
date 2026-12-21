<?php

namespace Tests\Feature;

use App\Enums\TeamMode;
use App\Exceptions\DomainRuleException;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Team;
use App\Services\GameService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class LateArrivalTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    private GameService $games;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
        $this->games = app(GameService::class);
    }

    /** $n jogadores com check-in, pelada de 5, times fechados e jogo 1 agendado. */
    private function scenario(int $n, TeamMode $mode = TeamMode::Pelada): array
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5, 'max_participants' => 30]);
        $svc = app(ParticipationService::class);
        $this->addPlayers($event, $n)->each(fn ($p) => $svc->checkIn($p));
        $teams = app(TeamBuilderService::class)->build($event, $mode, $mode === TeamMode::Pelada ? null : 2);
        $this->games->lockTeams($event, true);
        $game = $this->games->nextWinnerStays($event->fresh());

        return [$event->fresh(), $teams, $game];
    }

    private function late(Event $event, int $n = 1)
    {
        return $this->addPlayers($event, $n)->values();
    }

    private function teamOf(EventParticipant $p): ?int
    {
        return DB::table('team_members')->where('participant_id', $p->id)->value('team_id');
    }

    private function membersOf(int $teamId): int
    {
        return DB::table('team_members')->where('team_id', $teamId)->count();
    }

    public function test_last_team_joins_incomplete_last_team_with_check_in_at_the_end(): void
    {
        [$event, $teams] = $this->scenario(12); // 5, 5, 2 — jogo A x B
        $x = $this->late($event)[0];

        $this->actingAs($event->organizer)
            ->postJson(route('organizer.teams.late', [$event, $x]), ['mode' => 'last_team'])
            ->assertOk()->assertJsonPath('message', "{$x->short_name} entrou no {$teams[2]->name}.");

        $x->refresh();
        $this->assertSame($teams[2]->id, $this->teamOf($x));
        $this->assertSame(13, $x->arrival_order);
        $this->assertNotNull($x->checked_in_at);
    }

    public function test_last_team_full_opens_new_team_at_the_end_of_the_queue(): void
    {
        [$event, $teams] = $this->scenario(15); // 5, 5, 5
        $x = $this->late($event)[0];
        [, $team, $created] = $this->games->placeLate($event, $x, 'last_team');

        $this->assertTrue($created);
        $this->assertSame(1, $team->queued_after);
        $this->assertSame($team->id, $this->teamOf($x));
        $queue = $this->games->waitingQueue($event);
        $this->assertSame($team->id, end($queue));
        $this->assertSame($teams[2]->id, $queue[0]); // C nunca jogou: é o próximo
    }

    public function test_queue_waits_behind_losers_and_reopen_undoes(): void
    {
        [$event, $teams, $game] = $this->scenario(12); // A(1-5), B(6-10), C(11-12)
        [$a, $b, $c] = $teams->all();
        $x = $this->late($event)[0];
        $this->games->placeLate($event, $x, 'queue');
        $this->assertNotNull($x->fresh()->queued_at);

        $this->games->start($game);
        $this->games->addPlay($game->fresh(), ['type' => 'score', 'team_id' => $a->id]);
        $this->games->finish($game->fresh()); // B perde: 6,7,8 completam C; 9,10 ficam; X entra no fim do B

        $this->assertSame(5, $this->membersOf($c->id));
        $this->assertSame($b->id, $this->teamOf($x));
        $this->assertSame(3, $this->membersOf($b->id));
        $this->assertNull($x->fresh()->queued_at);

        $this->games->reopen($game->fresh());
        $this->assertNull($this->teamOf($x));
        $this->assertNotNull($x->fresh()->queued_at);
        $this->assertSame(5, $this->membersOf($b->id));
        $this->assertSame(2, $this->membersOf($c->id));
    }

    public function test_queue_fills_waiting_team_when_losers_run_out(): void
    {
        [$event, $teams, $game] = $this->scenario(11); // A5, B5, C1
        [$a, $b, $c] = $teams->all();
        // B perde um jogador que foi embora: sobram 4 para completar o C (precisa de 4)
        $gone = EventParticipant::where('event_id', $event->id)->where('arrival_order', 10)->first();
        $x = $this->late($event)[0];
        $this->games->placeLate($event, $x, 'queue');
        $this->games->start($game);
        $this->games->substitute($game->fresh(), $gone->id, null, 'Avulso Z', true);
        // agora B tem 6..9 + Z (12): perde e 6,7,8,9 completam C; Z fica; X vai para o fim do B
        $this->games->addPlay($game->fresh(), ['type' => 'score', 'team_id' => $a->id]);
        $this->games->finish($game->fresh());

        $this->assertSame(5, $this->membersOf($c->id));
        $this->assertSame($b->id, $this->teamOf($x));
        $this->assertSame(2, $this->membersOf($b->id));
    }

    public function test_enough_queued_players_open_a_new_team(): void
    {
        [$event, $teams, $game] = $this->scenario(10); // A5, B5
        [$a, $b] = $teams->all();
        $late = $this->late($event, 5);
        $late->each(fn ($p) => $this->games->placeLate($event, $p, 'queue'));

        $this->games->start($game);
        $this->games->addPlay($game->fresh(), ['type' => 'score', 'team_id' => $a->id]);
        $this->games->finish($game->fresh());

        $new = Team::where('event_id', $event->id)->whereNotIn('id', [$a->id, $b->id])->sole();
        $this->assertSame(5, $this->membersOf($new->id));
        $this->assertSame(1, $new->queued_after);
        $this->assertSame(0, EventParticipant::where('event_id', $event->id)->whereNotNull('queued_at')->count());

        $next = $this->games->nextWinnerStays($event->fresh());
        $this->assertSame([$a->id, $new->id], [$next->home_team_id, $next->away_team_id]);

        $next->delete();
        $this->games->reopen($game->fresh());
        $this->assertFalse(Team::whereKey($new->id)->exists());
        $this->assertSame(5, EventParticipant::where('event_id', $event->id)->whereNotNull('queued_at')->count());
    }

    public function test_rules(): void
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5]);
        $ps = $this->addPlayers($event, 10);
        app(TeamBuilderService::class)->build($event, TeamMode::Pelada);
        $x = $this->late($event)[0];
        $this->assertThrows(fn () => $this->games->placeLate($event, $x, 'last_team'), DomainRuleException::class, 'times abertos');

        $this->games->lockTeams($event, true);
        $this->assertThrows(fn () => $this->games->placeLate($event->fresh(), $ps[0], 'last_team'), DomainRuleException::class, 'já está em um time');
        $x->update(['left_at' => now()]);
        $this->assertThrows(fn () => $this->games->placeLate($event->fresh(), $x, 'queue'), DomainRuleException::class, 'foi embora');

        [$ev2] = $this->scenario(10, TeamMode::Arrival);
        $y = $this->late($ev2)[0];
        $this->assertThrows(fn () => $this->games->placeLate($ev2, $y, 'queue'), DomainRuleException::class, 'modo pelada');
    }
}
