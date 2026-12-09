<?php

namespace Tests\Feature;

use App\Enums\CaseMode;
use App\Mail\CloneCase;
use App\Models\CaseCloneInvite;
use App\Models\CourtCase;
use App\Models\Office;
use App\Models\User;
use App\Support\Casebook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class CaseCloneTest extends TestCase
{
    use RefreshDatabase;

    public function test_clone_request_requires_joined_office(): void
    {
        Mail::fake();

        $owner = User::factory()->create();
        $requester = User::factory()->create();

        $case = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Source Case',
            'case_number' => 'C 1',
            'case_year' => '2026',
            'case_unique_id' => 'CLONEID001',
            'court' => 'Madras High Court',
            'mode' => CaseMode::Personal->value,
        ]);

        $this->actingAs($requester)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->post(route('cases.clone.store'), [
                'case_unique_id' => $case->case_unique_id,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('case_unique_id');

        Mail::assertNothingSent();
        $this->assertDatabaseCount('case_clone_invites', 0);
    }

    public function test_clone_request_sends_mail_and_notification(): void
    {
        Mail::fake();

        $owner = User::factory()->create(['email' => 'owner@example.com']);
        $requester = User::factory()->create(['name' => 'Clone Seeker']);
        $office = Office::query()->create([
            'owner_id' => $requester->id,
            'name' => 'Clone Office',
            'office_unique_id' => 'OFFCLONE1',
        ]);
        $requester->forceFill(['joined_office_id' => $office->id])->save();

        $case = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Source Case',
            'case_number' => 'C 2',
            'case_year' => '2026',
            'case_unique_id' => 'CLONEID002',
            'court' => 'Madras High Court',
            'mode' => CaseMode::Personal->value,
        ]);

        $this->actingAs($requester)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->post(route('cases.clone.store'), [
                'case_unique_id' => $case->case_unique_id,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        Mail::assertSent(CloneCase::class, function (CloneCase $mail) use ($owner) {
            return $mail->hasTo($owner->email);
        });

        $this->assertDatabaseHas('case_clone_invites', [
            'case_id' => $case->id,
            'requester_id' => $requester->id,
            'owner_id' => $owner->id,
            'approved_at' => null,
        ]);

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('Clone request', false);
    }

    public function test_approve_clone_copies_case_details_and_documents(): void
    {
        Storage::fake(Casebook::FILE_DISK);
        Mail::fake();

        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $office = Office::query()->create([
            'owner_id' => $requester->id,
            'name' => 'Clone Office',
            'office_unique_id' => 'OFFCLONE2',
        ]);
        $requester->forceFill(['joined_office_id' => $office->id])->save();

        $source = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Original Title',
            'case_number' => 'C 3',
            'case_year' => '2026',
            'case_unique_id' => 'CLONEID003',
            'court' => 'Madras High Court',
            'parties_label' => 'A vs B',
            'tasks' => 'Do something',
            'mode' => CaseMode::Personal->value,
            'allowed_users' => [
                ['email' => 'other@example.com', 'approved' => true],
            ],
            'office_id' => '99',
        ]);

        $source->caseParties()->create([
            'side' => 1,
            'name' => 'Alice',
            'sort_order' => 0,
        ]);
        $source->caseParties()->create([
            'side' => 2,
            'name' => 'Bob',
            'sort_order' => 0,
        ]);

        $path = 'documents/source.pdf';
        Storage::disk(Casebook::FILE_DISK)->put($path, 'pdf-bytes');
        $source->documents()->create([
            'name' => 'Petition.pdf',
            'folder' => 'Filings',
            'size' => '9 B',
            'bytes' => 9,
            'file_path' => $path,
        ]);

        $invite = CaseCloneInvite::notifyClone($source, $requester, $owner);

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->post(route('cases.approveClonePost', $invite))
            ->assertRedirect();

        $invite->refresh();
        $this->assertNotNull($invite->approved_at);
        $this->assertNotNull($invite->cloned_case_id);

        $cloned = CourtCase::withoutGlobalScopes()->findOrFail($invite->cloned_case_id);
        $this->assertSame($requester->id, (int) $cloned->user_id);
        $this->assertSame((string) $office->id, (string) $cloned->office_id);
        $this->assertSame([], $cloned->allowed_users ?? []);
        $this->assertSame('Original Title', $cloned->title);
        $this->assertSame('A vs B', $cloned->parties_label);
        $this->assertSame('Do something', $cloned->tasks);
        $this->assertSame(CaseMode::Office->value, $cloned->mode);
        $this->assertNotSame($source->case_unique_id, $cloned->case_unique_id);

        $this->assertSame(
            ['Alice', 'Bob'],
            $cloned->caseParties()->withoutGlobalScopes()->orderBy('side')->pluck('name')->all(),
        );
        $this->assertSame(1, $cloned->documents()->withoutGlobalScopes()->count());
        $document = $cloned->documents()->withoutGlobalScopes()->first();
        $this->assertSame('Petition.pdf', $document->name);
        $this->assertNotSame($path, $document->file_path);
        Storage::disk(Casebook::FILE_DISK)->assertExists($document->file_path);
    }

    public function test_signed_approve_clone_url_shows_confirm_and_does_not_clone_until_post(): void
    {
        Storage::fake(Casebook::FILE_DISK);

        $owner = User::factory()->create();
        $requester = User::factory()->create(['name' => 'Clone Seeker']);
        $office = Office::query()->create([
            'owner_id' => $requester->id,
            'name' => 'Clone Office',
            'office_unique_id' => 'OFFCLONE3',
        ]);
        $requester->forceFill(['joined_office_id' => $office->id])->save();

        $source = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Mail Case',
            'case_number' => 'C 4',
            'case_year' => '2026',
            'case_unique_id' => 'CLONEID004',
            'court' => 'Madras High Court',
            'mode' => CaseMode::Personal->value,
        ]);

        $invite = CaseCloneInvite::notifyClone($source, $requester, $owner);
        $url = URL::temporarySignedRoute(
            'cases.approveClone',
            now()->addDay(),
            ['invite' => $invite->id],
        );

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->get($url)
            ->assertOk()
            ->assertSee('Approve case clone', false)
            ->assertSee('Clone Seeker', false);

        $this->assertNull($invite->fresh()->cloned_case_id);
        $this->assertNull($invite->fresh()->approved_at);

        $this->actingAs($owner)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->post(route('cases.approveClonePost', $invite))
            ->assertRedirect();

        $this->assertNotNull($invite->fresh()->cloned_case_id);
    }

    public function test_clone_request_does_not_create_case_until_approved(): void
    {
        Mail::fake();

        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $office = Office::query()->create([
            'owner_id' => $requester->id,
            'name' => 'Clone Office',
            'office_unique_id' => 'OFFCLONE5',
        ]);
        $requester->forceFill(['joined_office_id' => $office->id])->save();

        $source = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Pending Case',
            'case_number' => 'C 6',
            'case_year' => '2026',
            'case_unique_id' => 'CLONEID006',
            'court' => 'Madras High Court',
            'mode' => CaseMode::Personal->value,
        ]);

        $before = CourtCase::withoutGlobalScopes()->count();

        $this->actingAs($requester)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->post(route('cases.clone.store'), [
                'case_unique_id' => $source->case_unique_id,
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame($before, CourtCase::withoutGlobalScopes()->count());
        $this->assertDatabaseHas('case_clone_invites', [
            'case_id' => $source->id,
            'requester_id' => $requester->id,
            'approved_at' => null,
            'cloned_case_id' => null,
        ]);
    }

    public function test_api_clone_request_and_approve(): void
    {
        Storage::fake(Casebook::FILE_DISK);
        Mail::fake();

        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $office = Office::query()->create([
            'owner_id' => $requester->id,
            'name' => 'Clone Office',
            'office_unique_id' => 'OFFCLONE4',
        ]);
        $requester->forceFill(['joined_office_id' => $office->id])->save();

        $source = CourtCase::withoutGlobalScopes()->create([
            'user_id' => $owner->id,
            'title' => 'Api Case',
            'case_number' => 'C 5',
            'case_year' => '2026',
            'case_unique_id' => 'CLONEID005',
            'court' => 'Madras High Court',
            'mode' => CaseMode::Personal->value,
        ]);

        $this->actingAs($requester, 'sanctum')
            ->withHeader('X-Case-Mode', CaseMode::Office->value)
            ->postJson('/api/cases/clone', [
                'case_unique_id' => $source->case_unique_id,
            ])
            ->assertOk()
            ->assertJsonPath('status', 'sent');

        $invite = CaseCloneInvite::query()->where('case_id', $source->id)->firstOrFail();

        $this->actingAs($owner, 'sanctum')
            ->postJson('/api/cases/clone-invites/'.$invite->id.'/approve')
            ->assertOk()
            ->assertJsonPath('status', 'approved');

        $cloned = CourtCase::withoutGlobalScopes()->findOrFail($invite->fresh()->cloned_case_id);
        $this->assertSame($requester->id, (int) $cloned->user_id);
        $this->assertSame((string) $office->id, (string) $cloned->office_id);
    }
}
