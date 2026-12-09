<?php

namespace Tests\Feature;

use App\Enums\CaseMode;
use App\Mail\InviteToOffice;
use App\Mail\ShareCase;
use App\Models\Area;
use App\Models\CaseShareInvite;
use App\Models\CaseType;
use App\Models\Court;
use App\Models\CourtCase;
use App\Models\Office;
use App\Models\District;
use App\Models\State;
use App\Models\User;
use App\Support\Casebook;
use App\Support\IndiaLocations;
use Database\Seeders\CaseTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CasebookTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->user = User::factory()->create();
        $this->actingAs($this->user);
    }

    public function test_casebook_page_loads(): void
    {
        $this->get('/')->assertOk()->assertSee('Case Book')->assertSee('New Case')->assertSee('id="new-case-hearing"', false)
            ->assertSee('id="new-case-phone"', false)
            ->assertSee('Offices')
            ->assertSee('id="new-case-type-other"', false)
            ->assertSee('id="new-case-high-court"', false)
            ->assertSeeInOrder(['id="new-case-court-type"', 'id="new-case-type"', 'id="new-case-state"'], false)
            ->assertDontSee('id="new-case-office"', false)
            ->assertSee('High court')
            ->assertSee('id="new-case-high-district"', false);
    }

    public function test_advocate_can_create_a_case_with_parties(): void
    {
        $this->seed(CaseTypeSeeder::class);
        $type = CaseType::query()->where('code', 'W.P.')->where('court_type', 'high')->firstOrFail();

        $response = $this->post(route('cases.store'), [
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court' => 'Madras High Court',
            'case_type_id' => $type->id,
            'court_type' => 'high',
            'client_phone' => '9876543210',
            'case_number' => 'O.S. 10',
            'case_year' => '2026',
            'next_hearing' => '2026-12-01',
            'party1_role' => 'Plaintiff',
            'party2_role' => 'Defendant',
            'petitioners' => ['Ramesh Kumar'],
            'respondents' => ['State of TN'],
            'counsel' => ['Ramesh Kumar', 'Not a party'],
            'filter' => 'All Cases',
            'tab' => 'Timeline',
        ]);

        $case = CourtCase::query()->first();

        $response->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
            'case' => $case->id,
        ]));

        $this->assertDatabaseHas('cases', [
            'title' => 'O.S. 10/2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Ramesh Kumar vs. State of TN',
            'state' => 'Tamil Nadu',
        ]);
        $this->assertSame('2026-12-01', $case->next_hearing->toDateString());
        $this->assertSame($type->id, $case->case_type_id);
        $this->assertSame('high', $case->court_type);
        $this->assertSame('9876543210', $case->client_phone);
        $this->assertMatchesRegularExpression('/^OS102026[A-Z0-9]{6}$/', (string) $case->case_unique_id);
        $this->assertDoesNotMatchRegularExpression('/[^A-Za-z0-9]/', (string) $case->case_unique_id);
        $this->assertSame(62, CaseType::query()->count());
        $this->assertDatabaseCount('case_parties', 2);
        $this->assertSame(['Ramesh Kumar'], $case->fresh()->counsel);

        $this->get(route('cases.index', ['filter' => 'All', 'case' => $case->id]))
            ->assertOk()
            ->assertSee('Counsel')
            ->assertSee('Share')
            ->assertSee($case->case_unique_id)
            ->assertDontSee('>People</p>', false)
            ->assertSee('Ramesh Kumar vs. State of TN')
            ->assertSee('9876543210')
            ->assertSeeInOrder(['W.P.', 'O.S. 10/2026'], false)
            ->assertSee('Madras High Court')
            ->assertSee('Ramesh Kumar')
            ->assertDontSee('Not a party');

        $this->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('District court')
            ->assertSee('High court')
            ->assertSee('Supreme court')
            ->assertSee('Madras High Court')
            ->assertSeeInOrder(['W.P.', 'O.S. 10/2026'], false);

        $this->get(route('cases.index', ['filter' => 'High court']))
            ->assertOk()
            ->assertSeeInOrder(['W.P.', 'O.S. 10/2026'], false)
            ->assertSee('Madras High Court');

        $this->get(route('cases.index', ['filter' => 'District court']))
            ->assertOk()
            ->assertDontSee('O.S. 10/2026');
    }

    public function test_a_supreme_court_case_skips_location(): void
    {
        $response = $this->post(route('cases.store'), [
            'court_type' => 'supreme',
            'court' => Casebook::SUPREME_COURT,
            'area' => 'New Delhi',
            'client_phone' => '9000000000',
            'case_number' => 'SLP 1',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ]);

        $case = CourtCase::query()->where('title', 'SLP 1/2026')->first();

        $response->assertRedirect();
        $this->assertNotNull($case);
        $this->assertSame('supreme', $case->court_type);
        $this->assertSame(Casebook::SUPREME_COURT, $case->court);
        $this->assertNull($case->state);
        $this->assertNull($case->district);
        $this->assertSame('New Delhi', $case->area);
        $this->assertSame('9000000000', $case->client_phone);

        $this->get(route('cases.index', ['filter' => 'All', 'case' => $case->id, 'new' => 1]))
            ->assertOk()
            ->assertSee('id="new-case-supreme-area"', false);

        $this->post(route('cases.store'), [
            'court_type' => 'supreme',
            'court' => 'Supreme Court Bench',
            'case_number' => 'SLP 2',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ])->assertRedirect();

        $named = CourtCase::query()->where('title', 'SLP 2/2026')->first();
        $this->assertSame('Supreme Court Bench', $named->court);
        $this->assertNull($named->state);
        $this->assertNull($named->area);
    }

    public function test_a_high_court_case_hides_area_and_court(): void
    {
        $this->post(route('cases.store'), [
            'court_type' => 'high',
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'area' => 'Egmore',
            'case_number' => 'AS 9',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ])->assertRedirect();

        $case = CourtCase::query()->where('title', 'AS 9/2026')->first();
        $this->assertNotNull($case);
        $this->assertSame('high', $case->court_type);
        $this->assertSame('Tamil Nadu', $case->state);
        $this->assertSame('Chennai', $case->district);
        $this->assertNull($case->area);
        $this->assertSame('Tamil Nadu High Court', $case->court);

        $this->post(route('cases.store'), [
            'court_type' => 'high',
            'state' => 'Tamil Nadu',
            'district' => 'Madurai',
            'court' => 'Madurai Bench',
            'case_number' => 'AS 11',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ])->assertRedirect();
        $this->assertSame('Madurai Bench', CourtCase::query()->where('case_number', 'AS 11')->firstOrFail()->court);

        $this->post(route('cases.store'), [
            'court_type' => 'high',
            'state' => 'Kerala',
            'district' => 'Ernakulam',
            'court' => 'Kerala High Court',
            'case_number' => 'AS 12',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ])->assertRedirect();
        $kerala = CourtCase::query()->where('case_number', 'AS 12')->firstOrFail();
        $this->assertSame('Kerala', $kerala->state);
        $this->assertNull($kerala->district);
        $this->assertSame('Kerala High Court', $kerala->court);
    }

    public function test_an_other_case_type_is_stored_for_its_court(): void
    {
        $payload = [
            'court_type' => 'district',
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court' => 'City Civil Court',
            'case_type_other' => 'C.M.P.',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ];

        $this->post(route('cases.store'), [...$payload, 'case_number' => 'CMP 1'])->assertRedirect();
        $type = CaseType::query()->where('code', 'C.M.P.')->where('court_type', 'district')->firstOrFail();
        $this->assertSame('C.M.P.', $type->name);
        $this->assertSame('Other', $type->category);
        $this->assertSame($type->id, CourtCase::query()->where('case_number', 'CMP 1')->firstOrFail()->case_type_id);

        $this->post(route('cases.store'), [...$payload, 'case_number' => 'CMP 2'])->assertRedirect();
        $this->assertSame(1, CaseType::query()->where('code', 'C.M.P.')->where('court_type', 'district')->count());
        $this->assertSame($type->id, CourtCase::query()->where('case_number', 'CMP 2')->firstOrFail()->case_type_id);
    }

    public function test_sharing_a_case_sends_its_unique_id(): void
    {
        config([
            'services.onesignal.app_id' => 'app-id',
            'services.onesignal.rest_api_key' => 'rest-key',
        ]);
        Mail::fake();
        Http::fake([
            'https://api.onesignal.com/*' => Http::response(['id' => 'notification-1'], 200),
        ]);
        $invitee = User::factory()->create(['email' => 'testuser@example.com']);
        $case = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'O.S. 12/2026',
            'case_number' => 'O.S. 12',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'A vs. B',
        ]);

        $this->assertMatchesRegularExpression('/^OS122026[A-Z0-9]{6}$/', (string) $case->case_unique_id);
        $marked = Casebook::caseUniqueId('A & B / 12\\3', '2026');
        $this->assertMatchesRegularExpression('/^AB1232026[A-Z0-9]{6}$/', $marked);
        $this->assertDoesNotMatchRegularExpression('/[^A-Za-z0-9]/', $marked);

        $officeOwner = User::factory()->create(['email' => 'office.owner@example.com']);
        $shareOffice = Office::query()->create([
            'owner_id' => $officeOwner->id,
            'name' => 'Share Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', (string) $shareOffice->office_unique_id);
        $this->post(route('cases.share', $case), [
            'mode' => CaseMode::Office->value,
            'office_id' => $shareOffice->office_unique_id,
        ])->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
            'case' => $case->id,
        ]))->assertSessionHas('status', 'Office share request sent.');

        $case->refresh();
        $this->assertNull($case->office_id);
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => false,
                'office_ids' => [$shareOffice->id],
            ],
        ], $case->allowed_users);
        Mail::assertSent(ShareCase::class, function (ShareCase $mail) use ($case, $shareOffice) {
            return $mail->hasTo('office.owner@example.com')
                && $mail->officeName === 'Share Desk'
                && str_contains($mail->render(), (string) $case->case_unique_id)
                && str_contains($mail->render(), 'Share Desk');
        });
        $officeInvite = CaseShareInvite::query()->where('email', 'office.owner@example.com')->sole();
        $this->assertSame($officeOwner->id, $officeInvite->user_id);
        $this->assertNull($officeInvite->approved_at);
        Http::assertSent(function ($request) use ($officeOwner, $case) {
            $data = $request->data();

            return $request->url() === 'https://api.onesignal.com/notifications'
                && ($data['include_aliases']['external_id'] ?? []) === ['casebook-'.$officeOwner->id]
                && ($data['data']['type'] ?? null) === 'case_share'
                && (int) ($data['data']['case_id'] ?? 0) === $case->id;
        });

        $this->actingAs($officeOwner)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('Case shared with you · O.S. 12/2026', false)
            ->assertSee('>Approve<', false);
        $this->assertFalse(
            CourtCase::query()->whereKey($case->id)->exists(),
            'Unapproved office share must not appear in the case list'
        );

        $this->actingAs($officeOwner)
            ->post(route('cases.approveShare', $case))
            ->assertRedirect(route('cases.index', [
                'filter' => 'All',
                'case' => $case->id,
            ]));
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => true,
                'office_ids' => [$shareOffice->id],
            ],
        ], $case->fresh()->allowed_users);
        $this->assertSame((string) $shareOffice->id, $case->fresh()->office_id);
        $this->assertNotNull($officeInvite->fresh()->approved_at);

        $this->actingAs($this->user)->post(route('cases.share', $case), [
            'email' => 'TestUser@Example.com',
            'mode' => CaseMode::Personal->value,
        ])->assertRedirect();
        $this->assertSame((string) $shareOffice->id, $case->fresh()->office_id);
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => true,
                'office_ids' => [$shareOffice->id],
            ],
            ['email' => 'testuser@example.com', 'approved' => false],
        ], $case->fresh()->allowed_users);
        $approveUrl = null;
        Mail::assertSent(ShareCase::class, function (ShareCase $mail) use ($case, &$approveUrl) {
            if (! $mail->hasTo('testuser@example.com')) {
                return false;
            }
            $approveUrl = $mail->approveUrl();
            $html = $mail->render();

            return str_contains($html, (string) $case->case_unique_id)
                && str_contains($html, 'Approve')
                && str_contains($html, '/cases/'.$case->id.'/approve');
        });
        $this->assertNotNull($approveUrl);
        $invite = CaseShareInvite::query()->where('email', 'testuser@example.com')->sole();
        $this->assertSame($invitee->id, $invite->user_id);
        $this->assertNull($invite->approved_at);
        Http::assertSent(function ($request) use ($invitee, $case) {
            $data = $request->data();

            return $request->url() === 'https://api.onesignal.com/notifications'
                && ($data['include_aliases']['external_id'] ?? []) === ['casebook-'.$invitee->id]
                && ($data['data']['type'] ?? null) === 'case_share'
                && (int) ($data['data']['case_id'] ?? 0) === $case->id;
        });

        $this->actingAs($invitee)
            ->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('Case shared with you · O.S. 12/2026', false)
            ->assertSee('>Approve<', false);

        $this->actingAs($this->user)->post(route('cases.share', $case), [
            'email' => 'testuser@example.com',
            'mode' => CaseMode::Personal->value,
        ])->assertRedirect();
        $this->assertCount(2, $case->fresh()->allowed_users);
        $this->assertSame((string) $shareOffice->id, $case->fresh()->office_id);
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => true,
                'office_ids' => [$shareOffice->id],
            ],
            ['email' => 'testuser@example.com', 'approved' => false],
        ], $case->fresh()->allowed_users);
        $this->assertSame(2, CaseShareInvite::query()->count());

        $this->actingAs($invitee)
            ->post(route('cases.approveShare', $case))
            ->assertRedirect(route('cases.index', [
                'filter' => 'All',
                'case' => $case->id,
            ]));
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => true,
                'office_ids' => [$shareOffice->id],
            ],
            ['email' => 'testuser@example.com', 'approved' => true],
        ], $case->fresh()->allowed_users);
        $this->assertNotNull($invite->fresh()->approved_at);
        $this->actingAs($invitee)
            ->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('O.S. 12/2026', false);

        $this->actingAs($this->user);
        Sanctum::actingAs($this->user);
        $this->postJson('/api/cases/'.$case->id.'/share', [
            'email' => 'other@example.com',
            'mode' => CaseMode::Personal->value,
        ])->assertOk();
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => true,
                'office_ids' => [$shareOffice->id],
            ],
            ['email' => 'testuser@example.com', 'approved' => true],
            ['email' => 'other@example.com', 'approved' => false],
        ], $case->fresh()->allowed_users);
        $this->assertSame(2, CaseShareInvite::query()->count());

        $other = User::factory()->create(['email' => 'other@example.com']);
        $this->postJson('/api/cases/'.$case->id.'/share', [
            'email' => 'other@example.com',
            'mode' => CaseMode::Personal->value,
        ])->assertOk();
        Sanctum::actingAs($other);
        $this->getJson('/api/casebook')
            ->assertOk()
            ->assertJsonFragment([
                'type' => 'case_share',
                'action' => 'approve_share',
                'case_id' => $case->id,
            ]);
        $this->postJson('/api/cases/'.$case->id.'/approve-share')
            ->assertOk()
            ->assertJsonPath('status', 'approved')
            ->assertJsonCount(0, 'notifications');
        $this->assertSame([
            [
                'email' => 'office.owner@example.com',
                'approved' => true,
                'office_ids' => [$shareOffice->id],
            ],
            ['email' => 'testuser@example.com', 'approved' => true],
            ['email' => 'other@example.com', 'approved' => true],
        ], $case->fresh()->allowed_users);

        $this->actingAs($this->user);
        $page = $this->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee(strtolower((string) $case->case_unique_id), false)
            ->assertSee('Roles & Permissions');
        $nav = \Illuminate\Support\Str::between($page->getContent(), '<nav', '</nav>');
        $this->assertStringNotContainsString('Roles', $nav);
    }

    public function test_the_case_owner_can_assign_a_person(): void
    {
        Mail::fake();
        $case = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'O.S. 8/2026',
            'court' => 'Madras High Court',
        ]);

        Sanctum::actingAs($this->user);
        $this->postJson('/api/cases/'.$case->id.'/assignees', [
            'email' => 'junior@firm.test',
            'role' => 'member',
        ])->assertOk()
            ->assertJsonPath('assignees.0.email', 'junior@firm.test')
            ->assertJsonPath('assignees.0.role_name', 'Member');

        $this->assertTrue($case->viewers()->where('email', 'junior@firm.test')->exists());
    }

    public function test_a_new_case_opens_on_its_own_page(): void
    {
        $response = $this->post(route('cases.store'), [
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court' => 'Madras High Court',
            'court_type' => 'district',
            'case_number' => 'O.S. 44',
            'case_year' => '2026',
            'party1_role' => 'Plaintiff',
            'party2_role' => 'Defendant',
            'petitioners' => ['Ramesh Kumar'],
            'respondents' => ['State of TN'],
            'filter' => 'Today',
            'mode' => CaseMode::Office->value,
        ]);

        $case = CourtCase::query()->where('title', 'O.S. 44/2026')->first();

        $response->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
            'case' => $case->id,
        ]));
        $this->assertSame(CaseMode::Personal->value, $case->mode);
        $this->assertSame(CaseMode::Personal->value, session('case_mode'));

        $this->followRedirects($response)
            ->assertOk()
            ->assertSee('O.S. 44/2026')
            ->assertSee('Next Hearing')
            ->assertSee('Personal mode')
            ->assertDontSee('id="new-case-mode"', false);
    }

    public function test_a_typed_court_is_added_for_that_district(): void
    {
        $state = State::query()->create(['name' => 'Tamil Nadu']);
        $district = District::query()->create([
            'state_id' => $state->id,
            'name' => 'Chennai',
        ]);
        Court::query()->create([
            'state_id' => $state->id,
            'name' => 'Madras High Court',
        ]);

        $payload = [
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court_type' => 'district',
            'case_number' => 'O.S. 11',
            'case_year' => '2026',
            'party1_role' => 'Plaintiff',
            'party2_role' => 'Defendant',
            'petitioners' => ['Ramesh Kumar'],
            'respondents' => ['State of TN'],
        ];

        $this->post(route('cases.store'), [...$payload, 'court' => 'City Civil Court'])
            ->assertRedirect();

        $this->assertDatabaseHas('courts', [
            'state_id' => $state->id,
            'district_id' => $district->id,
            'name' => 'City Civil Court',
        ]);

        $this->post(route('cases.store'), [...$payload, 'court' => 'city civil court'])
            ->assertRedirect();

        $this->assertSame(1, Court::query()->where('district_id', $district->id)->where('name', 'City Civil Court')->count());

        $this->post(route('cases.store'), [...$payload, 'court' => 'Madras High Court'])
            ->assertRedirect();

        $this->assertSame(1, Court::query()->where('name', 'Madras High Court')->count());
    }

    public function test_web_and_api_uploads_are_stored_on_the_hugging_face_disk(): void
    {
        Storage::fake(Casebook::FILE_DISK);

        $case = CourtCase::query()->create([
            'title' => 'O.S. 1/2026',
            'court' => 'Madras High Court',
        ]);

        $this->post(route('documents.store', $case), [
            'folder' => 'Pleadings',
            'name' => 'Plaint',
            'file' => UploadedFile::fake()->create('plaint.pdf', 12, 'application/pdf'),
        ])->assertRedirect();

        $document = $case->documents()->first();
        $this->assertNotNull($document?->file_path);
        Storage::disk(Casebook::FILE_DISK)->assertExists($document->file_path);
        $this->get(route('documents.file', $document))->assertOk();

        $this->post(route('events.store', $case), [
            'event_date' => '2026-11-23',
            'title' => 'Hearing',
            'file' => UploadedFile::fake()->image('order.jpg'),
        ])->assertRedirect();

        $event = $case->events()->first();
        $this->assertNotNull($event?->file_path);
        Storage::disk(Casebook::FILE_DISK)->assertExists($event->file_path);

        Sanctum::actingAs($this->user);

        $this->post('/api/cases/'.$case->id.'/documents', [
            'folder' => 'Exhibits',
            'name' => 'Photo',
            'file' => UploadedFile::fake()->image('exhibit.png'),
        ])->assertCreated();

        $apiDocument = $case->documents()->where('folder', 'Exhibits')->first();
        $this->assertNotNull($apiDocument?->file_path);
        Storage::disk(Casebook::FILE_DISK)->assertExists($apiDocument->file_path);
        $this->get('/api/documents/'.$apiDocument->id.'/file')->assertOk();
    }

    public function test_saving_a_party_name_stores_it(): void
    {
        $case = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'O.S. 2/2026',
            'court' => 'Madras High Court',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
        ]);

        $this->post(route('parties.sync', $case), [
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'side1' => ['Lakshmi', '', 'Meera'],
            'side1_phone' => ['9876500000', '111', '9000011111'],
            'side2' => ['State of TN', ''],
            'side2_phone' => ['', '222'],
            'tab' => 'Parties',
            'case' => $case->id,
        ])->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Parties',
            'case' => $case->id,
        ]));

        $this->assertSame([
            ['name' => 'Lakshmi', 'phone' => '9876500000'],
            ['name' => 'Meera', 'phone' => '9000011111'],
        ], $case->caseParties()->where('side', 1)->orderBy('sort_order')->get(['name', 'phone'])->map->only(['name', 'phone'])->all());
        $this->assertSame([
            ['name' => 'State of TN', 'phone' => null],
        ], $case->caseParties()->where('side', 2)->orderBy('sort_order')->get(['name', 'phone'])->map->only(['name', 'phone'])->all());
        $this->assertSame('Lakshmi, Meera vs. State of TN', $case->fresh()->parties_label);

        $this->get(route('cases.index', ['filter' => 'All', 'tab' => 'Parties', 'case' => $case->id]))
            ->assertOk()
            ->assertSee('Add Party')
            ->assertSee('Lakshmi')
            ->assertSee('9876500000')
            ->assertSee('Meera')
            ->assertSee('9000011111')
            ->assertSee('State of TN');
    }

    public function test_priority_is_saved_and_delete_stays_on_the_case(): void
    {
        $case = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'O.S. 3/2026',
            'court' => 'Madras High Court',
        ]);

        $this->assertSame('medium', $case->fresh()->priority);

        $this->post(route('cases.priority', $case), [
            'priority' => 'high',
            'case' => $case->id,
        ])->assertRedirect();

        $this->assertSame('high', $case->fresh()->priority);

        $this->post(route('cases.status', $case), [
            'status' => 'stayed',
            'case' => $case->id,
        ])->assertRedirect();

        $this->assertSame('stayed', $case->fresh()->status);
        $this->get('/?case='.$case->id)
            ->assertOk()
            ->assertSee('Status')
            ->assertSee('value="stayed" selected', false);

        $this->get('/?case='.$case->id)
            ->assertOk()
            ->assertSee('Settings')
            ->assertSee('Delete this case?')
            ->assertDontSee('Delete this case and its files?');

        Sanctum::actingAs($this->user);
        $this->putJson('/api/cases/'.$case->id.'/priority', ['priority' => 'low'])
            ->assertOk()
            ->assertJsonPath('priority', 'low');

        $this->deleteJson('/api/cases/'.$case->id)->assertOk();
        $this->assertSoftDeleted('cases', ['id' => $case->id]);
        $this->get(route('cases.index'))->assertDontSee('O.S. 3/2026');
    }

    public function test_starred_cases_and_future_hearings_open_on_their_lists(): void
    {
        $past = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Past hearing',
            'court' => 'Madras High Court',
            'next_hearing' => today()->subDay()->toDateString(),
        ]);
        $future = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Future hearing',
            'court' => 'Madras High Court',
            'next_hearing' => today()->addDays(5)->toDateString(),
        ]);
        $starred = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Starred hearing',
            'court' => 'Madras High Court',
            'star' => true,
            'next_hearing' => today()->subDays(3)->toDateString(),
        ]);

        $this->post(route('cases.pin', $past), ['filter' => 'All'])->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
        ]));
        $this->assertTrue($past->fresh()->is_pinned);
        $this->assertFalse($past->fresh()->star);

        $this->post(route('cases.star', $past), ['filter' => 'All'])->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
        ]));
        $this->assertTrue($past->fresh()->star);
        $this->assertTrue($past->fresh()->is_pinned);

        $this->get(route('cases.index', ['filter' => 'Starred', 'case' => $future->id]))
            ->assertOk()
            ->assertSee('Starred hearing')
            ->assertSee('Past hearing')
            ->assertDontSee('Future hearing');

        $this->get(route('cases.index', ['filter' => 'Upcoming', 'case' => $past->id]))
            ->assertOk()
            ->assertSee('Future hearing')
            ->assertDontSee('Past hearing')
            ->assertDontSee('Starred hearing');

        CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Tomorrow hearing',
            'court' => 'Madras High Court',
            'next_hearing' => today()->addDay()->toDateString(),
        ]);

        $this->get(route('cases.index', ['filter' => 'Tomorrow']))
            ->assertOk()
            ->assertSee('Tomorrow hearing')
            ->assertDontSee('Future hearing')
            ->assertSee('>Today (0)<', false)
            ->assertSee('>Tomorrow (1)<', false);

        CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Open hearing',
            'court' => 'Madras High Court',
        ]);

        $this->get(route('cases.index', ['filter' => 'Unscheduled']))
            ->assertOk()
            ->assertSee('>Unscheduled (3)<', false)
            ->assertSee('Past hearing')
            ->assertSee('Starred hearing')
            ->assertSee('Open hearing')
            ->assertDontSee('Future hearing')
            ->assertDontSee('Tomorrow hearing');

        $this->assertTrue($starred->fresh()->star);
        $this->assertFalse($starred->fresh()->is_pinned);
    }

    public function test_personal_and_office_modes_keep_their_own_cases(): void
    {
        $personal = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Home dispute',
            'court' => 'City Court',
            'mode' => CaseMode::Personal->value,
        ]);
        CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Firm dispute',
            'court' => 'City Court',
            'mode' => CaseMode::Office->value,
        ]);

        $this->get(route('cases.index'))
            ->assertOk()
            ->assertSee('Personal mode')
            ->assertSee('Home dispute')
            ->assertDontSee('Firm dispute')
            ->assertDontSee('id="case-mode"', false);

        $this->get(route('cases.index', ['case' => $personal->id]))
            ->assertOk()
            ->assertSee('Home dispute')
            ->assertSee('Personal mode')
            ->assertDontSee('id="case-mode"', false)
            ->assertDontSee('Firm dispute');

        $this->post(route('cases.mode', $personal), [
            'mode' => CaseMode::Office->value,
            'case' => $personal->id,
        ])->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
        ]));
        $this->assertSame(CaseMode::Office->value, $personal->fresh()->mode);

        Sanctum::actingAs($this->user);
        $this->putJson('/api/cases/'.$personal->id.'/mode', [
            'mode' => CaseMode::Personal->value,
        ])->assertOk()->assertJsonPath('mode', CaseMode::Personal->value);
        $this->assertSame(CaseMode::Personal->value, $personal->fresh()->mode);

        $this->put(route('cases.update', $personal), [
            'title' => 'Home dispute revised',
            'court' => 'City Court',
            'mode' => CaseMode::Office->value,
        ])->assertRedirect(route('cases.index', [
            'filter' => 'All',
            'tab' => 'Timeline',
        ]));
        $this->assertSame(CaseMode::Office->value, $personal->fresh()->mode);
        $this->get(route('cases.index'))
            ->assertOk()
            ->assertDontSee('Home dispute');

        $this->session(['case_mode' => CaseMode::Office->value]);

        $this->get(route('cases.index'))
            ->assertOk()
            ->assertSee('Firm dispute')
            ->assertSee('Office mode')
            ->assertSee('Home dispute revised')
            ->assertSee('Offices')
            ->assertDontSee('id="new-case-office-search"', false)
            ->assertSee('Please join the office and create cases.', false);

        $this->withSession(['case_mode' => CaseMode::Personal->value])
            ->get(route('cases.index'))
            ->assertOk()
            ->assertDontSee('>Offices</span>', false);

        $this->session(['case_mode' => CaseMode::Office->value]);

        $office = Office::query()->create([
            'owner_id' => $this->user->id,
            'name' => 'Mode Firm',
            'city' => 'Chennai',
            'address' => 'Anna Salai',
        ]);

        $this->post(route('cases.store'), [
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court' => 'City Court',
            'court_type' => 'district',
            'case_number' => 'Office',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Firm'],
            'respondents' => ['Client'],
        ])->assertSessionHasErrors('office_id');

        $this->user->joinOffice($office);

        $this->post(route('cases.store'), [
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court' => 'City Court',
            'court_type' => 'district',
            'case_number' => 'Office',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Firm'],
            'respondents' => ['Client'],
        ])->assertRedirect();

        $this->assertDatabaseHas('cases', [
            'title' => 'Office/2026',
            'mode' => CaseMode::Office->value,
            'office_id' => (string) $office->id,
        ]);
    }

    public function test_an_area_loads_its_own_courts(): void
    {
        $state = State::query()->create(['name' => 'Tamil Nadu']);
        $district = District::query()->create([
            'state_id' => $state->id,
            'name' => 'Chennai',
        ]);
        Court::query()->create([
            'state_id' => $state->id,
            'district_id' => $district->id,
            'name' => 'District Court, Chennai',
        ]);
        $area = Area::query()->create([
            'district_id' => $district->id,
            'name' => 'Egmore',
        ]);
        Court::query()->create([
            'state_id' => $state->id,
            'district_id' => $district->id,
            'area_id' => $area->id,
            'name' => 'Egmore Court',
        ]);

        $chennai = collect(IndiaLocations::tree()[0]['districts'])->firstWhere('name', 'Chennai');
        $this->assertSame(['Egmore'], array_column($chennai['areas'], 'name'));
        $this->assertContains('District Court, Chennai', $chennai['courts']);
        $this->assertNotContains('Egmore Court', $chennai['courts']);
        $this->assertSame(['Egmore Court'], $chennai['areas'][0]['courts']);

        $this->get(route('cases.index'))
            ->assertOk()
            ->assertSee('id="new-case-area"', false);
    }

    public function test_the_case_owner_can_change_the_assigned_people(): void
    {
        $junior = User::factory()->create([
            'owner_id' => $this->user->id,
            'email' => 'junior@firm.test',
        ]);
        $elder = User::factory()->create([
            'owner_id' => $this->user->id,
            'email' => 'elder@firm.test',
        ]);
        $outsider = User::factory()->create(['email' => 'outsider@firm.test']);
        $case = CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Assigned hearing',
            'court' => 'City Court',
        ]);
        $case->viewers()->attach($junior->id);

        $this->get(route('cases.index', ['case' => $case->id]))
            ->assertOk()
            ->assertSee('Case history')
            ->assertSee('junior@firm.test')
            ->assertSee('Change');

        $this->actingAs($junior)
            ->post(route('cases.people', $case), ['user_ids' => [$elder->id]])
            ->assertForbidden();

        $this->actingAs($this->user)
            ->post(route('cases.people', $case), [
                'user_ids' => [$elder->id, $outsider->id],
            ])
            ->assertRedirect();

        $this->assertSame(
            [$elder->id],
            $case->viewers()->pluck('users.id')->map(fn ($id) => (int) $id)->all(),
        );
    }

    public function test_each_case_tab_shows_its_count_and_pages_the_list(): void
    {
        foreach (range(1, 11) as $number) {
            $case = CourtCase::query()->create([
                'user_id' => $this->user->id,
                'title' => sprintf('Paged %02d', $number),
                'court' => 'Madras High Court',
                'court_type' => 'district',
            ]);
            $case->forceFill(['updated_at' => now()->addSeconds($number)])->save();
        }

        $this->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('All (11)')
            ->assertSee('District court (11)')
            ->assertSee('High court (0)')
            ->assertSee('Paged 11')
            ->assertSee('Paged 02')
            ->assertDontSee('Paged 01')
            ->assertSee('1 of 2')
            ->assertSee('Next');

        $this->get(route('cases.index', ['filter' => 'All', 'page' => 2]))
            ->assertOk()
            ->assertSee('Paged 01')
            ->assertDontSee('Paged 11')
            ->assertSee('2 of 2')
            ->assertSee('Previous');

        Sanctum::actingAs($this->user);
        $this->getJson('/api/casebook?filter=District%20court&page=2')
            ->assertOk()
            ->assertJsonPath('page', 2)
            ->assertJsonPath('last_page', 2)
            ->assertJsonPath('total', 11)
            ->assertJsonCount(1, 'cases')
            ->assertJsonPath('counts.All', 11);
    }

    public function test_an_office_belongs_to_the_account_and_can_be_saved_on_a_case(): void
    {
        Mail::fake();
        $this->post(route('offices.store'), [
            'name' => 'Chennai Desk',
            'city' => 'Chennai',
            'address' => 'Anna Salai',
        ])->assertRedirect();

        $office = Office::query()->firstOrFail();
        $this->assertSame($this->user->id, $office->owner_id);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{10}$/', (string) $office->office_unique_id);

        $this->get(route('offices.index'))
            ->assertOk()
            ->assertSee('Chennai Desk')
            ->assertDontSee('You joined this office')
            ->assertSee($office->office_unique_id)
            ->assertSee('Create office')
            ->assertSee('Join office')
            ->assertSee('Search by name, city, or address', false)
            ->assertSee('x-model="searchOffices"', false)
            ->assertSee('aria-label="Notifications"', false)
            ->assertSee('href="'.route('offices.show', $office).'"', false);

        $this->assertNull($this->user->fresh()->joined_office_id);
        $this->get(route('offices.show', $office))
            ->assertOk()
            ->assertDontSee('Leave office')
            ->assertSee('Edit')
            ->assertSee('Delete office');
        $this->get(route('offices.members', $office))->assertOk();
        $this->get(route('offices.cases', $office))->assertOk();
        $this->get(route('offices.roles', $office))->assertOk();
        $this->get(route('offices.requests', $office))->assertOk();

        $this->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('offices.show', $office))
            ->assertOk()
            ->assertSee('Office members')
            ->assertSee('Office cases')
            ->assertSee('Roles')
            ->assertSee('Joining requests');

        $this->post(route('offices.requestJoin'), [
            'email' => $this->user->email,
            'office_unique_id' => $office->office_unique_id,
        ])->assertRedirect(route('offices.index'))
            ->assertSessionHas('status', 'You already belong to this office.');
        $this->assertSame($office->id, $this->user->fresh()->joined_office_id);
        $this->assertSame('admin', $this->user->fresh()->joined_office_role);

        $this->get(route('offices.index'))
            ->assertOk()
            ->assertSee('You joined this office')
            ->assertSee('href="'.route('offices.show', $office).'"', false);
        $this->get(route('offices.show', $office))
            ->assertOk()
            ->assertSee('Leave office')
            ->assertSee('Edit')
            ->assertSee('Delete office')
            ->assertSee($office->office_unique_id)
            ->assertSee('Total cases')
            ->assertSee('Total members');

        $joiner = User::factory()->create(['role' => User::ROLE_MEMBER]);
        $invitation = null;
        $this->post(route('offices.join', $office), [
            'email' => $joiner->email,
        ])->assertRedirect(route('offices.show', $office))
            ->assertSessionHas('status', 'Invitation sent.');
        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => false],
        ], $office->fresh()->members);
        $this->get(route('offices.members', $office))
            ->assertOk()
            ->assertDontSee($joiner->email);
        Mail::assertSent(InviteToOffice::class, function (InviteToOffice $mail) use ($office, $joiner, &$invitation) {
            $invitation = $mail;

            return $mail->hasTo($joiner->email)
                && str_contains($mail->render(), 'Please accept this invitation to join my office')
                && str_contains($mail->render(), $office->name)
                && str_contains($mail->render(), 'Accept');
        });

        $this->post(route('offices.join', $office), [
            'email' => strtoupper($joiner->email),
        ])->assertRedirect(route('offices.show', $office));
        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => false],
        ], $office->fresh()->members);

        $this->from(route('offices.show', $office))->post(route('offices.join', $office), [
            'email' => 'missing@example.test',
        ])->assertRedirect(route('offices.show', $office))
            ->assertSessionHasErrors('email');
        $this->assertSame([$joiner->email], $office->fresh()->join_requests);
        $this->get(route('offices.requests', $office))
            ->assertOk()
            ->assertSee($joiner->email)
            ->assertDontSee('missing@example.test');

        $this->assertSame($office->id, $this->user->fresh()->joined_office_id);
        $this->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('cases.index'))
            ->assertOk()
            ->assertSee('Offices')
            ->assertDontSee('id="new-case-office-search"', false);

        $this->put(route('offices.update', $office), [
            'name' => 'Madurai Desk',
            'city' => 'Madurai',
            'address' => 'Town hall',
        ])->assertRedirect();
        $this->assertSame('Madurai Desk', $office->fresh()->name);

        $this->from(route('offices.create'))->post(route('offices.store'), [
            'name' => '',
            'city' => 'Chennai',
            'address' => 'Anna Salai',
        ])->assertRedirect(route('offices.create'))
            ->assertSessionHasErrors('name');

        $this->seed(CaseTypeSeeder::class);
        $type = CaseType::query()->where('code', 'W.P.')->where('court_type', 'high')->firstOrFail();
        $payload = [
            'state' => 'Tamil Nadu',
            'district' => 'Chennai',
            'court' => 'Madras High Court',
            'case_type_id' => $type->id,
            'court_type' => 'high',
            'case_number' => 'W.P. 4',
            'case_year' => '2026',
            'party1_role' => 'Petitioner',
            'party2_role' => 'Respondent',
            'petitioners' => ['Ada'],
            'respondents' => ['State'],
        ];

        $this->post(route('cases.store'), [...$payload, 'office_id' => [$office->id]])->assertRedirect();
        $this->assertSame((string) $office->id, CourtCase::query()->firstOrFail()->office_id);
        $this->actingAs($joiner)->get($invitation->acceptUrl())
            ->assertRedirect(route('offices.cases', $office));
        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => true],
        ], $office->fresh()->members);
        $this->assertSame($office->id, $joiner->fresh()->joined_office_id);
        $this->assertSame('member', $joiner->fresh()->joined_office_role);
        $this->assertSame($office->id, $this->user->fresh()->joined_office_id);
        $this->assertSame('admin', $this->user->fresh()->joined_office_role);
        $this->actingAs($this->user)->get(route('offices.members', $office))
            ->assertOk()
            ->assertSee($joiner->email)
            ->assertSee($joiner->name)
            ->assertSee($this->user->email)
            ->assertSee($this->user->name)
            ->assertSee('Admin', false)
            ->assertSee('Member', false);
        $this->actingAs($this->user)->get(route('offices.show', $office))
            ->assertOk()
            ->assertSee('Total members');
        $this->actingAs($this->user)->get(route('offices.roles', $office))
            ->assertOk()
            ->assertSee('Member')
            ->assertSee('Assigned to')
            ->assertSee('Pin case')
            ->assertSee($joiner->name);
        $this->actingAs($this->user)->get(route('offices.cases', $office))
            ->assertOk()
            ->assertSee('W.P. 4')
            ->assertDontSee($joiner->email);
        $this->actingAs($joiner)->get(route('cases.index'))
            ->assertOk()
            ->assertSee('W.P. 4');
        $this->actingAs($joiner)->get(route('offices.cases', $office))
            ->assertOk()
            ->assertSee('W.P. 4');

        $other = User::factory()->create();
        $this->actingAs($other)
            ->put(route('offices.update', $office), [
                'name' => 'Taken',
                'city' => 'X',
                'address' => 'Y',
            ])->assertForbidden();

        $this->actingAs($other)
            ->post(route('offices.join', $office), [
                'email' => $joiner->email,
            ])->assertForbidden();

        $this->actingAs($other)
            ->post(route('cases.store'), [...$payload, 'office_id' => [$office->id]])
            ->assertSessionHasErrors('office_id.0');

        $member = User::factory()->create(['owner_id' => $this->user->id]);
        $this->actingAs($member)->post(route('offices.store'), [
            'name' => 'Member Desk',
            'city' => 'Chennai',
            'address' => '',
        ])->assertRedirect();
        $this->assertSame($this->user->id, Office::query()->where('name', 'Member Desk')->firstOrFail()->owner_id);

        Sanctum::actingAs($this->user);
        $this->postJson('/api/offices', [
            'name' => 'API Desk',
            'city' => 'Salem',
            'address' => 'Main road',
        ])->assertCreated()->assertJsonPath('name', 'API Desk');

        $this->postJson('/api/offices/'.$office->id.'/join', [
            'email' => $joiner->email,
        ])->assertOk()->assertJsonPath('status', 'Invitation sent.');

        $overview = $this->getJson('/api/offices/'.$office->id);
        $overview->assertOk()
            ->assertJsonPath('case_count', 1)
            ->assertJsonPath('member_count', 2)
            ->assertJsonPath('cases.0.case_number', 'W.P. 4')
            ->assertJsonFragment(['name' => 'Member']);
        $this->assertEqualsCanonicalizing(
            [$this->user->email, $joiner->email],
            collect($overview->json('members'))->pluck('email')->all(),
        );
        $this->assertEqualsCanonicalizing(
            ['Admin', 'Member'],
            collect($overview->json('members'))->pluck('role')->all(),
        );

        $this->getJson('/api/casebook')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Madurai Desk'])
            ->assertJsonFragment(['name' => 'API Desk']);
    }

    public function test_a_user_can_request_to_join_an_office_by_unique_id(): void
    {
        Mail::fake();
        Http::fake([
            'https://api.onesignal.com/*' => Http::response(['id' => 'notification-1'], 200),
        ]);
        config([
            'services.onesignal.app_id' => 'app-id',
            'services.onesignal.rest_api_key' => 'rest-key',
        ]);

        $admin = $this->user;
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();
        $office = Office::query()->create([
            'owner_id' => $admin->id,
            'name' => 'Join Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);
        $joiner = User::factory()->create(['name' => 'Joiner Person']);

        $this->actingAs($joiner)
            ->from(route('offices.index'))
            ->post(route('offices.requestJoin'), [
                'email' => $joiner->email,
                'office_unique_id' => 'NOTREALID1',
            ])
            ->assertRedirect(route('offices.index'))
            ->assertSessionHasErrors('office_unique_id');

        $this->actingAs($joiner)
            ->post(route('offices.requestJoin'), [
                'email' => $joiner->email,
                'office_unique_id' => $office->office_unique_id,
            ])
            ->assertRedirect(route('offices.index'))
            ->assertSessionHas('status', 'Join request sent.');

        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => false],
        ], $office->fresh()->members);

        Mail::assertSent(\App\Mail\OfficeJoinRequestMail::class, function ($mail) use ($admin, $office, $joiner) {
            return $mail->hasTo($admin->email)
                && $mail->office->is($office)
                && $mail->requester->is($joiner);
        });

        $this->actingAs($admin)
            ->get(route('cases.index'))
            ->assertOk()
            ->assertSee('Join Desk · Joiner Person', false)
            ->assertSee('>Approve<', false);

        $this->actingAs($admin)
            ->post(route('offices.approveJoinPost', [$office, $joiner]))
            ->assertRedirect(route('offices.members', $office));

        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => true],
        ], $office->fresh()->members);
        $this->assertSame($office->id, $joiner->fresh()->joined_office_id);

        $joiner->forceFill(['joined_office_id' => null])->save();
        $this->actingAs($joiner)
            ->post(route('offices.requestJoin'), [
                'email' => $joiner->email,
                'office_unique_id' => $office->office_unique_id,
            ])
            ->assertRedirect(route('offices.index'))
            ->assertSessionHas('status', 'You already belong to this office.');
        $this->assertSame($office->id, $joiner->fresh()->joined_office_id);
        $this->assertSame([
            ['user_id' => $joiner->id, 'approved' => true],
        ], $office->fresh()->members);

        $this->actingAs($joiner)
            ->get(route('offices.show', $office))
            ->assertOk()
            ->assertSee('Leave office')
            ->assertDontSee('Delete office')
            ->assertDontSee('offices/'.$office->id.'/edit', false);

        $this->actingAs($joiner)
            ->post(route('offices.leave', $office))
            ->assertRedirect(route('offices.index'));

        $this->assertSame([], $office->fresh()->members);
        $this->assertNull($joiner->fresh()->joined_office_id);
        $this->actingAs($joiner)
            ->get(route('offices.show', $office))
            ->assertForbidden();
        $this->actingAs($joiner)
            ->get(route('offices.index'))
            ->assertOk()
            ->assertSee($office->name)
            ->assertSee('Join office');
    }

    public function test_offices_list_includes_all_public_offices(): void
    {
        $mine = Office::query()->create([
            'owner_id' => $this->user->id,
            'name' => 'Mine Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);
        $other = User::factory()->create();
        $theirs = Office::query()->create([
            'owner_id' => $other->id,
            'name' => 'Public Desk',
            'city' => 'Madurai',
            'address' => 'Town hall',
            'members' => [],
            'join_requests' => [],
        ]);

        $this->get(route('offices.index'))
            ->assertOk()
            ->assertSee('Mine Desk')
            ->assertSee('Public Desk')
            ->assertSee('Madurai')
            ->assertSee($theirs->office_unique_id)
            ->assertSee('offices/'.$mine->id.'/edit', false)
            ->assertDontSee('offices/'.$theirs->id.'/edit', false);

        $this->get(route('offices.show', $theirs))->assertForbidden();
        $this->get(route('offices.show', $mine))->assertOk();
        $this->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('offices.show', $mine))
            ->assertOk()
            ->assertSee('Office members')
            ->assertSee('Office cases')
            ->assertSee('Roles')
            ->assertSee('Joining requests');
    }

    public function test_office_owner_can_soft_delete_office_and_its_cases(): void
    {
        $office = Office::query()->create([
            'owner_id' => $this->user->id,
            'name' => 'Delete Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);
        $otherUser = User::factory()->create();
        $sharedOffice = Office::query()->create([
            'owner_id' => $otherUser->id,
            'name' => 'Shared Desk',
            'city' => 'Madurai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);

        $officeCase = CourtCase::query()->create([
            'title' => 'Office Case',
            'case_number' => 'DEL 1',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Owner vs. Delete',
            'mode' => CaseMode::Office->value,
            'office_id' => (string) $office->id,
            'user_id' => $this->user->id,
        ]);
        $csvCase = CourtCase::query()->create([
            'title' => 'CSV Office Case',
            'case_number' => 'DEL 2',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Other vs. Delete',
            'mode' => CaseMode::Personal->value,
            'office_id' => $sharedOffice->id.','.$office->id,
            'user_id' => $otherUser->id,
        ]);
        $unrelated = CourtCase::query()->create([
            'title' => 'Keep Case',
            'case_number' => 'DEL 3',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Keep vs. Delete',
            'mode' => CaseMode::Personal->value,
            'office_id' => (string) $sharedOffice->id,
            'user_id' => $otherUser->id,
        ]);

        $this->actingAs($otherUser)
            ->delete(route('offices.destroy', $office))
            ->assertForbidden();

        $this->actingAs($this->user)
            ->delete(route('offices.destroy', $office))
            ->assertRedirect(route('offices.index'))
            ->assertSessionHas('status', 'Delete Desk was deleted.');

        $this->assertSoftDeleted($office);
        $this->assertSoftDeleted($officeCase);
        $this->assertSoftDeleted($csvCase);
        $this->assertNull($unrelated->fresh()->deleted_at);
        $this->assertNull($sharedOffice->fresh()->deleted_at);

        $this->get(route('offices.show', $office))->assertNotFound();
        $this->getJson('/api/offices/'.$office->id)->assertNotFound();
    }

    public function test_cases_linked_by_csv_office_id_appear_in_lists(): void
    {
        $ownerOffice = Office::query()->create([
            'owner_id' => $this->user->id,
            'name' => 'Owner Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);
        $otherUser = User::factory()->create();
        $otherOffice = Office::query()->create([
            'owner_id' => $otherUser->id,
            'name' => 'Other Desk',
            'city' => 'Madurai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);

        $this->actingAs($otherUser);
        $linked = CourtCase::query()->create([
            'title' => 'CSV Linked Case',
            'case_number' => 'CSV 9',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Link vs. Owner',
            'mode' => CaseMode::Personal->value,
            'office_id' => $otherOffice->id.','.$ownerOffice->id,
        ]);
        $unrelated = CourtCase::query()->create([
            'title' => 'Unrelated Case',
            'case_number' => 'CSV 8',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'parties_label' => 'Skip vs. Owner',
            'mode' => CaseMode::Personal->value,
            'office_id' => (string) $otherOffice->id,
        ]);
        $this->assertSame($otherUser->id, $linked->user_id);
        $this->assertSame($otherUser->id, $unrelated->user_id);

        $this->actingAs($this->user)
            ->withSession(['case_mode' => CaseMode::Personal->value])
            ->get(route('cases.index', ['filter' => 'All']))
            ->assertOk()
            ->assertSee('CSV Linked Case')
            ->assertSee('Owner Desk')
            ->assertDontSee('Unrelated Case');

        $this->user->forceFill([
            'joined_office_id' => $ownerOffice->id,
            'joined_office_role' => User::ROLE_ADMIN,
        ])->save();

        $this->get(route('offices.cases', $ownerOffice))
            ->assertOk()
            ->assertSee('CSV Linked Case')
            ->assertDontSee('Unrelated Case');

        $this->assertTrue(
            CourtCase::query()->withoutGlobalScopes()->tap(
                fn ($query) => CourtCase::whereHasOfficeId($query, (int) $ownerOffice->id)
            )->whereKey($linked->id)->exists()
        );
        $this->assertFalse(
            CourtCase::query()->withoutGlobalScopes()->tap(
                fn ($query) => CourtCase::whereHasOfficeId($query, (int) $ownerOffice->id)
            )->whereKey($unrelated->id)->exists()
        );
    }

    public function test_a_user_can_update_their_profile(): void
    {
        Storage::fake('public');

        $this->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Update profile')
            ->assertSee($this->user->name.' ('.$this->user->email.')', false);

        $this->post(route('profile.update'), [
            'name' => 'Ada Lawyer',
            'mobile' => '9876543210',
            'photo' => UploadedFile::fake()->image('face.jpg')->size(500),
        ])->assertRedirect(route('profile.edit'));

        $user = $this->user->fresh();
        $this->assertSame('Ada Lawyer', $user->name);
        $this->assertSame('9876543210', $user->mobile);
        $this->assertStringContainsString('/storage/profiles/', (string) $user->photo);
        Storage::disk('public')->assertExists('profiles/'.basename((string) parse_url($user->photo, PHP_URL_PATH)));

        $this->from(route('profile.edit'))->post(route('profile.update'), [
            'name' => 'Ada Lawyer',
            'photo' => UploadedFile::fake()->image('big.jpg')->size(3000),
        ])->assertSessionHasErrors('photo');
        $this->assertSame($user->photo, $user->fresh()->photo);
    }

    public function test_cases_list_includes_cases_for_joined_office_id(): void
    {
        $office = Office::query()->create([
            'owner_id' => $this->user->id,
            'name' => 'Joined Desk',
            'city' => 'Chennai',
            'address' => '',
            'members' => [],
            'join_requests' => [],
        ]);

        CourtCase::query()->create([
            'user_id' => $this->user->id,
            'title' => 'Joined Office Matter',
            'case_number' => 'JO 1',
            'case_year' => '2026',
            'court' => 'Madras High Court',
            'mode' => CaseMode::Office->value,
            'office_id' => (string) $office->id,
        ]);

        $viewer = User::factory()->create();
        $viewer->forceFill(['joined_office_id' => $office->id])->save();

        $this->actingAs($viewer)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('cases.index'))
            ->assertOk()
            ->assertSee('Joined Office Matter');

        $viewer->forceFill(['joined_office_id' => null])->save();

        $this->actingAs($viewer)
            ->withSession(['case_mode' => CaseMode::Office->value])
            ->get(route('cases.index'))
            ->assertOk()
            ->assertDontSee('Joined Office Matter');
    }
}
