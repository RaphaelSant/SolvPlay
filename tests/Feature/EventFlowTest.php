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

    public function test_pelada_loser_completes_incomplete_team_and_reopen_reverts(): void
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5]);
        $ps = $this->addPlayers($event, 12);
        $svc = app(ParticipationService::class);
        $ps->each(fn ($p) => $svc->checkIn($p));

        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Pelada);
        $orders = $teams->map(fn ($t) => $t->members->pluck('arrival_order')->all())->all();
        $this->assertSame([[1, 2, 3, 4, 5], [6, 7, 8, 9, 10], [11, 12]], $orders);
        [$a, $b, $c] = $teams->all();
        $this->actingAs($event->organizer)->get(route('organizer.events.manage', $event))
            ->assertOk()->assertSee('Quem perde completa o time incompleto.');

        $games = app(GameService::class);
        $games->lockTeams($event, true);
        $g1 = $games->nextWinnerStays($event->fresh());
        $this->assertSame([$a->id, $b->id], [$g1->home_team_id, $g1->away_team_id]);
        $games->addPlay($g1, ['type' => 'score', 'team_id' => $a->id]);
        $g1 = $games->finish($g1->fresh());

        // os 3 primeiros do time B (6º, 7º, 8º) completam o time C
        $this->assertSame([6, 7, 8, 11, 12], $c->fresh()->members->pluck('arrival_order')->sort()->values()->all());
        $this->assertSame([9, 10], $b->fresh()->members->pluck('arrival_order')->all());
        $this->assertCount(3, $g1->rotation);

        $g2 = $games->nextWinnerStays($event->fresh());
        $this->assertSame([$a->id, $c->id], [$g2->home_team_id, $g2->away_team_id]);

        // estatística do jogo 1 conta o 6º como derrota pelo time B, mesmo estando hoje no C
        $sixth = $ps->first(fn ($p) => $p->fresh()->arrival_order === 6);
        $stats = app(\App\Services\MatchStatsService::class)->eventStats($event->fresh());
        $this->assertSame(1, $stats['players'][$sixth->id]['losses']);

        // jogo 1 não reabre com jogo seguinte criado; removido o seguinte, reabrir desfaz o rodízio
        try {
            $games->reopen($g1->fresh());
            $this->fail('Deveria bloquear');
        } catch (\App\Exceptions\DomainRuleException) {
        }
        $games->deleteGame($g2);
        $games->reopen($g1->fresh());
        $this->assertSame([6, 7, 8, 9, 10], $b->fresh()->members->pluck('arrival_order')->all());
        $this->assertSame([11, 12], $c->fresh()->members->pluck('arrival_order')->all());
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
