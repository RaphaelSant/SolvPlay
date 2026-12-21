<?php

namespace Tests\Concerns;

use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Sport;
use App\Models\User;
use Database\Seeders\FeatureFlagSeeder;
use Database\Seeders\PlanSeeder;
use Database\Seeders\SportSeeder;

trait MakesEvents
{
    protected function seedBase(): void
    {
        $this->seed([SportSeeder::class, PlanSeeder::class, FeatureFlagSeeder::class]);
    }

    protected function makeEvent(?User $organizer = null, array $attrs = []): Event
    {
        $organizer ??= User::factory()->organizer()->create();
        $venue = \App\Models\Venue::create(["name" => "Quadra Teste", "lat" => $attrs["lat"] ?? -23.5505, "lng" => $attrs["lng"] ?? -46.6333]);
        $event = new Event(array_merge([
            "venue_id" => $venue->id,
            'sport_id' => Sport::where('slug', 'futebol')->value('id') ?? Sport::first()->id,
            'title' => 'Pelada de teste',
            'starts_at' => now()->addDay()->setTime(20, 0),
            'max_participants' => 14,
            'players_per_team' => 5,
            'skill_level' => 'all',
            'visibility' => 'public',
            'auto_approve' => true,
            'status' => 'open',
            'lat' => -23.5505,
            'lng' => -46.6333,
        ], $attrs));
        $event->organizer_id = $organizer->id;
        $event->save();

        return $event;
    }

    /** @return \Illuminate\Support\Collection<int, EventParticipant> */
    protected function addPlayers(Event $event, int $n, string $status = 'confirmed')
    {
        return collect(range(1, $n))->map(fn () => EventParticipant::create([
            'event_id' => $event->id,
            'user_id' => User::factory()->create()->id,
            'status' => $status,
        ]));
    }
}
