<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserLoginEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UserLoginEvent>
 */
class UserLoginEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'email' => fake()->safeEmail(),
            'successful' => fake()->boolean(),
            'ip_address' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'occurred_at' => now(),
        ];
    }
}
