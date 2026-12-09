<?php

namespace Tests\Feature\Api;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CoreAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_direct_permission_grant_authorizes_an_ability(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'inventory.product.view']);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $this->assertTrue($user->fresh()->hasPermissionTo('inventory.product.view'));
    }

    public function test_direct_permission_denial_overrides_a_role_grant(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'inventory.product.view']);
        $role = Role::factory()->create();
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);
        $user->permissions()->attach($permission, ['is_granted' => false]);

        $this->assertFalse($user->fresh()->hasPermissionTo('inventory.product.view'));
    }

    public function test_inactive_permission_does_not_authorize_an_ability(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create([
            'code' => 'inventory.product.view',
            'is_active' => false,
        ]);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $this->assertFalse($user->fresh()->hasPermissionTo('inventory.product.view'));
    }

    public function test_api_role_list_requires_a_registered_permission(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/roles')
            ->assertForbidden();

        $permission = Permission::factory()->create(['code' => 'core.roles.view']);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $this->actingAs($user->fresh(), 'sanctum')
            ->getJson('/api/v1/roles')
            ->assertOk();
    }

    public function test_role_granted_permission_authorizes_the_ability(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'inventory.product.view']);
        $role = Role::factory()->create();
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->assertTrue($user->fresh()->hasPermissionTo('inventory.product.view'));
    }

    public function test_core_access_seeder_registers_permissions_and_system_roles_idempotently(): void
    {
        $this->seed(CoreAccessSeeder::class);
        $this->seed(CoreAccessSeeder::class);

        $superAdminRole = Role::query()->where('slug', 'erp-super-admin')->firstOrFail();

        $this->assertTrue($superAdminRole->is_system);
        $this->assertTrue($superAdminRole->permissions()->where('code', 'core.users.view')->exists());
        $this->assertSame(1, Permission::query()->where('code', 'core.users.view')->count());
    }

    public function test_system_roles_cannot_be_deleted_even_by_an_authorized_user(): void
    {
        $this->seed(CoreAccessSeeder::class);
        $user = User::factory()->create();
        $superAdminRole = Role::query()->where('slug', 'erp-super-admin')->firstOrFail();
        $user->roles()->attach($superAdminRole);

        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/roles/{$superAdminRole->id}")
            ->assertForbidden();
    }
}
