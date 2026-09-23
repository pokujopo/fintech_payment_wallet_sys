<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'phone_number' => fake()->unique()->numerify('2557#######'),
            'password' => Hash::make('password'),
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
            'remember_token' => null,
        ];
    }

    /**
     * Indicate that the user's email address is unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Create an agent user.
     */
    public function agent(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::AGENT,
        ]);
    }

    /**
     * Create a merchant user.
     */
    public function merchant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::MERCHANT,
        ]);
    }

    /**
     * Create an admin user.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::ADMIN,
        ]);
    }

    /**
     * Create a suspended user.
     */
    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::SUSPENDED,
        ]);
    }

    /**
     * Create a frozen user.
     */
    public function frozen(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => UserStatus::FROZEN,
        ]);
    }
}