<?php

namespace Database\Factories;

use App\Models\ErpSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ErpSetting>
 */
class ErpSettingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(3),
            'value' => fake()->word(),
            'value_type' => 'string',
            'is_encrypted' => false,
            'is_public' => false,
            'updated_by' => User::factory(),
        ];
    }
}
