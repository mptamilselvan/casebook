<?php

namespace Tests\Feature;

use App\Enums\CaseMode;
use App\Models\Office;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\EmailLogin;
use App\Support\RoleAccess;
use App\Support\TeamDirectory;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seed(PermissionSeeder::class);
    }

    public function test_seeder_creates_roles_and_permission_options(): void
    {
        $this->assertSame(array_keys(Role::SLUGS), Role::query()->orderBy('id')->pluck('slug')->all());
        $actionCount = collect(Permission::ACTIONS)->flatten()->count();
        $this->assertSame($actionCount, Permission::query()->count());
        $this->assertEqualsCanonicalizing(
            array_keys(Permission::GROUPS),
            Permission::query()->distinct()->pluck('group')->all(),
        );

        foreach (Permission::ACTIONS as $group => $actions) {
            $this->assertSame(count($actions), Permission::query()->where('group', $group)->count());
            $this->assertEqualsCanonicalizing(
                $actions,
                Permission::query()->where('group', $group)->orderBy('id')->pluck('action')->all(),
            );
        }

        $this->assertSame($actionCount, Role::query()->where('slug', 'member')->first()->permissions()->count());
    }

    public function test_seeder_removes_permissions_not_configured_for_a_group(): void
    {
        Permission::query()->create([
            'group' => 'CASE',
            'action' => 'archive',
        ]);

        $this->seed(PermissionSeeder::class);

        $this->assertDatabaseMissing('permissions', [
            'group' => 'CASE',
            'action' => 'archive',
        ]);
    }

    public function test_signup_creates_owner_roles_and_assigns_admin_role(): void
    {
        Mail::fake();

        $result = EmailLogin::register('new-owner@casebook.test', 'password123');
        $owner = $result['user'];

        $this->assertSame(User::ROLE_ADMIN, $owner->role);
        $this->assertSame(
            TeamDirectory::ASSIGNABLE,
            Role::query()->where('owner_id', $owner->id)->orderBy('id')->pluck('slug')->all(),
        );
        $this->assertTrue(Schema::hasColumns('roles', ['owner_id']));
        $this->assertTrue(Schema::hasColumns('role_map', [
            'id',
            'joined_user_id',
            'joined_office_role',
            'permission_id',
            'group',
        ]));

        $member = User::factory()->create([
            'owner_id' => $owner->id,
            'role' => User::ROLE_MEMBER,
        ]);
        RoleAccess::flush();

        $this->assertTrue(RoleAccess::allows($member, 'CASE', 'view'));
    }

    public function test_legacy_owner_grants_are_copied_to_owner_roles(): void
    {
        $owner = User::factory()->create();
        $globalMember = Role::query()
            ->whereNull('owner_id')
            ->where('slug', User::ROLE_MEMBER)
            ->firstOrFail();
        $viewCase = Permission::query()
            ->where('group', 'CASE')
            ->where('action', 'view')
            ->firstOrFail();

        DB::table('owner_permission_sets')->insert([
            'owner_id' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('owner_role_permission')->insert([
            'owner_id' => $owner->id,
            'role_id' => $globalMember->id,
            'permission_id' => $viewCase->id,
        ]);

        TeamDirectory::ensurePermissionSet($owner);
        $memberRole = Role::query()
            ->where('owner_id', $owner->id)
            ->where('slug', User::ROLE_MEMBER)
            ->firstOrFail();
        $member = User::factory()->create([
            'owner_id' => $owner->id,
            'role' => User::ROLE_MEMBER,
        ]);
        RoleAccess::flush();

        $this->assertDatabaseHas('owner_role_permission', [
            'owner_id' => $owner->id,
            'role_id' => $memberRole->id,
            'permission_id' => $viewCase->id,
        ]);
        $this->assertTrue(RoleAccess::allows($member, 'CASE', 'view'));
        $this->assertFalse(RoleAccess::allows($member, 'CASE', 'edit'));
    }

    public function test_office_mode_uses_joined_office_role_map_for_case_access(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_ADMIN]);
        TeamDirectory::ensurePermissionSet($owner);
        $office = Office::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Permission Boundary Desk',
        ]);
        $member = User::factory()->create([
            'owner_id' => $owner->id,
            'role' => User::ROLE_MEMBER,
            'joined_office_id' => $office->id,
            'joined_office_role' => User::ROLE_MEMBER,
        ]);
        $casePermissions = Permission::query()
            ->where('group', 'CASE')
            ->whereIn('action', ['view', 'create'])
            ->pluck('id');

        DB::table('role_map')
            ->where('joined_user_id', $owner->id)
            ->where('joined_office_role', User::ROLE_MEMBER)
            ->whereIn('permission_id', $casePermissions)
            ->delete();
        RoleAccess::flush();

        $this->actingAs($member)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->get(route('cases.index'))
            ->assertOk()
            ->assertViewHas('can', fn (array $can): bool => $can['CASE']['view'] && $can['CASE']['create']);

        RoleAccess::flush();

        $this->actingAs($member)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('cases.index'))
            ->assertOk()
            ->assertViewHas('can', fn (array $can): bool => ! $can['CASE']['view'] && ! $can['CASE']['create']);
    }

    public function test_superadmin_can_assign_any_user_to_any_role(): void
    {
        $superadmin = User::factory()->create([
            'email' => 'root@casebook.test',
            'role' => User::ROLE_SUPERADMIN,
        ]);
        $advocate = User::factory()->create([
            'email' => 'advocate@casebook.test',
            'role' => User::ROLE_MEMBER,
        ]);

        $this->actingAs($superadmin)
            ->get(route('admin.roles.index'))
            ->assertOk()
            ->assertSee('advocate@casebook.test')
            ->assertSee('Co-admin')
            ->assertDontSee('root@casebook.test')
            ->assertDontSee('value="superadmin"', false);

        $this->actingAs($superadmin)
            ->put(route('admin.roles.update', $advocate), ['role' => User::ROLE_CO_ADMIN])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(User::ROLE_CO_ADMIN, $advocate->fresh()->role);

        $this->actingAs($superadmin)
            ->from(route('admin.roles.index'))
            ->put(route('admin.roles.update', $superadmin), ['role' => User::ROLE_MEMBER])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasErrors('role');

        $this->assertTrue($superadmin->fresh()->isSuperAdmin());

        $this->actingAs($superadmin)
            ->from(route('admin.roles.index'))
            ->put(route('admin.roles.update', $advocate), ['role' => User::ROLE_SUPERADMIN])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHasErrors('role');

        $this->assertSame(User::ROLE_CO_ADMIN, $advocate->fresh()->role);
    }

    public function test_a_normal_role_cannot_open_the_admin_role_pages(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.roles.index'))
            ->assertRedirect(route('admin.login'));

        $this->actingAs($admin)
            ->get(route('admin.permissions.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_superadmin_can_save_permission_options(): void
    {
        $superadmin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $member = Role::query()->where('slug', User::ROLE_MEMBER)->first();
        $superadminRole = Role::query()->where('slug', User::ROLE_SUPERADMIN)->first();
        $viewCase = Permission::query()->where('group', 'CASE')->where('action', 'view')->first();

        $this->actingAs($superadmin)
            ->get(route('admin.permissions.index'))
            ->assertOk()
            ->assertSee('Pin case')
            ->assertSee('Star case')
            ->assertDontSee('Members')
            ->assertDontSee('Save permissions')
            ->assertDontSee('Co-admin');

        $this->actingAs($superadmin)
            ->put(route('admin.permissions.update'), [
                'role_id' => $member->id,
                'grants' => [$viewCase->id],
            ])
            ->assertRedirect(route('admin.permissions.index', ['role' => User::ROLE_MEMBER]))
            ->assertSessionHas('status', 'Member permissions saved.');

        $this->assertSame([$viewCase->id], $member->permissions()->pluck('permissions.id')->all());
        $this->assertSame(28, Role::query()->where('slug', User::ROLE_ADMIN)->first()->permissions()->count());

        $this->actingAs($superadmin)
            ->put(route('admin.permissions.update'), [
                'role_id' => $superadminRole->id,
                'grants' => [],
            ])
            ->assertRedirect(route('admin.permissions.index', ['role' => User::ROLE_SUPERADMIN]));

        $this->assertSame(28, $superadminRole->permissions()->count());
    }
}
