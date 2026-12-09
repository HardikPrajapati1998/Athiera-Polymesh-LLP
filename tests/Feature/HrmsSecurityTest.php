<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

class HrmsSecurityTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{string, string}>
     */
    private function hrmsRoutes(): array
    {
        $routes = [];

        foreach (RouteFacade::getRoutes()->getRoutes() as $route) {
            /** @var Route $route */
            if (str_starts_with($route->uri(), 'api/v1/hrms')) {
                $uri = preg_replace('/\{[^}]+\}/', '1', $route->uri());
                $routes[] = [collect($route->methods())->first(fn (string $verb): bool => ! in_array($verb, ['HEAD', 'OPTIONS'], true)), '/'.$uri];
            }
        }

        return $routes;
    }

    private function resetThrottle(): void
    {
        Cache::flush();
    }

    public function test_every_hrms_endpoint_rejects_guests(): void
    {
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        $this->assertGreaterThan(250, count($this->hrmsRoutes()));

        foreach ($this->hrmsRoutes() as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized("{$method} {$uri} must require authentication.");
        }
    }

    public function test_deactivated_users_are_locked_out_of_every_endpoint(): void
    {
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        $this->actingAs(User::factory()->create(['is_active' => false]), 'sanctum');

        foreach ($this->hrmsRoutes() as [$method, $uri]) {
            $this->resetThrottle();
            $this->assertContains($this->json($method, $uri)->getStatusCode(), [401, 403], "{$method} {$uri} must refuse a deactivated user.");
        }
    }

    public function test_a_user_without_permissions_never_receives_data_or_changes(): void
    {
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        $this->actingAs(User::factory()->create(), 'sanctum');
        $leaks = [];

        foreach ($this->hrmsRoutes() as [$method, $uri]) {
            $this->resetThrottle();
            $status = $this->json($method, $uri)->getStatusCode();

            if ($status >= 200 && $status < 300) {
                $leaks[] = "{$method} {$uri} -> {$status}";
            }
        }

        $this->assertSame([], $leaks, "Endpoints that succeed for a user with no permissions:\n".implode("\n", $leaks));
    }

    public function test_exports_are_rate_limited(): void
    {
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
        $this->actingAs(User::factory()->create(), 'sanctum');

        foreach (range(1, 10) as $attempt) {
            $this->assertNotSame(429, $this->getJson('/api/v1/hrms/employees/export')->getStatusCode());
        }

        $this->getJson('/api/v1/hrms/employees/export')->assertStatus(429);
    }
}
