<?php

namespace Tests\Feature;

use App\Mail\OfficeJoinRequestMail;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiOfficeJoinTest extends TestCase
{
    use RefreshDatabase;

    public function test_mobile_can_request_to_join_an_office_by_unique_id(): void
    {
        Mail::fake();
        Http::fake();

        $admin = User::factory()->create([
            'email' => 'admin@firm.test',
            'role' => User::ROLE_ADMIN,
        ]);
        $office = Office::query()->create([
            'owner_id' => $admin->id,
            'name' => 'Join Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
        ]);
        $joiner = User::factory()->create([
            'email' => 'joiner@firm.test',
        ]);
        $token = $joiner->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/offices/join-request', [
                'email' => $joiner->email,
                'office_unique_id' => strtolower((string) $office->office_unique_id),
            ])
            ->assertOk()
            ->assertJsonPath('status', 'Join request sent.');

        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => false],
        ], $office->fresh()->members);

        Mail::assertSent(OfficeJoinRequestMail::class);

        Sanctum::actingAs($admin);
        $this->postJson('/api/offices/'.$office->id.'/approve-join/'.$joiner->id)
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $this->assertSame($office->id, $joiner->fresh()->joined_office_id);
        $this->assertSame('member', $joiner->fresh()->joined_office_role);
    }

    public function test_mobile_join_request_rejects_unknown_office_ids(): void
    {
        $joiner = User::factory()->create([
            'email' => 'joiner@firm.test',
        ]);
        $token = $joiner->createToken('mobile')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/offices/join-request', [
                'email' => $joiner->email,
                'office_unique_id' => 'NOTREALID1',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('office_unique_id');
    }

    public function test_join_request_for_existing_member_only_updates_joined_office_id(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@firm.test',
            'role' => User::ROLE_ADMIN,
        ]);
        $office = Office::query()->create([
            'owner_id' => $admin->id,
            'name' => 'Existing Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [
                ['user_id' => 0, 'approved' => true],
            ],
        ]);
        $member = User::factory()->create([
            'email' => 'member@firm.test',
        ]);
        $office->forceFill([
            'members' => [
                ['user_id' => $member->id, 'approved' => true],
            ],
        ])->save();

        $this->assertNull($member->fresh()->joined_office_id);

        Sanctum::actingAs($member);
        $this->postJson('/api/offices/join-request', [
            'email' => $member->email,
            'office_unique_id' => $office->office_unique_id,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'You already belong to this office.')
            ->assertJsonPath('joined_office_id', $office->id);

        $this->assertSame($office->id, $member->fresh()->joined_office_id);
        $this->assertSame('member', $member->fresh()->joined_office_role);
        $this->assertSame([
            ['user_id' => $member->id, 'approved' => true],
        ], $office->fresh()->members);
    }

    public function test_office_owner_join_request_sets_joined_office_role_admin(): void
    {
        $owner = User::factory()->create([
            'email' => 'owner@firm.test',
            'role' => User::ROLE_ADMIN,
        ]);
        $office = Office::query()->create([
            'owner_id' => $owner->id,
            'name' => 'Owner Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
        ]);

        $this->assertNull($owner->fresh()->joined_office_id);
        $this->assertNull($owner->fresh()->joined_office_role);

        Sanctum::actingAs($owner);
        $this->postJson('/api/offices/join-request', [
            'email' => $owner->email,
            'office_unique_id' => $office->office_unique_id,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'You already belong to this office.')
            ->assertJsonPath('joined_office_id', $office->id)
            ->assertJsonPath('joined_office_role', User::ROLE_ADMIN);

        $this->assertSame($office->id, $owner->fresh()->joined_office_id);
        $this->assertSame(User::ROLE_ADMIN, $owner->fresh()->joined_office_role);
    }
}
