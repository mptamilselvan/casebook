<?php

namespace App\Http\Controllers\Api;

use App\Enums\CaseMode;
use App\Http\Controllers\Controller;
use App\Mail\ShareCase;
use App\Models\CaseShareInvite;
use App\Models\CaseType;
use App\Models\CourtCase;
use App\Models\Office;
use App\Models\Template;
use App\Support\Casebook;
use App\Support\CasebookData;
use App\Support\EmailLogin;
use App\Support\IndiaLocations;
use App\Support\RoleAccess;
use App\Support\TeamDirectory;
use App\Support\Usage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filter = Casebook::filter($request->query('filter'));
        $today = today();
        $can = RoleAccess::map($request->user());

        $list = $can['CASE']['view']
            ? Casebook::applyList(CourtCase::query(), $filter)
            : null;
        $perPage = $request->exists('per_page') ? $request->integer('per_page') : Casebook::PER_PAGE;
        $active = $list && $request->filled('case')
            ? (clone $list)->whereKey($request->integer('case'))->first()
            : null;
        $cases = $list
            ? Casebook::listPage($list, $perPage)
            : new LengthAwarePaginator([], 0, Casebook::PER_PAGE);
        if ($list !== null) {
            $cases->getCollection()->load([
                'caseType',
                'viewers' => fn ($query) => $query->orderBy('email'),
            ]);
        }
        if ($active === null && $perPage > 0) {
            $active = $cases->getCollection()->first();
        }

        $templates = Template::query()->orderBy('title')->get();

        return response()->json([
            'filter' => $filter,
            'today' => $today->toDateString(),
            'counts' => $can['CASE']['view']
                ? Casebook::caseCounts()
                : array_fill_keys(Casebook::FILTERS, 0),
            'permissions' => $can,
            'filters' => Casebook::FILTERS,
            'tabs' => Casebook::TABS,
            'party1_roles' => Casebook::PARTY_1,
            'party2_roles' => Casebook::PARTY_2,
            'folders' => Casebook::FOLDERS,
            'locations' => IndiaLocations::tree(),
            'case_types' => CaseType::query()->orderBy('sort_order')->orderBy('code')->get(['id', 'code', 'name', 'category', 'court_type']),
            'offices' => Office::forUser($request->user())->map->brief()->values(),
            'share_offices' => Office::allOrdered()->map->brief()->values(),
            'cases' => $cases->getCollection()->map(fn (CourtCase $case) => CasebookData::caseSummary($case))->values(),
            'page' => $cases->currentPage(),
            'per_page' => $cases->perPage(),
            'last_page' => $cases->lastPage(),
            'total' => $cases->total(),
            'case' => $active ? CasebookData::caseDetail($active) : null,
            'templates' => $templates->map(fn (Template $template) => CasebookData::template($template))->values(),
            'usage' => Usage::summary($request->user()),
            'notifications' => CasebookData::notifications(),
        ]);
    }

    public function show(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'view');

        return response()->json(CasebookData::caseDetail($case));
    }

    public function store(Request $request): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'create');

        Office::applyJoinedOffice($request);
        $request->merge([
            'office_id' => Office::normalizeRequestIds($request->input('office_id')),
        ]);
        $data = $request->validate([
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
            'mode' => ['nullable', Rule::enum(CaseMode::class)],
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

        if ($reason = Usage::caseBlockReason($request->user())) {
            throw ValidationException::withMessages(['case' => $reason]);
        }

        $data = array_merge($data, Casebook::placedCourt(
            $data['court_type'] ?? null,
            $data['state'] ?? null,
            $data['district'] ?? null,
            $data['area'] ?? null,
            $data['court'] ?? null,
        ));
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
            'case_type_id' => Casebook::resolveCaseTypeId(
                $data['court_type'] ?? null,
                $data['case_type_id'] ?? null,
                $data['case_type_other'] ?? null,
            ),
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
        ];
        if (filled($data['mode'] ?? null)) {
            $attributes['mode'] = $data['mode'];
        }
        $case = CourtCase::query()->create($attributes);

        $this->storeParties($case, $data['petitioners'] ?? [], 1);
        $this->storeParties($case, $data['respondents'] ?? [], 2);
        $case->syncPartiesLabel();

        return response()->json(CasebookData::caseDetail($case), 201);
    }

    public function update(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        if ($request->exists('office_id')) {
            $request->merge([
                'office_id' => Office::normalizeRequestIds($request->input('office_id')),
            ]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'court' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'in:'.implode(',', array_keys(Casebook::STATUSES))],
            'state' => ['nullable', 'string', 'max:100'],
            'district' => ['nullable', 'string', 'max:100'],
            'area' => ['nullable', 'string', 'max:100'],
            'case_number' => ['nullable', 'string', 'max:100'],
            'case_year' => ['nullable', 'string', 'max:10'],
            'case_type_id' => ['nullable', 'integer', Rule::exists('case_types', 'id')->where(function ($query) use ($request) {
                if ($request->filled('court_type')) {
                    $query->where('court_type', $request->input('court_type'));
                }
            })],
            'case_type_other' => ['nullable', 'string', 'max:100'],
            'court_type' => ['nullable', 'in:'.implode(',', array_keys(Casebook::COURT_TYPES))],
            'office_id' => Office::idRule(
                $request->user(),
                $request->exists('office_id') && Office::requiredForRequest($request),
            ),
            'office_id.*' => Office::idItemRule($request->user()),
            'client_phone' => ['nullable', 'string', 'max:20'],
            'party1_role' => ['nullable', 'in:'.implode(',', array_keys(Casebook::PARTY_1))],
            'party2_role' => ['nullable', 'in:'.implode(',', array_keys(Casebook::PARTY_2))],
            'mode' => ['nullable', Rule::enum(CaseMode::class)],
            'petitioners' => ['nullable', 'array'],
            'petitioners.*' => ['nullable', 'string', 'max:255'],
            'respondents' => ['nullable', 'array'],
            'respondents.*' => ['nullable', 'string', 'max:255'],
            'counsel' => ['nullable', 'array'],
            'counsel.*' => ['nullable', 'string', 'max:255'],
        ]);

        $number = trim((string) ($request->exists('case_number') ? ($data['case_number'] ?? '') : $case->case_number));
        $year = trim((string) ($request->exists('case_year') ? ($data['case_year'] ?? '') : $case->case_year));
        $title = trim($data['title']);
        if ($request->exists('case_number') || $request->exists('case_year')) {
            $built = trim($number.'/'.$year, '/');
            if ($built !== '') {
                $title = $built;
            }
        }

        $court = $request->exists('court') ? (string) ($data['court'] ?? '') : (string) $case->court;
        $courtType = $request->exists('court_type') ? ($data['court_type'] ?? null) : $case->court_type;
        $state = $request->exists('state') ? ($data['state'] ?: null) : $case->state;
        $district = $request->exists('district') ? ($data['district'] ?: null) : $case->district;
        $area = $request->exists('area') ? ($data['area'] ?: null) : $case->area;
        $placed = Casebook::placedCourt($courtType, $state, $district, $area, $court);
        $state = $placed['state'];
        $district = $placed['district'];
        $area = $placed['area'];
        $court = $placed['court'];

        $case->update([
            'title' => $title !== '' ? $title : $case->title,
            'court' => $court,
            'client_phone' => $request->exists('client_phone') ? ($data['client_phone'] ?: null) : $case->client_phone,
            'status' => filled($data['status'] ?? null) ? $data['status'] : $case->status,
            'state' => $state,
            'district' => $district,
            'area' => $area,
            'case_number' => $number !== '' ? $number : null,
            'case_year' => $year !== '' ? $year : null,
            'case_type_id' => $request->filled('case_type_other') || $request->exists('case_type_id')
                ? Casebook::resolveCaseTypeId($courtType, $data['case_type_id'] ?? null, $data['case_type_other'] ?? null)
                : $case->case_type_id,
            'court_type' => $courtType,
            'office_id' => $request->exists('office_id')
                ? CourtCase::encodeOfficeIds($data['office_id'] ?? null)
                : $case->office_id,
            'party1_role' => $data['party1_role'] ?? $case->party1_role,
            'party2_role' => $data['party2_role'] ?? $case->party2_role,
            'mode' => filled($data['mode'] ?? null) ? $data['mode'] : $case->mode,
        ]);

        if ($request->exists('counsel')) {
            $case->update([
                'counsel' => Casebook::counselList($data['counsel'] ?? [], array_merge(
                    $request->exists('petitioners') ? ($data['petitioners'] ?? []) : $case->caseParties->where('side', 1)->pluck('name')->all(),
                    $request->exists('respondents') ? ($data['respondents'] ?? []) : $case->caseParties->where('side', 2)->pluck('name')->all(),
                )),
            ]);
        }

        if ($request->exists('petitioners') || $request->exists('respondents')) {
            $case->caseParties()->delete();
            $this->storeParties($case, $data['petitioners'] ?? [], 1);
            $this->storeParties($case, $data['respondents'] ?? [], 2);
            $case->syncPartiesLabel();
        }

        $case->refresh();

        return response()->json(CasebookData::caseDetail($case));
    }

    public function destroy(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'delete');

        $case->delete();

        return response()->json(['status' => 'deleted']);
    }

    public function togglePin(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'PIN_CASE', 'edit');

        $case->update(['is_pinned' => ! $case->is_pinned]);

        return response()->json(CasebookData::caseDetail($case->fresh()));
    }

    public function toggleStar(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'STAR_CASE', 'edit');

        $case->update(['star' => ! $case->star]);

        return response()->json(CasebookData::caseDetail($case->fresh()));
    }

    public function updatePriority(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'PROMOTE_CASE', 'edit');

        $data = $request->validate([
            'priority' => ['required', 'in:low,medium,high'],
        ]);

        $case->update(['priority' => $data['priority']]);

        return response()->json(CasebookData::caseDetail($case));
    }

    public function updateStatus(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'status' => ['required', 'in:'.implode(',', array_keys(Casebook::STATUSES))],
        ]);

        $case->update(['status' => $data['status']]);

        return response()->json(CasebookData::caseDetail($case));
    }

    public function updateMode(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'mode' => ['required', Rule::enum(CaseMode::class)],
        ]);

        $case->update(['mode' => $data['mode']]);

        return response()->json(CasebookData::caseDetail($case));
    }

    public function updateHearing(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'next_hearing' => ['nullable', 'date'],
        ]);

        $case->update([
            'next_hearing' => $data['next_hearing'] ?? null,
        ]);

        return response()->json(CasebookData::caseDetail($case));
    }

    public function share(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::requiredIf(fn () => $request->input('mode') === CaseMode::Personal->value),
            ],
            'mode' => ['required', Rule::in([CaseMode::Personal->value, CaseMode::Office->value])],
            'office_id' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('mode') === CaseMode::Office->value),
            ],
        ]);

        if ($data['mode'] === CaseMode::Office->value) {
            $officeIds = Office::resolveShareOfficeIds($data['office_id'] ?? null);
            if ($officeIds === []) {
                throw ValidationException::withMessages([
                    'office_id' => 'Enter a valid office unique id.',
                ]);
            }
            $case->inviteOfficeShares($officeIds);

            return response()->json([
                'status' => 'sent',
                'office_id' => $case->fresh()->office_id,
                'office_ids' => $case->fresh()->officeIds(),
                'allowed_users' => $case->fresh()->allowed_users,
            ]);
        }

        $email = strtolower((string) $data['email']);
        $case->allowEmail($email);
        Mail::to($email)->send(new ShareCase($case, $email));
        CaseShareInvite::notifyShare($case, $email);

        return response()->json([
            'status' => 'sent',
            'office_id' => $case->fresh()->office_id,
            'office_ids' => $case->fresh()->officeIds(),
        ]);
    }

    public function approveShare(Request $request, int $case): JsonResponse
    {
        $shared = CourtCase::withoutGlobalScopes()->findOrFail($case);
        $email = strtolower(trim((string) $request->user()->email));
        $allowed = collect($shared->allowed_users ?? [])
            ->contains(fn ($row) => is_array($row) && strtolower((string) ($row['email'] ?? '')) === $email);

        abort_unless($allowed, 403);

        $shared->approveEmail($email);

        return response()->json([
            'status' => 'approved',
            'case_id' => $shared->id,
            'notifications' => CasebookData::notifications(),
        ]);
    }

    public function updatePeople(Request $request, CourtCase $case): JsonResponse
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

        return response()->json(CasebookData::caseDetail($case));
    }

    public function assignPerson(Request $request, CourtCase $case): JsonResponse
    {
        if ((int) $request->user()->id !== (int) $case->user_id) {
            abort(403);
        }

        $data = $request->validate([
            'email' => EmailLogin::RULES,
            'role' => ['required', Rule::in(TeamDirectory::ASSIGNABLE)],
        ], EmailLogin::MESSAGES);

        $person = TeamDirectory::savePerson($request->user(), $data['email'], $data['role']);
        $person->assignedCases()->syncWithoutDetaching([$case->id]);
        $case->load(['viewers' => fn ($query) => $query->orderBy('email')]);

        return response()->json(CasebookData::caseSummary($case));
    }

    public function updateTasks(Request $request, CourtCase $case): JsonResponse
    {
        RoleAccess::authorize($request->user(), 'CASE', 'edit');

        $data = $request->validate([
            'tasks' => ['nullable', 'string', 'max:20000'],
        ]);

        $case->update(['tasks' => $data['tasks'] ?? '']);

        return response()->json(CasebookData::caseDetail($case));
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
}
