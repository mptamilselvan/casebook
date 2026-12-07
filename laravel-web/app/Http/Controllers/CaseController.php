<?php

namespace App\Http\Controllers;

use App\Enums\CaseMode;
use App\Http\Controllers\Concerns\RedirectsToCasebook;
use App\Models\CaseType;
use App\Models\CourtCase;
use App\Models\Office;
use App\Models\Template;
use App\Models\User;
use App\Mail\ShareCase;
use App\Models\CaseShareInvite;
use App\Support\Casebook;
use App\Support\CasebookData;
use App\Support\IndiaLocations;
use App\Support\RoleAccess;
use App\Support\TeamDirectory;
use App\Support\Usage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CaseController extends Controller
{
    use RedirectsToCasebook;

    public function index(Request $request): View
    {
        $filter = Casebook::filter($request->query('filter'));
        $tab = Casebook::tab($request->query('tab'));
        $today = today();
        $can = RoleAccess::map($request->user());
        if (! $can['TIMELINE']['view'] && $tab === 'Timeline') {
            $tab = $can['DOCUMENT']['view'] ? 'Documents' : 'Parties';
        }
        if (! $can['DOCUMENT']['view'] && $tab === 'Documents') {
            $tab = 'Parties';
        }
        if ($tab === 'Settings' && ! $can['CASE']['delete']) {
            $tab = $can['TIMELINE']['view'] ? 'Timeline' : 'Parties';
        }

        $list = $can['CASE']['view']
            ? Casebook::applyList(CourtCase::query(), $filter)
            : null;
        $active = $list && $request->filled('case')
            ? (clone $list)->whereKey($request->integer('case'))->first()
            : null;
        $cases = $list
            ? Casebook::listPage($list, Casebook::PER_PAGE)
            : new \Illuminate\Pagination\LengthAwarePaginator([], 0, Casebook::PER_PAGE);
        $cases->getCollection()->load('caseType');
        $active?->load([
            'caseParties',
            'events',
            'documents',
            'viewers' => fn ($query) => $query->orderBy('email'),
            'caseType',
        ]);
        $canAssignPeople = $active !== null && (int) $request->user()->id === (int) $active->user_id;
        $team = $canAssignPeople
            ? User::query()->where('owner_id', $active->user_id)->orderBy('email')->get()
            : collect();

        $templates = Template::query()->orderBy('title')->get();
        $activeTemplate = Template::query()->find($request->integer('template')) ?? $templates->first();

        $offices = Office::forUser($request->user());
        $shareOffices = Office::allOrdered();

        return view('casebook.index', [
            'cases' => $cases,
            'active' => $active,
            'filter' => $filter,
            'tab' => $tab,
            'today' => $today->toDateString(),
            'counts' => $can['CASE']['view']
                ? Casebook::caseCounts()
                : array_fill_keys(Casebook::FILTERS, 0),
            'templates' => $templates,
            'activeTemplate' => $activeTemplate,
            'party1Roles' => Casebook::PARTY_1,
            'party2Roles' => Casebook::PARTY_2,
            'folders' => Casebook::FOLDERS,
            'locations' => IndiaLocations::tree(),
            'notifications' => CasebookData::notifications(),
            'team' => $team,
            'canAssignPeople' => $canAssignPeople,
            'caseTypes' => CaseType::query()->orderBy('sort_order')->orderBy('code')->get(),
            'offices' => $offices,
            'shareOffices' => $shareOffices,
        ]);
    }

    public function store(Request $request)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'create');

        Office::applyJoinedOffice($request);
        $input = $this->withOfficeIdArray($request->all());
        $validator = Validator::make($input, [
            'state' => ['nullable', 'required_unless:court_type,supreme', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100', Casebook::districtRule()],
            'area' => ['nullable', 'string', 'max:100'],
            'court' => ['nullable', 'required_unless:court_type,high', 'string', 'max:255'],
            'client_phone' => ['nullable', 'string', 'max:20'],
            'case_type_id' => ['nullable', 'integer', Rule::exists('case_types', 'id')->where(function ($query) use ($request) {
                if ($request->filled('court_type')) {
                    $query->where('court_type', $request->input('court_type'));
                }
            })],
            'case_type_other' => ['nullable', 'string', 'max:100'],
            'court_type' => ['required', 'in:'.implode(',', array_keys(Casebook::COURT_TYPES))],
            'office_id' => Office::idRule($request->user(), Office::requiredForRequest($request)),
            'office_id.*' => Office::idItemRule($request->user()),
            'case_number' => ['required', 'string', 'max:100'],
            'case_year' => ['nullable', 'string', 'max:10'],
            'next_hearing' => ['nullable', 'date'],
            'party1_role' => ['required', 'in:'.implode(',', array_keys(Casebook::PARTY_1))],
            'party2_role' => ['required', 'in:'.implode(',', array_keys(Casebook::PARTY_2))],
            'petitioners' => ['required', 'array', Casebook::filledNameRule('petitioner')],
            'petitioners.*' => ['nullable', 'string', 'max:255'],
            'respondents' => ['required', 'array', Casebook::filledNameRule('respondent')],
            'respondents.*' => ['nullable', 'string', 'max:255'],
            'counsel' => ['nullable', 'array'],
            'counsel.*' => ['nullable', 'string', 'max:255'],
        ], [
            'office_id.required' => Office::joinRequiredMessage(),
            'office_id.min' => Office::joinRequiredMessage(),
        ]);

        if ($validator->fails()) {
            return $this->redirectToCase($request)
                ->withErrors($validator)
                ->withInput()
                ->with('modal', 'new-case')
                ->with('modal_step', $this->newCaseErrorStep($validator));
        }

        if ($reason = Usage::caseBlockReason($request->user())) {
            return $this->redirectToCase($request)
                ->withErrors(['case' => $reason])
                ->withInput()
                ->with('modal', 'new-case')
                ->with('modal_step', 3);
        }

        $data = $validator->validated();
        $data['case_type_id'] = Casebook::resolveCaseTypeId(
            $data['court_type'] ?? null,
            $data['case_type_id'] ?? null,
            $data['case_type_other'] ?? null,
        );
        $placed = Casebook::placedCourt(
            $data['court_type'] ?? null,
            $data['state'] ?? null,
            $data['district'] ?? null,
            $data['area'] ?? null,
            $data['court'] ?? null,
        );
        $data = array_merge($data, $placed);
        $number = trim((string) ($data['case_number'] ?? ''));
        $year = trim((string) ($data['case_year'] ?? ''));
        $title = trim($number.'/'.$year, '/');

        $attributes = [
            'user_id' => $request->user()->id,
            'title' => $title !== '' ? $title : 'Untitled Case',
            'state' => $data['state'] ?? null,
            'district' => $data['district'] ?? null,
            'area' => filled($data['area'] ?? null) ? $data['area'] : null,
            'court' => $data['court'],
            'client_phone' => filled($data['client_phone'] ?? null) ? $data['client_phone'] : null,
            'case_type_id' => $data['case_type_id'] ?? null,
            'court_type' => $data['court_type'] ?? null,
            'office_id' => CourtCase::encodeOfficeIds($data['office_id'] ?? null),
            'case_number' => $number !== '' ? $number : null,
            'case_year' => $year !== '' ? $year : null,
            'next_hearing' => $data['next_hearing'] ?? null,
            'type' => 'New Filing',
            'status' => 'pending',
            'judge' => 'Unassigned',
            'stage' => 'Drafting Phase',
            'is_pinned' => false,
            'star' => false,
            'tasks' => '',
            'party1_role' => $data['party1_role'],
            'party2_role' => $data['party2_role'],
            'parties_label' => '',
            'counsel' => Casebook::counselList($data['counsel'] ?? [], array_merge($data['petitioners'] ?? [], $data['respondents'] ?? [])),
            'mode' => CaseMode::current()?->value ?? CaseMode::Personal->value,
        ];
        $case = CourtCase::query()->create($attributes);

        $this->storeParties($case, $data['petitioners'] ?? [], 1);
        $this->storeParties($case, $data['respondents'] ?? [], 2);
        $case->syncPartiesLabel();

        return $this->redirectToCase($request, $case, [
            'tab' => 'Timeline',
            'filter' => 'All',
        ])->with('status', 'Case file created.');
    }

    public function update(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'court' => ['required', 'string', 'max:255'],
            'mode' => ['nullable', Rule::enum(CaseMode::class)],
        ]);

        if ($validator->fails()) {
            return $this->redirectToCase($request, $case)
                ->withErrors($validator)
                ->withInput()
                ->with('modal', 'edit-case')
                ->with('edit_case', [
                    'id' => $case->id,
                    'title' => $request->input('title'),
                    'court' => $request->input('court'),
                    'mode' => $request->input('mode', $case->mode),
                ]);
        }

        $attributes = $validator->validated();
        if (! filled($attributes['mode'] ?? null)) {
            unset($attributes['mode']);
        }
        $case->update($attributes);
        $case->refresh();
        $visible = CaseMode::current() === null || $case->mode === CaseMode::current()->value;

        return $this->redirectToCase($request, $visible ? $case : null, [], $visible)
            ->with('status', 'Case info saved.');
    }

    public function destroy(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'delete');

        $deletedId = $case->id;
        $case->delete();

        $next = CourtCase::query()->find($request->integer('case'));
        if ($next?->id === $deletedId) {
            $next = null;
        }

        return $this->redirectToCase($request, $next, [], $next !== null)->with('status', 'Case deleted.');
    }

    public function togglePin(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'PIN_CASE', 'edit');

        $case->update(['is_pinned' => ! $case->is_pinned]);

        return $this->redirectAfterToggle($request, $case);
    }

    public function toggleStar(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'STAR_CASE', 'edit');

        $case->update(['star' => ! $case->star]);

        return $this->redirectAfterToggle($request, $case);
    }

    private function redirectAfterToggle(Request $request, CourtCase $case): RedirectResponse
    {
        $includeCase = $request->filled('case');
        $active = $includeCase
            ? (CourtCase::query()->find($request->integer('case')) ?? $case)
            : null;

        return $this->redirectToCase($request, $active, [], $includeCase);
    }

    public function updatePriority(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'PROMOTE_CASE', 'edit');

        $data = $request->validate([
            'priority' => ['required', 'in:low,medium,high'],
        ]);

        $case->update(['priority' => $data['priority']]);

        return $this->redirectToCase($request, $case);
    }

    public function updateStatus(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_keys(Casebook::STATUSES))],
        ]);

        $case->update(['status' => $data['status']]);

        return $this->redirectToCase($request, $case);
    }

    public function updateMode(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'mode' => ['required', Rule::enum(CaseMode::class)],
        ]);

        $case->update(['mode' => $data['mode']]);
        $case->refresh();
        $visible = CaseMode::current() === null || $case->mode === CaseMode::current()->value;

        return $this->redirectToCase($request, $visible ? $case : null, [], $visible);
    }

    public function updateHearing(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'next_hearing' => ['nullable', 'date'],
        ]);

        $case->update([
            'next_hearing' => $data['next_hearing'] ?? null,
        ]);

        return $this->redirectToCase($request, $case);
    }

    public function updatePeople(Request $request, CourtCase $case)
    {
        $data = $request->validate([
            'user_ids' => ['nullable', 'array'],
            'user_ids.*' => ['integer'],
        ]);

        TeamDirectory::syncCasePeople(
            $request->user(),
            $case,
            collect($data['user_ids'] ?? [])->map(fn ($id) => (int) $id)->all(),
        );

        return $this->redirectToCase($request, $case);
    }

    public function share(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $validator = Validator::make($request->all(), [
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::requiredIf(fn () => $request->input('mode') === CaseMode::Personal->value),
            ],
            'mode' => ['required', Rule::in([CaseMode::Personal->value, CaseMode::Office->value])],
            'office_id' => [
                'nullable',
                'string',
                'max:500',
                Rule::requiredIf(fn () => $request->input('mode') === CaseMode::Office->value),
            ],
        ]);

        if ($validator->fails()) {
            return $this->redirectToCase($request, $case)
                ->withErrors($validator)
                ->withInput()
                ->with('share_case', true);
        }

        $data = $validator->validated();
        if ($data['mode'] === CaseMode::Office->value) {
            try {
                $officeIds = Office::resolveShareOfficeIds($data['office_id'] ?? null);
            } catch (ValidationException $exception) {
                return $this->redirectToCase($request, $case)
                    ->withErrors($exception->errors())
                    ->withInput()
                    ->with('share_case', true);
            }
            if ($officeIds === []) {
                return $this->redirectToCase($request, $case)
                    ->withErrors(['office_id' => 'Enter a valid office unique id.'])
                    ->withInput()
                    ->with('share_case', true);
            }

            try {
                $case->inviteOfficeShares($officeIds);
            } catch (ValidationException $exception) {
                return $this->redirectToCase($request, $case)
                    ->withErrors($exception->errors())
                    ->withInput()
                    ->with('share_case', true);
            }

            return $this->redirectToCase($request, $case)->with('status', 'Office share request sent.');
        }

        $email = strtolower((string) $data['email']);
        $case->allowEmail($email);
        Mail::to($email)->send(new ShareCase($case, $email));
        CaseShareInvite::notifyShare($case, $email);

        return $this->redirectToCase($request, $case)->with('status', 'Case id sent.');
    }

    public function approve(Request $request, int $case): View|RedirectResponse
    {
        $shared = CourtCase::withoutGlobalScopes()->findOrFail($case);
        $email = strtolower(trim((string) $request->query('email')));
        $user = $request->user();
        if ($email === '' || strtolower((string) $user->email) !== $email) {
            return view('casebook.cases.approve', [
                'caseFile' => $shared,
                'email' => $email,
            ]);
        }

        $shared->approveEmail($email);

        return redirect()->route('cases.index', [
            'filter' => 'All',
            'case' => $shared->id,
        ])->with('status', 'Share approved.');
    }

    public function approveShare(Request $request, int $case): RedirectResponse
    {
        $shared = CourtCase::withoutGlobalScopes()->findOrFail($case);
        $email = strtolower(trim((string) $request->user()->email));
        $allowed = collect($shared->allowed_users ?? [])
            ->contains(fn ($row) => is_array($row) && strtolower((string) ($row['email'] ?? '')) === $email);

        abort_unless($allowed, 403);

        $shared->approveEmail($email);

        return redirect()->route('cases.index', [
            'filter' => 'All',
            'case' => $shared->id,
        ])->with('status', 'Share approved.');
    }

    public function updateTasks(Request $request, CourtCase $case)
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'tasks' => ['nullable', 'string', 'max:20000'],
        ]);

        $case->update(['tasks' => $data['tasks'] ?? '']);

        return $this->redirectToCase($request, $case);
    }

    private function storeParties(CourtCase $case, array $names, int $side): void
    {
        $names = array_values($names);
        if ($names === []) {
            $names = [''];
        }

        foreach ($names as $index => $name) {
            $case->caseParties()->create([
                'side' => $side,
                'name' => trim((string) $name),
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function withOfficeIdArray(array $input): array
    {
        if (! array_key_exists('office_id', $input)) {
            return $input;
        }

        $input['office_id'] = Office::normalizeRequestIds($input['office_id']);

        return $input;
    }

    private function newCaseErrorStep(\Illuminate\Validation\Validator $validator): int
    {
        if ($validator->errors()->hasAny(['court_type', 'office_id'])) {
            return 1;
        }

        if ($validator->errors()->hasAny([
            'court',
            'state',
            'district',
            'area',
            'case_type_id',
            'case_type_other',
        ])) {
            return 2;
        }

        return 3;
    }
}
