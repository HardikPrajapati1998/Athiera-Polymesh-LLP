<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\User;
use App\Modules\HRMS\Models\UserScope;
use Database\Seeders\CoreAccessSeeder;
use Database\Seeders\HrmsAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrmsExportsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([CoreAccessSeeder::class, HrmsAccessSeeder::class]);
    }

    /**
     * @param  list<string>  $codes
     */
    private function userWith(array $codes): User
    {
        $user = User::factory()->create();
        UserScope::query()->create(['user_id' => $user->id, 'company_id' => null]);

        foreach ($codes as $code) {
            $user->permissions()->attach(Permission::query()->where('code', $code)->firstOrFail(), ['is_granted' => true]);
        }

        return $user;
    }

    public function test_candidate_and_attendance_exports_need_both_view_and_export_permission(): void
    {
        foreach (['candidates', 'attendance'] as $resource) {
            $this->actingAs($this->userWith(["hrms.{$resource}.view"]), 'sanctum');
            $this->getJson("/api/v1/hrms/{$resource}/export")->assertForbidden();

            $this->actingAs($this->userWith(["hrms.{$resource}.export"]), 'sanctum');
            $this->getJson("/api/v1/hrms/{$resource}/export")->assertForbidden();

            $this->actingAs($this->userWith(["hrms.{$resource}.view", "hrms.{$resource}.export"]), 'sanctum');
            $response = $this->get("/api/v1/hrms/{$resource}/export");
            $response->assertOk();
            $this->assertStringStartsWith('text/csv', $response->headers->get('Content-Type'));
            $this->assertStringContainsString($resource === 'candidates' ? 'Candidate' : 'Employee ID', $response->streamedContent());
        }
    }
}
