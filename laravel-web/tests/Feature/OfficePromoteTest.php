<?php

namespace Tests\Feature;

use App\Enums\CaseMode;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfficePromoteTest extends TestCase
{
    use RefreshDatabase;

    public function test_office_admin_can_promote_joined_user(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create(['name' => 'Office Member']);
        $office = Office::query()->create([
            'owner_id' => $admin->id,
            'name' => 'Promote Desk',
            'members' => [
                ['user_id' => $member->id, 'approved' => true],
            ],
        ]);
        $admin->forceFill([
            'joined_office_id' => $office->id,
            'joined_office_role' => User::ROLE_ADMIN,
        ])->save();
        $member->forceFill([
            'joined_office_id' => $office->id,
            'joined_office_role' => User::ROLE_MEMBER,
        ])->save();

        $this->actingAs($admin)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('offices.roles', $office))
            ->assertOk()
            ->assertSee('Promote users', false)
            ->assertSee($member->email, false)
            ->assertViewHas('promoteUsers', function ($users) use ($admin, $member) {
                $ids = collect($users)->pluck('id');

                return $ids->contains($member->id) && ! $ids->contains($admin->id);
            });

        $this->actingAs($admin)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->post(route('offices.promote', $office), [
                'user_id' => $member->id,
                'role' => User::ROLE_ELDER,
            ])
            ->assertRedirect(route('offices.roles', $office))
            ->assertSessionHas('status');

        $this->assertSame(User::ROLE_ELDER, $member->fresh()->joined_office_role);
    }

    public function test_non_admin_cannot_promote_or_see_promote_box(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $office = Office::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Locked Desk',
            'members' => [
                ['user_id' => $member->id, 'approved' => true],
            ],
        ]);
        $member->forceFill([
            'joined_office_id' => $office->id,
            'joined_office_role' => User::ROLE_MEMBER,
        ])->save();

        $this->actingAs($member)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('offices.roles', $office))
            ->assertOk()
            ->assertDontSee('Promote users', false);

        $this->actingAs($member)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->post(route('offices.promote', $office), [
                'user_id' => $owner->id,
                'role' => User::ROLE_ADMIN,
            ])
            ->assertForbidden();
    }

    public function test_api_promote_updates_joined_office_role(): void
    {
        $admin = User::factory()->create();
        $member = User::factory()->create();
        $office = Office::query()->create([
            'owner_id' => $admin->id,
            'name' => 'API Promote Desk',
            'members' => [
                ['user_id' => $member->id, 'approved' => true],
            ],
        ]);
        $admin->forceFill([
            'joined_office_id' => $office->id,
            'joined_office_role' => User::ROLE_ADMIN,
        ])->save();
        $member->forceFill([
            'joined_office_id' => $office->id,
            'joined_office_role' => User::ROLE_MEMBER,
        ])->save();

        Sanctum::actingAs($admin);
        $this->withHeader('X-Case-Mode', CaseMode::Office->value)
            ->postJson('/api/offices/'.$office->id.'/promote', [
                'user_id' => $member->id,
                'role' => User::ROLE_CO_ADMIN,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'promoted')
            ->assertJsonPath('joined_office_role', User::ROLE_CO_ADMIN)
            ->assertJsonPath('can_promote', true);

        $this->assertSame(User::ROLE_CO_ADMIN, $member->fresh()->joined_office_role);
    }
}
