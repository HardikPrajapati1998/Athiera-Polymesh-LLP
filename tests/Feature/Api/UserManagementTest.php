<?php

namespace Tests\Feature\Api;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_create_permission_can_create_a_central_erp_account(): void
    {
        $administrator = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'core.users.create']);
        $administrator->permissions()->attach($permission, ['is_granted' => true]);
        $this->assertTrue($administrator->fresh()->can('create', User::class));

        $response = $this->actingAs($administrator, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Rita Patel',
                'email' => 'rita.patel@example.test',
                'password' => 'Strong-Password-2040',
                'password_confirmation' => 'Strong-Password-2040',
            ]);
        $response->assertCreated()
            ->assertJsonPath('data.email', 'rita.patel@example.test');

        $this->assertDatabaseHas('users', [
            'name' => 'Rita Patel',
            'email' => 'rita.patel@example.test',
            'is_active' => true,
        ]);
    }

    public function test_user_without_create_permission_cannot_create_an_account(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Rita Patel',
                'email' => 'rita.patel@example.test',
                'password' => 'Strong-Password-2040',
                'password_confirmation' => 'Strong-Password-2040',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'rita.patel@example.test']);
    }

    public function test_authorized_user_can_assign_roles_and_direct_permissions(): void
    {
        $administrator = User::factory()->create();
        $accessPermission = Permission::factory()->create(['code' => 'core.users.assign-access']);
        $administrator->permissions()->attach($accessPermission, ['is_granted' => true]);
        $user = User::factory()->create();
        $role = Role::factory()->create();
        $directPermission = Permission::factory()->create(['code' => 'hrms.employee.view']);

        $this->actingAs($administrator, 'sanctum')
            ->putJson("/api/v1/users/{$user->id}/access", [
                'role_ids' => [$role->id],
                'direct_permissions' => [
                    ['permission_id' => $directPermission->id, 'is_granted' => false],
                ],
            ])
            ->assertOk();

        $this->assertDatabaseHas('user_roles', ['user_id' => $user->id, 'role_id' => $role->id]);
        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $user->id,
            'permission_id' => $directPermission->id,
            'is_granted' => false,
        ]);
    }

    public function test_deactivation_revokes_tokens_and_prevents_api_access(): void
    {
        $administrator = User::factory()->create();
        $deactivatePermission = Permission::factory()->create(['code' => 'core.users.deactivate']);
        $administrator->permissions()->attach($deactivatePermission, ['is_granted' => true]);
        $user = User::factory()->create();
        $user->createToken('existing');

        $this->actingAs($administrator, 'sanctum')
            ->postJson("/api/v1/users/{$user->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertSame(0, $user->tokens()->count());
        $this->assertNotNull($user->fresh()->deactivated_at);
    }
}
