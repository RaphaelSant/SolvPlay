<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password1'),
            'role' => Role::Player,
            'city' => 'São Paulo',
            'lgpd_consent_at' => now(),
            'remember_token' => Str::random(10),
        ];
    }

    public function organizer(): static
    {
        return $this->state(fn () => ['role' => Role::Organizer]);
    }

    public function superadmin(): static
    {
        return $this->state(fn () => ['role' => Role::Superadmin]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['email_verified_at' => null]);
    }
}
