<?php

namespace Tests\Feature;

use App\Models\TvPairing;
use App\Models\User;
use App\Services\GameService;
use App\Services\ParticipationService;
use App\Services\TeamBuilderService;
use App\Enums\TeamMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class LiveShareTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_private_live_board_opens_with_secret_link_only(): void
    {
        $event = $this->makeEvent(null, ['visibility' => 'private']);
        $this->get(route('events.live', $event))->assertForbidden();

        $url = $this->actingAs($event->organizer)->postJson(route('organizer.events.live-link', $event))->assertOk()->json('url');
        $token = $event->fresh()->live_token;
        $this->assertNotEmpty($token);
        $this->assertStringContainsString('t='.$token, $url);

        auth()->logout();
        $this->get(route('events.live', [$event, 't' => $token]))->assertOk()->assertSee('t='.$token, false);
        $this->getJson(route('events.live.data', [$event, 't' => $token]))->assertOk()->assertJsonStructure(['up_next']);
        $this->get(route('events.live', [$event, 't' => 'errado']))->assertForbidden();
        $this->getJson(route('events.live.data', $event))->assertForbidden();
    }

    public function test_regenerate_invalidates_old_link_and_only_managers_can_share(): void
    {
        $event = $this->makeEvent(null, ['visibility' => 'private']);
        $this->actingAs(User::factory()->create())->postJson(route('organizer.events.live-link', $event))->assertForbidden();

        $this->actingAs($event->organizer)->postJson(route('organizer.events.live-link', $event));
        $old = $event->fresh()->live_token;
        $this->postJson(route('organizer.events.live-link', $event), ['regenerate' => true])->assertOk();
        $new = $event->fresh()->live_token;
        $this->assertNotSame($old, $new);

        auth()->logout();
        $this->get(route('events.live', [$event, 't' => $old]))->assertForbidden();
        $this->get(route('events.live', [$event, 't' => $new]))->assertOk();
    }

    public function test_up_next_lists_players_of_waiting_teams(): void
    {
        $event = $this->makeEvent(null, ['players_per_team' => 5, 'max_participants' => 20]);
        $svc = app(ParticipationService::class);
        $this->addPlayers($event, 15)->each(fn ($p) => $svc->checkIn($p));
        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Arrival);
        $games = app(GameService::class);
        $games->lockTeams($event, true);
        $current = $games->start($games->nextWinnerStays($event->fresh()));

        $queue = $games->upNext($event->fresh(), $current)['queue'];
        $this->assertCount(1, $queue);
        $waiting = $teams->first(fn ($t) => $t->id === $queue[0]['id']);
        $this->assertSame($waiting->members()->get()->map->short_name->all(), $queue[0]['players']);
        $this->assertCount(5, $queue[0]['players']);
    }

    public function test_tv_pairing_flow(): void
    {
        $event = $this->makeEvent(null, ['visibility' => 'private']);
        $this->get(route('tv.show'))->assertOk();
        $pairing = TvPairing::sole();
        $this->getJson(route('tv.status'))->assertJson(['status' => 'pending']);

        // estranho não pareia partida que não gerencia
        $this->actingAs(User::factory()->create())->postJson(route('tv.pair.store'), ['code' => strtolower($pairing->code), 'event' => $event->uuid])->assertForbidden();

        $this->actingAs($event->organizer)->get(route('tv.pair', $pairing->code))->assertOk()->assertSee($event->title);
        $this->postJson(route('tv.pair.store'), ['code' => strtolower($pairing->code), 'event' => $event->uuid])->assertOk();
        $this->assertSame($event->id, $pairing->fresh()->event_id);

        // a TV (mesma sessão) recebe o link com token e modo TV
        $url = $this->getJson(route('tv.status'))->assertJson(['status' => 'paired'])->json('url');
        $this->assertStringContainsString('t='.$event->fresh()->live_token, $url);
        $this->assertStringContainsString('tv=1', $url);

        // sem a sessão da TV, saber o código não basta
        $this->flushSession();
        $this->getJson(route('tv.status'))->assertJson(['status' => 'missing'])->assertJsonMissing(['url' => $url]);
    }

    public function test_expired_tv_code_is_rejected(): void
    {
        $event = $this->makeEvent();
        $pairing = TvPairing::generate();
        $pairing->update(['expires_at' => now()->subMinute()]);

        $this->actingAs($event->organizer)->postJson(route('tv.pair.store'), ['code' => $pairing->code, 'event' => $event->uuid])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }
}
