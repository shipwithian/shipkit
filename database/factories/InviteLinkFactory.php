<?php

namespace Database\Factories;

use App\Models\InviteLink;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InviteLink>
 */
class InviteLinkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label' => null,
            'role_id' => Role::factory(),
            'created_by' => User::factory(),
            'token' => InviteLink::generateToken(),
            'token_hash' => fn (array $attributes): string => InviteLink::hashToken($attributes['token']),
            'max_uses' => null,
            'uses_count' => 0,
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
        ];
    }

    public function neverExpires(): static
    {
        return $this->state(fn (): array => ['expires_at' => null]);
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }

    public function revoked(): static
    {
        return $this->state(fn (): array => ['revoked_at' => now()->subMinute()]);
    }

    public function maxUses(int $maxUses): static
    {
        return $this->state(fn (): array => ['max_uses' => $maxUses]);
    }

    public function exhausted(int $maxUses = 1): static
    {
        return $this->state(fn (): array => [
            'max_uses' => $maxUses,
            'uses_count' => $maxUses,
        ]);
    }
}
