<?php

namespace Tests\Feature;

use App\Enums\CaseMode;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfficeRolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
    }

    public function test_office_owner_can_edit_and_clear_role_map_permissions(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $office = Office::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Permission Desk',
        ]);
        $permission = Permission::query()
            ->where('group', 'CASE')
            ->where('action', 'view')
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('offices.roles', $office))
            ->assertOk()
            ->assertSee('Save permissions')
            ->assertSee('accent-emerald-600')
            ->assertSee('Member');

        $role = Role::query()
            ->where('owner_id', $owner->id)
            ->where('slug', User::ROLE_MEMBER)
            ->firstOrFail();

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->put(route('offices.roles.permissions', $office), [
                'role' => $role->slug,
                'permissions' => [$permission->id],
            ])
            ->assertRedirect(route('offices.roles', [
                'office' => $office->id,
                'role' => $role->slug,
            ]));

        $this->assertDatabaseHas('role_map', [
            'joined_user_id' => $owner->id,
            'joined_office_role' => $role->slug,
            'permission_id' => $permission->id,
            'group' => 'CASE',
        ]);

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->put(route('offices.roles.permissions', $office), [
                'role' => $role->slug,
            ])
            ->assertRedirect();

        $this->assertDatabaseMissing('role_map', [
            'joined_user_id' => $owner->id,
            'joined_office_role' => $role->slug,
            'permission_id' => $permission->id,
        ]);

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('offices.roles', ['office' => $office->id, 'role' => $role->slug]))
            ->assertOk()
            ->assertViewHas('enabledPermissionIds', fn ($ids) => $ids->isEmpty());
    }

    public function test_non_owner_cannot_update_office_role_permissions(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $otherUser = User::factory()->create();
        $office = Office::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Protected Desk',
        ]);

        $this->actingAs($otherUser)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->put(route('offices.roles.permissions', $office), [
                'role' => User::ROLE_MEMBER,
                'permissions' => [],
            ])
            ->assertForbidden();
    }

    public function test_api_office_detail_includes_owner_role_map_options(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $office = Office::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Mobile Roles Desk',
        ]);

        Sanctum::actingAs($owner);
        $this->getJson('/api/offices/'.$office->id)
            ->assertOk()
            ->assertJsonPath('can_manage_role_permissions', true)
            ->assertJsonFragment([
                'slug' => User::ROLE_MEMBER,
                'name' => 'Member',
            ])
            ->assertJsonFragment([
                'group' => 'CASE',
                'action' => 'view',
            ]);

        $permission = Permission::query()
            ->where('group', 'CASE')
            ->where('action', 'view')
            ->firstOrFail();
        $this->putJson('/api/offices/'.$office->id.'/roles/permissions', [
            'role' => User::ROLE_MEMBER,
            'permissions' => [$permission->id],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'saved')
            ->assertJsonPath('role_permission_map.member.0', $permission->id);
    }
}
