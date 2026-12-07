<?php

namespace Tests\Feature;

use App\Enums\CaseMode;
use App\Models\CourtCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApprovedShareVisibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_allowed_user_sees_shared_case_in_list(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'sharee@example.com']);

        $case = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Shared Title',
            'case_number' => 'S 1',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Share vs. Owner',
            'mode' => CaseMode::Personal->value,
            'allowed_users' => [
                ['email' => 'sharee@example.com', 'approved' => true],
            ],
        ]);

        $this->actingAs($invitee)
            ->withSession(['case_mode' => CaseMode::Personal->value]);

        $this->assertSame([$case->id], CourtCase::query()->pluck('id')->all());

        $this->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('Shared Title', false)
            ->assertSee('Shared case', false);
    }

    public function test_unapproved_allowed_user_does_not_see_shared_case(): void
    {
        $owner = User::factory()->create();
        $invitee = User::factory()->create(['email' => 'pending@example.com']);

        CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Hidden Title',
            'case_number' => 'S 2',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Hidden vs. Owner',
            'mode' => CaseMode::Personal->value,
            'allowed_users' => [
                ['email' => 'pending@example.com', 'approved' => false],
            ],
        ]);

        $this->actingAs($invitee)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertDontSee('Hidden Title', false);
    }
}
