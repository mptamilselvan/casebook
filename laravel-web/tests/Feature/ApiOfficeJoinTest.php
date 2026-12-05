<?php

namespace Tests\Feature;

use App\Mail\OfficeJoinRequestMail;
use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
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
}
