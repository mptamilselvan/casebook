<?php

namespace App\Support;

use App\Models\CaseCloneInvite;
use App\Models\CaseEvent;
use App\Models\CaseParty;
use App\Models\CaseShareInvite;
use App\Models\CourtCase;
use App\Models\Document;
use App\Models\HearingReminder;
use App\Models\OfficeJoinInvite;
use App\Models\Template;
use App\Models\User;

class CasebookData
{
    public static function user(User $user): array
    {
        $user->loadMissing(['plan', 'joinedOffice']);

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'photo' => User::photoUrl($user->photo),
            'mobile' => $user->mobile,
            'joined_office_id' => $user->joined_office_id,
            'joined_office_name' => $user->joinedOffice?->name,
            'email_verified_at' => $user->email_verified_at?->toIso8601String(),
            'plan_name' => $user->plan?->name ?? $user->plan_name,
            'usage' => Usage::summary($user),
        ];
    }

    public static function token(User $user): array
    {
        return [
            'status' => 'authenticated',
            'token' => $user->createToken('mobile')->plainTextToken,
            'user' => self::user($user),
        ];
    }

    public static function caseSummary(CourtCase $case): array
    {
        $case->loadMissing('caseType');

        $viewer = auth()->user() ?? request()->user();

        return [
            'id' => $case->id,
            'user_id' => $case->user_id,
            'is_shared' => $case->isSharedWith($viewer instanceof User ? $viewer : null),
            'title' => $case->title,
            'parties_label' => $case->parties_label,
            'state' => $case->state,
            'district' => $case->district,
            'area' => $case->area,
            'court' => $case->court,
            'client_phone' => $case->client_phone,
            'case_number' => $case->case_number,
            'case_unique_id' => $case->case_unique_id,
            'case_year' => $case->case_year,
            'type' => $case->type,
            'case_type' => $case->caseType ? [
                'id' => $case->caseType->id,
                'code' => $case->caseType->code,
                'name' => $case->caseType->name,
                'category' => $case->caseType->category,
                'label' => $case->caseType->label(),
            ] : null,
            'status' => Casebook::status($case->status),
            'priority' => $case->priority ?: 'medium',
            'next_hearing' => $case->next_hearing?->toDateString(),
            'judge' => $case->judge,
            'stage' => $case->stage,
            'is_pinned' => (bool) $case->is_pinned,
            'star' => (bool) $case->star,
            'party1_role' => $case->party1_role,
            'party2_role' => $case->party2_role,
            'mode' => $case->mode ?: 'personal',
            'counsel' => array_values($case->counsel ?? []),
            'court_type' => $case->court_type,
            'office_id' => $case->office_id,
            'office_ids' => $case->officeIds(),
            'offices' => $case->offices()->map(fn ($office) => [
                'id' => $office->id,
                'office_unique_id' => $office->office_unique_id,
                'name' => $office->name,
                'city' => $office->city,
            ])->values()->all(),
            'assignees' => $case->viewers
                ->sortBy('email')
                ->map(fn (User $person) => self::personBrief($person))
                ->values(),
        ];
    }

    public static function caseDetail(CourtCase $case): array
    {
        $case->load(['caseParties', 'events', 'documents', 'viewers', 'caseType']);

        $user = auth()->user() ?? request()->user();
        $canAssignPeople = $user && (int) $user->id === (int) $case->user_id;

        return [
            ...self::caseSummary($case),
            'tasks' => $case->tasks ?? '',
            'assignees' => $case->viewers
                ->sortBy('email')
                ->map(fn (User $person) => self::personBrief($person))
                ->values(),
            'team' => $canAssignPeople
                ? User::query()->where('owner_id', $case->user_id)->orderBy('email')->get()->map(fn (User $person) => self::personBrief($person))->values()
                : null,
            'parties' => $case->caseParties->map(fn (CaseParty $party) => [
                'id' => $party->id,
                'side' => $party->side,
                'name' => $party->name,
                'phone' => $party->phone,
                'sort_order' => $party->sort_order,
            ])->values(),
            'events' => $user && ! RoleAccess::allows($user, 'TIMELINE', 'view')
                ? []
                : $case->events->map(fn (CaseEvent $event) => self::event($event))->values(),
            'documents' => $user && ! RoleAccess::allows($user, 'DOCUMENT', 'view')
                ? []
                : $case->documents->map(fn (Document $document) => self::document($document))->values(),
        ];
    }

    public static function personBrief(User $user): array
    {
        return [
            'id' => $user->id,
            'email' => $user->email,
            'role_name' => $user->roleName(),
        ];
    }

    public static function event(CaseEvent $event): array
    {
        return [
            'id' => $event->id,
            'case_id' => $event->case_id,
            'event_date' => $event->event_date?->toDateString(),
            'title' => $event->title,
            'description' => $event->description ?? '',
            'is_hearing' => (bool) $event->is_hearing,
            'file_name' => $event->file_name,
            'file_size' => $event->file_size,
            'file_url' => $event->file_path ? 'events/'.$event->id.'/file' : null,
        ];
    }

    public static function document(Document $document): array
    {
        return [
            'id' => $document->id,
            'case_id' => $document->case_id,
            'name' => $document->name,
            'folder' => $document->folder,
            'size' => $document->size,
            'created_at' => $document->created_at?->toDateString(),
            'file_url' => $document->file_path ? 'documents/'.$document->id.'/file' : null,
        ];
    }

    public static function template(Template $template): array
    {
        return [
            'id' => $template->id,
            'title' => $template->title,
            'content' => $template->content ?? '',
            'export_url' => 'templates/'.$template->id.'/export',
        ];
    }

    public static function notifications(): array
    {
        $user = auth()->user() ?? request()->user();
        $hearings = HearingReminder::query()
            ->whereHas('courtCase')
            ->with('courtCase:id,title')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (HearingReminder $reminder) => [
                'id' => $reminder->id,
                'type' => 'hearing_reminder',
                'title' => $reminder->title(),
                'date' => $reminder->sent_at?->format('d M Y') ?? '',
                'case_id' => $reminder->case_id,
                'office_id' => null,
                'requester_id' => null,
                'invite_id' => null,
                'action' => null,
                'sent_at' => $reminder->sent_at,
            ]);

        $shares = $user === null
            ? collect()
            : CaseShareInvite::query()
                ->where('user_id', $user->id)
                ->whereNull('approved_at')
                ->orderByDesc('sent_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (CaseShareInvite $invite) => [
                    'id' => $invite->id,
                    'type' => 'case_share',
                    'title' => $invite->title,
                    'date' => $invite->sent_at?->format('d M Y') ?? '',
                    'case_id' => $invite->case_id,
                    'office_id' => null,
                    'requester_id' => null,
                    'invite_id' => $invite->id,
                    'action' => 'approve_share',
                    'sent_at' => $invite->sent_at,
                ]);

        $officeJoins = $user === null
            ? collect()
            : OfficeJoinInvite::query()
                ->where('admin_id', $user->id)
                ->whereNull('approved_at')
                ->orderByDesc('sent_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (OfficeJoinInvite $invite) => [
                    'id' => $invite->id,
                    'type' => 'office_join',
                    'title' => $invite->title,
                    'date' => $invite->sent_at?->format('d M Y') ?? '',
                    'case_id' => null,
                    'office_id' => $invite->office_id,
                    'requester_id' => $invite->requester_id,
                    'invite_id' => $invite->id,
                    'action' => 'approve_office_join',
                    'sent_at' => $invite->sent_at,
                ]);

        $clones = $user === null
            ? collect()
            : CaseCloneInvite::query()
                ->where('owner_id', $user->id)
                ->whereNull('approved_at')
                ->orderByDesc('sent_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (CaseCloneInvite $invite) => [
                    'id' => $invite->id,
                    'type' => 'case_clone',
                    'title' => $invite->title,
                    'date' => $invite->sent_at?->format('d M Y') ?? '',
                    'case_id' => $invite->case_id,
                    'office_id' => null,
                    'requester_id' => $invite->requester_id,
                    'invite_id' => $invite->id,
                    'action' => 'approve_case_clone',
                    'sent_at' => $invite->sent_at,
                ]);

        return $hearings
            ->concat($shares)
            ->concat($officeJoins)
            ->concat($clones)
            ->sortByDesc(fn (array $row) => [$row['sent_at']?->timestamp ?? 0, $row['id']])
            ->values()
            ->map(function (array $row) {
                unset($row['sent_at']);

                return $row;
            })
            ->all();
    }
}
