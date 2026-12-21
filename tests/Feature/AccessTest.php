<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesEvents;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use MakesEvents, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedBase();
    }

    public function test_public_pages_load(): void
    {
        $this->get('/')->assertOk();
        $this->get('/entrar')->assertOk();
        $this->get('/planos')->assertOk();
    }

    public function test_register_requires_lgpd_consent_and_creates_player(): void
    {
        $this->post('/cadastro', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'senha1234', 'password_confirmation' => 'senha1234', 'role' => 'player'])
            ->assertSessionHasErrors('lgpd');

        $this->post('/cadastro', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'senha1234', 'password_confirmation' => 'senha1234', 'lgpd' => '1', 'role' => 'player'])
            ->assertRedirect();
        $user = User::where('email', 'ana@example.com')->firstOrFail();
        $this->assertSame('player', $user->role->value);
        $this->assertNotNull($user->lgpd_consent_at);
    }

    public function test_role_cannot_be_mass_assigned_on_register(): void
    {
        $this->post('/cadastro', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'senha1234', 'password_confirmation' => 'senha1234', 'lgpd' => '1', 'role' => 'superadmin'])
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'x@example.com']);
    }

    public function test_admin_area_is_superadmin_only(): void
    {
        $this->get('/admin')->assertRedirect('/entrar');
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->organizer()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->superadmin()->create())->get('/admin')->assertOk();
    }

    public function test_player_cannot_access_organizer_area_or_other_organizer_event(): void
    {
        $event = $this->makeEvent();
        $this->actingAs(User::factory()->create())->get('/organizador')->assertRedirect(route('profile.edit'));
        $this->actingAs(User::factory()->organizer()->create())
            ->get("/organizador/partidas/{$event->uuid}/gerenciar")->assertForbidden();
    }

    public function test_blocked_user_is_logged_out(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['is_blocked' => true])->save();
        $this->actingAs($user)->get('/painel')->assertRedirect('/entrar');
        $this->assertGuest();
    }

    public function test_registrations_flag_closes_signup(): void
    {
        \App\Models\FeatureFlag::where('key', 'registrations')->update(['enabled' => false]);
        \Illuminate\Support\Facades\Cache::forget('feature_flags');
        $this->get('/cadastro')->assertStatus(503);
    }
}
