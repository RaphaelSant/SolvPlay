<?php

namespace Tests\Feature;

use App\Enums\TeamMode;
use App\Models\EventParticipant;
use App\Models\Feedback;
use App\Models\User;
use App\Services\GameService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class FeedbackAndPaymentsTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_organizer_sends_nps_once_and_can_update_it(): void
    {
        $event = $this->makeEvent(null, ['status' => 'finished', 'finished_at' => now()]);
        $this->actingAs($event->organizer);

        $this->postJson(route('organizer.events.feedback', $event), ['score' => 9, 'tags' => ['placar', 'bug'], 'comment' => 'Muito bom'])
            ->assertOk()->assertJsonPath('state.feedback.given', true);
        $this->postJson(route('organizer.events.feedback', $event), ['score' => 6])->assertOk();

        $this->assertSame(1, Feedback::count());
        $this->assertSame(6, Feedback::first()->score);
        $this->postJson(route('organizer.events.feedback', $event), ['score' => 11])->assertStatus(422);
        $this->postJson(route('organizer.events.feedback', $event), ['score' => 8, 'tags' => ['hack']])->assertStatus(422);
    }

    public function test_nps_requires_finished_event_and_manager(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($event->organizer)->postJson(route('organizer.events.feedback', $event), ['score' => 10])->assertStatus(422);

        $event->update(['status' => 'finished']);
        $this->actingAs(User::factory()->create())->postJson(route('organizer.events.feedback', $event), ['score' => 10])->assertForbidden();
    }

    public function test_player_rates_with_stars_and_organizer_sees_average(): void
    {
        $event = $this->makeEvent(null, ['status' => 'finished', 'finished_at' => now()]);
        [$a, $b] = $this->addPlayers($event, 2)->all();

        $this->actingAs($a->user)->postJson(route('feedback.player', $event), ['score' => 5, 'comment' => 'Top'])->assertOk();
        $this->actingAs($b->user)->postJson(route('feedback.player', $event), ['score' => 4])->assertOk();
        $this->actingAs($b->user)->postJson(route('feedback.player', $event), ['score' => 6])->assertStatus(422);
        $this->actingAs(User::factory()->create())->postJson(route('feedback.player', $event), ['score' => 5])->assertForbidden();

        $state = $this->actingAs($event->organizer)->getJson(route('organizer.events.state', $event))->assertOk();
        $this->assertEquals(4.5, $state->json('feedback.players_avg'));
        $this->assertSame(2, $state->json('feedback.players_count'));
        $this->assertSame('Top', $state->json('feedback.comments.0.comment'));
    }

    public function test_nps_formula(): void
    {
        $this->assertSame(25, Feedback::nps([10, 9, 8, 5])); // 2 promotores, 1 detrator, 4 respostas
        $this->assertNull(Feedback::nps([]));
    }

    public function test_admin_feedback_page_shows_nps(): void
    {
        $event = $this->makeEvent(null, ['status' => 'finished']);
        Feedback::create(['event_id' => $event->id, 'user_id' => $event->organizer_id, 'role' => 'organizer', 'score' => 10, 'comment' => 'Adorei o telão']);
        $admin = User::factory()->superadmin()->create();

        $this->actingAs($admin)->get(route('admin.feedback.index'))->assertOk()->assertSee('Adorei o telão')->assertSee('100');
    }

    public function test_mark_paid_and_payments_summary(): void
    {
        $event = $this->makeEvent(null, ['price_cents' => 1500, 'pix_key' => 'pix@teste.com']);
        [$a, $b, $c] = $this->addPlayers($event, 3)->all();
        $url = fn ($p, $action) => route('organizer.participants.action', [$p, $action]);

        $this->actingAs(User::factory()->create())->postJson($url($a, 'paid'))->assertForbidden();
        $this->actingAs($event->organizer)->postJson($url($a, 'paid'))->assertOk();
        $res = $this->actingAs($event->organizer)->postJson($url($b, 'paid'))->assertOk();

        $this->assertSame(['paid' => 2, 'total' => 3, 'collected_cents' => 3000, 'expected_cents' => 4500], $res->json('state.payments'));
        $this->assertSame('pix@teste.com', $res->json('state.event.pix_key'));
        $this->assertTrue(collect($res->json('state.participants'))->firstWhere('id', $a->id)['paid']);

        $res = $this->postJson($url($a, 'unpaid'))->assertOk();
        $this->assertSame(1, $res->json('state.payments.paid'));
        $this->assertNull($a->fresh()->paid_at);
    }

    /** Pelada 5/5/3: a prévia do telão bate com o rodízio real ao encerrar o jogo. */
    public function test_up_next_preview_matches_real_rotation(): void
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5]);
        $ps = $this->addPlayers($event, 13);
        $svc = app(ParticipationService::class);
        $ps->each(fn ($p) => $svc->checkIn($p));
        [$a, $b, $c] = app(TeamBuilderService::class)->build($event, TeamMode::Pelada)->all();
        $games = app(GameService::class);
        $games->lockTeams($event, true);
        $game = $games->nextWinnerStays($event->fresh());

        $live = $this->getJson(route('events.live.data', $event))->assertOk()->json('up_next');
        $this->assertSame($c->id, $live['queue'][0]['id']);
        $this->assertTrue($live['queue'][0]['incomplete']);
        $ifHomeWins = collect($live['fill'])->firstWhere('result', 'home');
        $this->assertSame(2, $ifHomeWins['need']);
        $this->assertSame($b->name, $ifHomeWins['loser']);

        $games->addPlay($games->start($game), ['type' => 'score', 'team_id' => $a->id]);
        $games->finish($game->fresh());

        $moved = DB::table('team_members')->where('team_id', $c->id)->pluck('participant_id');
        $names = EventParticipant::whereIn('id', $moved)->get()->map->short_name;
        foreach ($ifHomeWins['players'] as $n) {
            $this->assertContains($n, $names->all());
        }
        $this->assertCount(5, $moved);
    }

    public function test_pwa_files_are_served(): void
    {
        $this->get(route('manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')
            ->assertJsonPath('short_name', 'SolvPlay')->assertJsonPath('display', 'standalone');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/maskable-512.png'));
    }
}
