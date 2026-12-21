<?php

namespace Tests\Feature;

use App\Enums\TeamMode;
use App\Models\EventParticipant;
use App\Models\User;
use App\Services\GameService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class EventFlowTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_organizer_creates_event(): void
    {
        $org = User::factory()->organizer()->create();
        $sport = \App\Models\Sport::first();
        $this->actingAs($org)->post('/organizador/partidas', [
            'title' => 'Futebol de quinta', 'sport_id' => $sport->id,
            'date' => now()->addDays(2)->toDateString(), 'start_time' => '20:00', 'end_time' => '21:30',
            'max_participants' => 14, 'players_per_team' => 7, 'skill_level' => 'all', 'visibility' => 'public',
            'auto_approve' => '1', 'lat' => -23.55, 'lng' => -46.63, 'venue_name' => 'Quadra X', 'venue_address' => 'Rua A, 1',
        ])->assertRedirect();
        $this->assertDatabaseHas('events', ['title' => 'Futebol de quinta', 'organizer_id' => $org->id]);
    }

    public function test_geo_search_filters_by_radius_and_sport(): void
    {
        $near = $this->makeEvent(null, ['title' => 'Perto']);
        $this->makeEvent(null, ['title' => 'Rio', 'lat' => -22.9068, 'lng' => -43.1729]);

        $res = $this->getJson('/api/events?lat=-23.55&lng=-46.63&radius=10')->assertOk();
        $titles = collect($res->json('events'))->pluck('title');
        $this->assertTrue($titles->contains('Perto'));
        $this->assertFalse($titles->contains('Rio'));

        $other = \App\Models\Sport::where('id', '!=', $near->sport_id)->first();
        $this->getJson("/api/events?lat=-23.55&lng=-46.63&radius=10&sport[]={$other->id}")->assertJsonPath('count', 0);
    }

    public function test_join_respects_capacity_and_waitlist(): void
    {
        $event = $this->makeEvent(null, ['max_participants' => 2]);
        $svc = app(ParticipationService::class);
        $a = $svc->request($event, User::factory()->create());
        $b = $svc->request($event, User::factory()->create());
        $c = $svc->request($event->fresh(), User::factory()->create());

        $this->assertSame('approved', $a->status->value);
        $this->assertSame('approved', $b->status->value);
        $this->assertSame('waitlist', $c->status->value);

        $svc->cancel($a);
        $this->assertSame('approved', $c->fresh()->status->value, 'lista de espera promovida');
    }

    public function test_check_in_assigns_sequential_arrival_order_and_undo_renumbers(): void
    {
        $event = $this->makeEvent();
        $ps = $this->addPlayers($event, 4);
        $svc = app(ParticipationService::class);
        foreach ([2, 0, 3, 1] as $i) {
            $svc->checkIn($ps[$i]);
        }
        $this->assertSame([2, 4, 1, 3], $ps->map(fn ($p) => $p->fresh()->arrival_order)->all());

        $svc->undoCheckIn($ps[2]->fresh()); // era o 1º
        $this->assertSame([1, 3, null, 2], $ps->map(fn ($p) => $p->fresh()->arrival_order)->all());
    }

    public function test_team_builder_arrival_mode_alternates(): void
    {
        $event = $this->makeEvent();
        $ps = $this->addPlayers($event, 6);
        $svc = app(ParticipationService::class);
        $ps->each(fn ($p) => $svc->checkIn($p));

        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Arrival, 2);
        $this->assertCount(2, $teams);
        $orders = $teams->map(fn ($t) => $t->members->pluck("arrival_order")->sort()->values()->all())->all();
        $this->assertSame([[1, 3, 5], [2, 4, 6]], $orders);
    }

    public function test_team_builder_random_mode_uses_everyone_once(): void
    {
        $event = $this->makeEvent();
        $ps = $this->addPlayers($event, 9);
        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Random, 3);
        $ids = $teams->flatMap(fn ($t) => $t->members->pluck("id"))->sort()->values();
        $this->assertSame($ps->pluck('id')->sort()->values()->all(), $ids->all());
        $this->assertSame([3, 3, 3], $teams->map(fn ($t) => $t->members->count())->all());
    }

    public function test_full_match_generates_stats_and_report(): void
    {
        $event = $this->makeEvent();
        $ps = $this->addPlayers($event, 4);
        $svc = app(ParticipationService::class);
        $ps->each(fn ($p) => $svc->checkIn($p));
        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Arrival, 2);
        $games = app(GameService::class);
        $games->lockTeams($event, true);
        $round = $games->createRound($event->fresh(), 'single', $teams[0]->id, $teams[1]->id);
        $game = $round->games()->first();

        $scorer = $teams[0]->members->first();
        $assist = $teams[0]->members->last();
        $games->addPlay($game, ['type' => 'score', 'participant_id' => $scorer->id, 'team_id' => $teams[0]->id, 'assist_participant_id' => $assist->id]);
        $games->addPlay($game->fresh(), ['type' => 'score', 'participant_id' => $scorer->id, 'team_id' => $teams[0]->id]);
        $games->addPlay($game->fresh(), ['type' => 'score', 'team_id' => $teams[1]->id]);
        $games->finish($game->fresh());

        $game->refresh();
        $this->assertSame([2, 1], [$game->home_score, $game->away_score]);
        $this->assertSame($teams[0]->id, $game->winner_team_id);

        $games->finishEvent($event->fresh());
        $report = $event->fresh()->report;
        $this->assertNotNull($report);
        $awards = collect($report->payload['awards'])->keyBy('key');
        $this->assertSame($scorer->display_name, $awards['top_scorer']['name']);
        $this->assertSame($teams[0]->name, $awards['champion']['name']);

        $this->get("/relatorio/{$report->share_token}")->assertOk()->assertSee($scorer->display_name);
    }

    public function test_concurrent_like_check_ins_never_duplicate_order(): void
    {
        $event = $this->makeEvent();
        $ps = $this->addPlayers($event, 10);
        $svc = app(ParticipationService::class);
        $ps->shuffle()->each(fn ($p) => $svc->checkIn($p));
        $svc->checkIn($ps[0]->fresh()); // repetir não muda nada
        $orders = EventParticipant::where('event_id', $event->id)->pluck('arrival_order')->sort()->values()->all();
        $this->assertSame(range(1, 10), $orders);
    }
}
