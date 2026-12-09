<?php

namespace Database\Factories;

use App\Models\Permission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Permission>
 */
class PermissionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $module = fake()->word();
        $action = fake()->unique()->word();

        return [
            'name' => fake()->sentence(3),
            'code' => "{$module}.{$action}.view",
            'module' => $module,
            'description' => fake()->sentence(),
            'is_active' => true,
        ];
    }
}
