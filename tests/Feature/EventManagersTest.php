<?php

namespace Tests\Feature;

use App\Enums\TeamMode;
use App\Models\Game;
use App\Models\User;
use App\Services\GameService;
use App\Services\TeamBuilderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class EventManagersTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_owner_adds_player_as_co_organizer_who_can_operate_but_not_edit(): void
    {
        $event = $this->makeEvent();
        $owner = $event->organizer;
        $helper = User::factory()->create(['email' => 'ajudante@example.com']); // papel jogador
        $ps = $this->addPlayers($event, 2);

        $this->actingAs($owner)->postJson(route('organizer.managers.store', $event), ['email' => 'AJUDANTE@example.com'])
            ->assertOk()->assertJsonPath('state.organization.managers.0.id', $helper->id);
        $this->assertTrue($event->isManagedBy($helper));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $helper->id]);

        $this->actingAs($helper)->get(route('organizer.events.manage', $event))->assertOk()->assertSee('Organização');
        $this->actingAs($helper)->postJson(route('organizer.participants.action', [$ps[0], 'checkin']))->assertOk();
        $this->assertSame(1, $ps[0]->fresh()->arrival_order);
        $this->actingAs($helper)->postJson(route('organizer.participants.guest', $event), ['name' => 'Zé Avulso'])->assertOk();
        $this->assertDatabaseHas('event_participants', ['event_id' => $event->id, 'guest_name' => 'Zé Avulso']);

        // ações exclusivas do dono
        // jogador nem entra na área de organizador (middleware de papel)
        $this->actingAs($helper)->get(route('organizer.events.edit', $event))->assertRedirect();
        // co-organizador que também é organizador esbarra na policy `own`
        $orgHelper = User::factory()->organizer()->create();
        $event->managers()->attach($orgHelper->id);
        $this->actingAs($orgHelper)->get(route('organizer.events.edit', $event))->assertForbidden();
        $this->actingAs($orgHelper)->post(route('organizer.events.cancel', $event))->assertForbidden();
        $this->actingAs($orgHelper)->get(route('organizer.dashboard'))->assertOk()->assertSee('Você ajuda a organizar');
        $other = User::factory()->create();
        $this->actingAs($helper)->postJson(route('organizer.managers.store', $event), ['email' => $other->email])->assertForbidden();

        // aparece no painel do jogador
        $this->actingAs($helper)->get(route('dashboard'))->assertOk()->assertSee('Você ajuda a organizar');
    }

    public function test_strangers_are_blocked_and_removal_revokes_access(): void
    {
        $event = $this->makeEvent();
        $helper = User::factory()->create();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)->get(route('organizer.events.manage', $event))->assertForbidden();

        $this->actingAs($event->organizer)->postJson(route('organizer.managers.store', $event), ['email' => 'ninguem@example.com'])
            ->assertStatus(422);
        $this->actingAs($event->organizer)->postJson(route('organizer.managers.store', $event), ['email' => $helper->email])->assertOk();

        $this->actingAs($event->organizer)->deleteJson(route('organizer.managers.destroy', [$event, $helper]))->assertOk();
        $this->actingAs($helper)->get(route('organizer.events.manage', $event))->assertForbidden();

        // co-organizador consegue sair sozinho
        $event->managers()->attach($helper->id);
        $this->actingAs($helper)->deleteJson(route('organizer.managers.destroy', [$event, $helper]))->assertOk()->assertJsonPath('redirect', route('dashboard'));
        $this->assertFalse($event->fresh()->isManagedBy($helper));
    }

    public function test_game_timer_counts_down_with_pause_and_adjustments(): void
    {
        $event = $this->makeEvent(null, ['game_minutes' => 8]);
        $helper = User::factory()->create();
        $event->managers()->attach($helper->id);
        $this->addPlayers($event, 4);
        $teams = app(TeamBuilderService::class)->build($event, TeamMode::Arrival, 2);
        $games = app(GameService::class);
        $games->lockTeams($event, true);
        $game = $games->nextWinnerStays($event->fresh());
        $this->assertSame(480, $game->duration_seconds);

        $games->start($game);
        $this->travel(3)->minutes();
        $this->actingAs($helper)->postJson(route('organizer.games.timer', $game), ['action' => 'pause'])->assertOk();
        $this->travel(5)->minutes(); // pausado: não conta
        $this->assertSame(180, $game->fresh()->elapsedSeconds());
        $this->actingAs($helper)->postJson(route('organizer.games.timer', $game), ['action' => 'resume'])->assertOk();
        $this->travel(2)->minutes();

        $g = $game->fresh();
        $this->assertSame(300, $g->elapsedSeconds());
        $this->assertSame(180, $g->remainingSeconds());

        // lance registra o minuto descontando a pausa
        $play = $games->addPlay($g, ['type' => 'score', 'team_id' => $teams[0]->id]);
        $this->assertSame(5, $play->minute);

        $games->timer($g, 'add');
        $this->assertSame(540, $g->fresh()->duration_seconds);
        foreach (range(1, 12) as $_) {
            $games->timer($g->fresh(), 'sub');
        }
        $this->assertSame(60, $g->fresh()->duration_seconds); // mínimo 1 min

        $this->actingAs($event->organizer)->get(route('organizer.events.edit', $event))->assertOk()->assertSee('Duração de cada jogo');
        $this->get(route('events.live', $event))->assertOk();

        // dados ao vivo trazem o cronômetro
        $this->getJson(route('events.live.data', $event))->assertOk()
            ->assertJsonPath('current.timer.duration', 60)
            ->assertJsonPath('current.timer.running', true);

        // encerrar pausado fecha a pausa
        $games->timer($g->fresh(), 'pause');
        $this->travel(1)->minutes();
        $done = $games->finish($g->fresh());
        $this->assertNull($done->paused_at);
        $this->assertSame(300, $done->elapsedSeconds());
        $this->assertInstanceOf(Game::class, $done);
    }
}
