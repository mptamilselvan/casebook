<?php

namespace App\Http\Controllers;

use App\Mail\CloneCase;
use App\Models\CaseCloneInvite;
use App\Models\CourtCase;
use App\Models\Office;
use App\Models\User;
use App\Support\CaseCloner;
use App\Support\CasebookData;
use App\Support\RoleAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CaseCloneController extends Controller
{
    public function create(): View
    {
        RoleAccess::authorize(request()->user(), 'CASE', 'create');

        return view('casebook.cases.clone');
    }

    public function store(Request $request): RedirectResponse|JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'create');

        try {
            $invite = $this->requestClone($request);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors($exception->errors())->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'sent',
                'invite_id' => $invite->id,
            ]);
        }

        return back()->with('status', 'Clone approval request sent.');
    }

    public function approve(Request $request, CaseCloneInvite $invite): View
    {
        $user = $request->user();
        $invite->loadMissing('requester');
        $source = CourtCase::withoutGlobalScopes()->find($invite->case_id);
        $requester = $invite->requester;
        $requesterName = trim((string) ($requester?->name ?: $requester?->email ?: 'Someone'));

        if ((int) $invite->owner_id !== (int) $user->id) {
            return view('casebook.cases.approve-clone', [
                'invite' => $invite,
                'wrongUser' => true,
                'caseTitle' => $source?->title ?: 'this case',
                'caseUniqueId' => $source?->case_unique_id,
                'requesterName' => $requesterName,
            ]);
        }

        if ($invite->approved_at !== null) {
            return view('casebook.cases.approve-clone', [
                'invite' => $invite,
                'alreadyApproved' => true,
                'caseTitle' => $source?->title ?: 'this case',
                'caseUniqueId' => $source?->case_unique_id,
                'requesterName' => $requesterName,
            ]);
        }

        return view('casebook.cases.approve-clone', [
            'invite' => $invite,
            'caseTitle' => $source?->title ?: 'this case',
            'caseUniqueId' => $source?->case_unique_id,
            'requesterName' => $requesterName,
        ]);
    }

    public function approvePost(Request $request, CaseCloneInvite $invite): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        abort_unless((int) $invite->owner_id === (int) $user->id, 403);

        if ($invite->approved_at !== null) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'already_approved',
                    'cloned_case_id' => $invite->cloned_case_id,
                    'notifications' => CasebookData::notifications(),
                ]);
            }

            return redirect()->route('cases.index', ['filter' => 'All'])
                ->with('status', 'Clone already approved.');
        }

        try {
            $cloned = $this->approveInvite($invite);
        } catch (ValidationException $exception) {
            if ($request->expectsJson()) {
                throw $exception;
            }

            return back()->withErrors($exception->errors());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'approved',
                'cloned_case_id' => $cloned->id,
                'notifications' => CasebookData::notifications(),
            ]);
        }

        return redirect()->route('cases.index', [
            'filter' => 'All',
            'case' => $cloned->id,
        ])->with('status', 'Case cloned.');
    }

    private function requestClone(Request $request): CaseCloneInvite
    {
        $data = $request->validate([
            'case_unique_id' => ['required', 'string', 'max:160'],
        ]);

        $requester = $request->user();
        if (! $requester->joined_office_id) {
            throw ValidationException::withMessages([
                'case_unique_id' => Office::joinRequiredMessage(),
            ]);
        }

        $uniqueId = Str::upper(trim($data['case_unique_id']));
        $case = CourtCase::withoutGlobalScopes()
            ->whereRaw('upper(case_unique_id) = ?', [$uniqueId])
            ->first();

        if ($case === null) {
            throw ValidationException::withMessages([
                'case_unique_id' => 'Enter a valid case unique id.',
            ]);
        }

        $owner = User::query()->find($case->user_id);
        if ($owner === null) {
            throw ValidationException::withMessages([
                'case_unique_id' => 'Case owner could not be found.',
            ]);
        }

        if ((int) $owner->id === (int) ($requester->owner_id ?: $requester->id)) {
            throw ValidationException::withMessages([
                'case_unique_id' => 'You already own this case.',
            ]);
        }

        $invite = CaseCloneInvite::notifyClone($case, $requester, $owner);
        Mail::to($owner->email)->send(new CloneCase($case, $requester, $invite));

        return $invite;
    }

    private function approveInvite(CaseCloneInvite $invite): CourtCase
    {
        $requester = User::query()->find($invite->requester_id);
        $source = CourtCase::withoutGlobalScopes()->find($invite->case_id);

        if ($requester === null || $source === null) {
            throw ValidationException::withMessages([
                'invite' => 'Clone request is no longer valid.',
            ]);
        }

        $cloned = CaseCloner::cloneFor($source, $requester);
        $invite->markApproved($cloned);

        return $cloned;
    }
}
