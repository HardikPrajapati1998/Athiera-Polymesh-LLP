<?php

namespace Tests\Feature\Api;

use App\Models\Module;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\CoreAccessSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccessManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_module_creation_registers_audited_database_module_for_permission_grouping(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'core.modules.create']);
        $user->permissions()->attach($permission, ['is_granted' => true]);

        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/modules', [
            'name' => 'Inventory',
            'code' => 'inventory',
            'description' => 'Inventory operations.',
        ]);

        $response->assertCreated()->assertJsonPath('data.code', 'inventory');
        $this->assertDatabaseHas('modules', ['code' => 'inventory', 'name' => 'Inventory']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'core.module.created']);
    }

    public function test_registered_module_permissions_appear_in_the_database_driven_module_response(): void
    {
        $administrator = $this->superAdministrator();
        $module = Module::query()->create(['name' => 'Human Resources', 'code' => 'hrms']);
        $submodule = Module::query()->create(['name' => 'Employees', 'code' => 'hrms.employees', 'parent_id' => $module->id]);
        $permission = Permission::factory()->create([
            'name' => 'View employees',
            'code' => 'hrms.employees.view',
            'module' => $submodule->code,
            'module_id' => $submodule->id,
        ]);

        $response = $this->actingAs($administrator, 'sanctum')->getJson('/api/v1/modules');

        $response->assertOk()
            ->assertJsonFragment(['id' => $submodule->id, 'code' => 'hrms.employees'])
            ->assertJsonFragment(['id' => $permission->id, 'code' => 'hrms.employees.view']);
    }

    public function test_permission_can_be_registered_under_a_module_without_changing_the_assignment_contract(): void
    {
        $administrator = $this->superAdministrator();
        $module = Module::query()->create(['name' => 'Inventory', 'code' => 'inventory']);

        $response = $this->actingAs($administrator, 'sanctum')->postJson('/api/v1/permissions', [
            'name' => 'View stock',
            'code' => 'inventory.stock.view',
            'module_id' => $module->id,
        ]);

        $response->assertCreated()->assertJsonPath('data.module_id', $module->id);
        $this->assertDatabaseHas('permissions', [
            'code' => 'inventory.stock.view',
            'module' => 'inventory',
            'module_id' => $module->id,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'core.permission.created']);
    }

    public function test_role_clone_copies_permissions_and_keeps_assignments_independent(): void
    {
        $administrator = $this->superAdministrator();
        $permission = Permission::factory()->create(['code' => 'inventory.products.view']);
        $source = Role::factory()->create();
        $source->permissions()->attach($permission);

        $response = $this->actingAs($administrator, 'sanctum')->postJson("/api/v1/roles/{$source->id}/clone", []);
        $response->assertCreated()->assertJsonPath('data.slug', Str::slug('Copy of '.$source->name));
        $cloneId = $response->json('data.id');

        $this->assertDatabaseHas('role_permissions', ['role_id' => $cloneId, 'permission_id' => $permission->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'core.role.cloned']);

        $this->actingAs($administrator, 'sanctum')->putJson("/api/v1/roles/{$cloneId}", ['permission_ids' => []])->assertOk();

        $this->assertDatabaseHas('role_permissions', ['role_id' => $source->id, 'permission_id' => $permission->id]);
        $this->assertDatabaseMissing('role_permissions', ['role_id' => $cloneId, 'permission_id' => $permission->id]);
    }

    public function test_bulk_role_assignments_can_be_added_and_removed_without_duplicate_pivots(): void
    {
        $administrator = $this->superAdministrator();
        $role = Role::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($administrator, 'sanctum')
            ->postJson("/api/v1/roles/{$role->id}/users", ['user_ids' => [$user->id]])
            ->assertOk();
        $this->assertDatabaseHas('user_roles', ['user_id' => $user->id, 'role_id' => $role->id]);

        $this->actingAs($administrator, 'sanctum')
            ->postJson("/api/v1/roles/{$role->id}/users", ['user_ids' => [$user->id]])
            ->assertOk();
        $this->assertDatabaseCount('user_roles', 2);

        $this->actingAs($administrator, 'sanctum')
            ->deleteJson("/api/v1/roles/{$role->id}/users", ['user_ids' => [$user->id]])
            ->assertOk();
        $this->assertDatabaseMissing('user_roles', ['user_id' => $user->id, 'role_id' => $role->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'core.role.users-removed']);
    }

    public function test_inactive_parent_module_prevents_child_permission_access(): void
    {
        $user = User::factory()->create();
        $parent = Module::query()->create(['name' => 'Finance', 'code' => 'finance', 'is_active' => false]);
        $child = Module::query()->create(['name' => 'Payroll', 'code' => 'finance.payroll', 'parent_id' => $parent->id]);
        $permission = Permission::factory()->create([
            'code' => 'finance.payroll.view',
            'module' => $child->code,
            'module_id' => $child->id,
        ]);
        $role = Role::factory()->create();
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->assertFalse($user->fresh()->hasPermissionTo('finance.payroll.view'));
    }

    public function test_inactive_role_cannot_grant_an_active_permission(): void
    {
        $user = User::factory()->create();
        $permission = Permission::factory()->create(['code' => 'sales.orders.view']);
        $role = Role::factory()->create(['is_active' => false]);
        $role->permissions()->attach($permission);
        $user->roles()->attach($role);

        $this->assertFalse($user->fresh()->hasPermissionTo('sales.orders.view'));
    }

    public function test_employee_id_search_returns_only_matching_server_paginated_users(): void
    {
        $administrator = $this->superAdministrator();
        User::factory()->create(['name' => 'Mina Employee', 'employee_id' => 'ATH-0042']);
        User::factory()->create(['name' => 'Other Employee', 'employee_id' => 'ATH-0100']);

        $this->actingAs($administrator, 'sanctum')
            ->getJson('/api/v1/users?search=ATH-0042&per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.employee_id', 'ATH-0042')
            ->assertJsonPath('meta.per_page', 1);
    }

    public function test_super_administrator_cannot_replace_its_own_access(): void
    {
        $administrator = $this->superAdministrator();

        $this->actingAs($administrator, 'sanctum')
            ->putJson("/api/v1/users/{$administrator->id}/access", [
                'role_ids' => [],
                'direct_permissions' => [],
            ])
            ->assertForbidden();
    }

    public function test_access_seeder_preserves_existing_role_edits_and_permission_assignments(): void
    {
        $this->seed(CoreAccessSeeder::class);
        $role = Role::query()->where('slug', 'erp-admin')->firstOrFail();
        $permission = Permission::query()->where('code', 'core.users.view')->firstOrFail();
        $role->permissions()->detach($permission);
        $role->update(['name' => 'Custom Admin Name']);

        $this->seed(CoreAccessSeeder::class);

        $this->assertSame('Custom Admin Name', $role->fresh()->name);
        $this->assertDatabaseMissing('role_permissions', ['role_id' => $role->id, 'permission_id' => $permission->id]);
    }

    private function superAdministrator(): User
    {
        $this->seed(CoreAccessSeeder::class);
        $user = User::factory()->create();
        $role = Role::query()->where('slug', 'erp-super-admin')->firstOrFail();
        $user->roles()->attach($role);

        return $user;
    }
}
