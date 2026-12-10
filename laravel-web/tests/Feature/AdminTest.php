<?php

namespace Tests\Feature;

use App\Models\District;
use App\Models\Setting;
use App\Models\State;
use App\Models\User;
use App\Models\UserUsage;
use Database\Seeders\SuperAdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_admin_login_requires_email_and_password_before_authentication(): void
    {
        $this->get(route('admin.login'))
            ->assertOk()
            ->assertSee('Superadmin sign in')
            ->assertSee('Email')
            ->assertSee('Password');

        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), [
                'email' => 'not-an-email',
                'password' => '',
            ])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors(['email', 'password']);

        $this->assertGuest();
    }

    public function test_only_a_superadmin_can_open_the_dashboard(): void
    {
        $this->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));

        $member = User::factory()->create([
            'email' => 'advocate@casebook.test',
            'password' => 'password',
            'role' => User::ROLE_MEMBER,
        ]);

        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), [
                'email' => $member->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $admin = User::factory()->create([
            'email' => 'office@casebook.test',
            'password' => 'password',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->from(route('admin.login'))
            ->post(route('admin.login.store'), [
                'email' => $admin->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('admin.login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $superadmin = User::factory()->create([
            'name' => 'superadmin',
            'email' => 'admin@casebook.test',
            'password' => 'password',
            'role' => User::ROLE_SUPERADMIN,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => 'Admin@Casebook.test',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->post(route('admin.login.store'), [
            'email' => 'Admin@Casebook.test',
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($superadmin);
        $this->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Hello, superadmin')
            ->assertSee('Users Management')
            ->assertSee('Roles')
            ->assertSee('Permissions')
            ->assertSee('Users')
            ->assertSee('Cases')
            ->assertSee('Storage used')
            ->assertSee('0 B')
            ->assertSee('Settings');
    }

    public function test_dashboard_totals_case_storage_from_users(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $member = User::factory()->create();
        UserUsage::query()->create([
            'user_id' => $member->id,
            'storage_bytes' => 1610612736,
            'cases_count' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('1.50 GB');
    }

    public function test_dashboard_shows_megabytes_below_one_gigabyte(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $member = User::factory()->create();
        UserUsage::query()->create([
            'user_id' => $member->id,
            'storage_bytes' => 4 * 1048576,
            'cases_count' => 1,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('4.0 MB');
    }

    public function test_superadmin_can_set_the_storage_limit(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);

        $this->actingAs($admin)
            ->get(route('admin.settings.edit'))
            ->assertOk()
            ->assertSee('Maximum storage (GB)')
            ->assertSee('0 B');

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), ['max_storage_gb' => 25])
            ->assertRedirect(route('admin.settings.edit'))
            ->assertSessionHas('status');

        $this->assertSame(25, Setting::maxStorageGb());

        $this->actingAs($admin)
            ->put(route('admin.settings.update'), ['max_storage_gb' => ''])
            ->assertRedirect(route('admin.settings.edit'));

        $this->assertNull(Setting::maxStorageGb());
    }

    public function test_superadmin_cannot_use_the_app_sign_in(): void
    {
        $superadmin = User::factory()->create([
            'email' => 'admin@casebook.test',
            'role' => User::ROLE_SUPERADMIN,
            'password' => 'password',
        ]);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $superadmin->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->postJson('/api/login', [
            'email' => $superadmin->email,
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_app_roles_can_sign_in_with_password(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_CO_ADMIN, User::ROLE_ELDER, User::ROLE_MEMBER] as $role) {
            $user = User::factory()->create([
                'email' => $role.'@casebook.test',
                'role' => $role,
                'password' => 'password',
            ]);

            $this->post(route('login.store'), [
                'email' => $user->email,
                'password' => 'password',
            ])->assertRedirect(route('cases.index'));

            $this->assertAuthenticatedAs($user);
            auth()->logout();
        }
    }

    public function test_superadmin_seeder_creates_the_superadmin_account(): void
    {
        $this->seed(SuperAdminUserSeeder::class);

        $admin = User::query()->where('email', SuperAdminUserSeeder::EMAIL)->first();

        $this->assertNotNull($admin);
        $this->assertSame('superadmin', $admin->name);
        $this->assertTrue($admin->isSuperAdmin());
        $this->assertTrue($admin->hasVerifiedEmail());

        $this->post(route('admin.login.store'), [
            'email' => SuperAdminUserSeeder::EMAIL,
            'password' => 'password',
        ])->assertRedirect(route('admin.dashboard'));
    }

    public function test_superadmin_can_search_create_update_and_delete_states(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        State::query()->create(['name' => 'Karnataka']);
        State::query()->create(['name' => 'Kerala']);

        $this->actingAs($admin)
            ->get(route('admin.states.index', ['search' => 'Karna']))
            ->assertOk()
            ->assertSee('Karnataka')
            ->assertDontSee('Kerala')
            ->assertSee('Add state')
            ->assertSee('Court Management')
            ->assertSee('State Management')
            ->assertSee('City Management')
            ->assertSee('District Management')
            ->assertSee('Area Management');

        $this->post(route('admin.states.store'), ['name' => 'Goa'])
            ->assertRedirect()
            ->assertSessionHas('status', 'State added.');

        $state = State::query()->where('name', 'Goa')->firstOrFail();
        $this->put(route('admin.states.update', $state), ['name' => 'Goa North'])
            ->assertRedirect()
            ->assertSessionHas('status', 'State updated.');

        $state->refresh();
        $this->delete(route('admin.states.destroy', $state))
            ->assertRedirect()
            ->assertSessionHas('status', 'State deleted.');

        $this->assertDatabaseMissing('states', ['id' => $state->id]);
    }

    public function test_state_search_results_are_paginated(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        foreach (range(1, 11) as $number) {
            State::query()->create(['name' => 'State '.$number]);
        }

        $this->actingAs($admin)
            ->get(route('admin.states.index', ['search' => 'State']))
            ->assertOk()
            ->assertSee('Page 1 of 2')
            ->assertSee('search=State');
    }

    public function test_state_with_districts_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPERADMIN]);
        $state = State::query()->create(['name' => 'Karnataka']);
        District::query()->create([
            'state_id' => $state->id,
            'name' => 'Bengaluru',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.states.destroy', $state))
            ->assertRedirect()
            ->assertSessionHasErrors('state');

        $this->assertDatabaseHas('states', ['id' => $state->id]);
    }
}
